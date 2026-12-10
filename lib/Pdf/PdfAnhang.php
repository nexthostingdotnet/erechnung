<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pdf;

/**
 * Holt die eingebettete Rechnungs-XML aus einer PDF (ZUGFeRD/Factur-X, PDF/A-3) – in reinem PHP, ohne pdfdetach und
 * ohne fremde Bibliothek. Es wird NUR nach eingebetteten Dateien gesucht; Text, Bilder und Seiten der PDF werden nie
 * ausgewertet. Harte Grenzen gegen präparierte Dateien: Größe, Zahl der Objekte, entpackte Größe je Datenstrom und
 * insgesamt; nur FlateDecode ohne Prädiktor; verschlüsselte PDFs werden abgelehnt.
 *
 * Gegen Zerleger-Bomben (viele „n 0 obj <<“ ohne schließendes „>>“, tief verschachtelte Dictionaries): Suchfenster je
 * Dictionary, Treffer innerhalb eines schon gelesenen Objekts werden übersprungen, alle durchsuchten und kopierten Bytes
 * zählen gegen ein Gesamtbudget (BUDGET_FAKTOR × Dateigröße), dazu eine Zeitgrenze. Überschritten: PdfFehler('zu_aufwendig').
 */
final class PdfAnhang {
	/** Größte PDF (Mail-Anhänge sind höchstens 30 MB, siehe Mail\Abruf::MAX_GROESSE) */
	public const MAX_PDF = 30 * 1024 * 1024;
	public const MAX_XML = 20 * 1024 * 1024;
	/** Echte ZUGFeRD-PDFs haben einige hundert bis wenige tausend Objekte */
	private const MAX_OBJEKTE = 50000;
	/** Kopierte Dictionaries insgesamt (was im Speicher bleibt) */
	private const MAX_DICTS_GESAMT = 16 * 1024 * 1024;
	/** Zusätzlicher Speicher während des Zerlegens (Sicherheitsnetz, Sicherheit-2 Nr. 17) */
	private const MAX_SPEICHER = 160 * 1024 * 1024;
	private const MAX_OBJSTM_BYTES = 10 * 1024 * 1024;
	private const MAX_ENTPACKT_GESAMT = 60 * 1024 * 1024;
	/** Höchstens so viele Datenströme werden entpackt */
	private const MAX_STROEME = 2000;
	/** Längstes Dictionary, das gesucht wird (ab „<<“) */
	private const SUCHFENSTER = 256 * 1024;
	/** Wie weit vor einem /EF nach dem umgebenden „<<“ gesucht wird */
	private const RUECKWAERTS = 64 * 1024;
	/** Durchsuchte und kopierte Bytes insgesamt: höchstens so viel mal die Dateigröße (mindestens 1 MB) */
	private const BUDGET_FAKTOR = 3;
	private const MAX_SEKUNDEN = 5;
	/** Namen der Rechnungs-XML in ZUGFeRD 1/2, Factur-X und XRechnung-in-PDF (kleingeschrieben) */
	public const NAMEN = ['factur-x.xml', 'zugferd-invoice.xml', 'xrechnung.xml', 'zugferd_invoice.xml'];

	/** @var array<int, array{dict: string, start: ?int, ende: ?int}> */
	private array $objekte = [];
	private string $pdf = '';
	private int $entpacktGesamt = 0;
	/** Noch erlaubte durchsuchte/kopierte Bytes */
	private int $budget = 0;
	/** hrtime-Zeitpunkt (ns), ab dem abgebrochen wird */
	private int $frist = 0;
	/** Speicherstand beim Start */
	private int $speicherStart = 0;
	/** Bytes in $objekte (Dictionaries) */
	private int $dictsGesamt = 0;
	private int $stroeme = 0;

	/**
	 * @return array{name: string, xml: string}|null die erste eingebettete Rechnungs-XML, null wenn keine
	 * @throws PdfFehler
	 */
	public function rechnungsXml(string $pdf): ?array {
		foreach ($this->eingebettet($pdf) as $datei) {
			if (in_array(strtolower($datei['name']), self::NAMEN, true)) {
				return ['name' => $datei['name'], 'xml' => $datei['bytes']];
			}
		}
		return null;
	}

	/**
	 * Alle eingebetteten Dateien mit bekanntem Rechnungsnamen (andere werden nicht entpackt).
	 *
	 * @return list<array{name: string, bytes: string}>
	 * @throws PdfFehler
	 */
	public function eingebettet(string $pdf): array {
		if (strlen($pdf) > self::MAX_PDF) {
			throw new PdfFehler('zu_gross');
		}
		$kopf = strpos(substr($pdf, 0, 1024), '%PDF-');
		if ($kopf === false) {
			throw new PdfFehler('keine_pdf');
		}
		if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $pdf) === 1) {
			throw new PdfFehler('verschluesselt');
		}
		$this->pdf = $pdf;
		$this->objekte = [];
		$this->entpacktGesamt = 0;
		$this->budget = max(1024 * 1024, self::BUDGET_FAKTOR * strlen($pdf));
		$this->frist = hrtime(true) + self::MAX_SEKUNDEN * 1_000_000_000;
		$this->speicherStart = memory_get_usage();
		$this->dictsGesamt = 0;
		$this->stroeme = 0;
		try {
			return $this->sammeln();
		} finally {
			$this->pdf = '';
			$this->objekte = [];
		}
	}

	/**
	 * @return list<array{name: string, bytes: string}>
	 * @throws PdfFehler
	 */
	private function sammeln(): array {
		$this->objekteSammeln();
		$this->objektStroemeSammeln();

		$gefunden = [];
		$gesehen = [];
		foreach ($this->objekte as $obj) {
			$dict = $obj['dict'];
			$pos = 0;
			while (($p = strpos($dict, '/EF', $pos)) !== false) {
				$pos = $p + 3;
				// "/EFxyz" ist ein anderer Name
				if (isset($dict[$p + 3]) && preg_match('/[A-Za-z0-9]/', $dict[$p + 3]) === 1) {
					continue;
				}
				$fs = $this->umgebendesDict($dict, $p);
				if ($fs === null) {
					continue;
				}
				$name = self::dateiname($fs);
				if ($name === null || !in_array(strtolower($name), self::NAMEN, true)) {
					continue;
				}
				// /EF direkt als Dictionary oder als Verweis auf ein Dictionary-Objekt
				if (preg_match('/\/EF\s*<<(.*?)>>/s', $fs, $ef) === 1) {
					$efDict = $ef[1];
				} elseif (preg_match('/\/EF\s+(\d+)\s+\d+\s+R/', $fs, $efRef) === 1) {
					$efDict = $this->objekte[(int)$efRef[1]]['dict'] ?? '';
				} else {
					continue;
				}
				if (preg_match('/\/(?:UF|F)\s+(\d+)\s+\d+\s+R/', $efDict, $ref) !== 1) {
					continue;
				}
				$nr = (int)$ref[1];
				if (isset($gesehen[$nr])) {
					continue;
				}
				$gesehen[$nr] = true;
				$bytes = $this->stromInhalt($nr, self::MAX_XML);
				if ($bytes !== null) {
					$gefunden[] = ['name' => $name, 'bytes' => $bytes];
				}
			}
		}
		return $gefunden;
	}

	/**
	 * Durchsuchte oder kopierte Bytes vom Budget abziehen und die Zeitgrenze prüfen.
	 *
	 * @throws PdfFehler
	 */
	private function verbrauche(int $bytes): void {
		$this->budget -= max(0, $bytes);
		if ($this->budget < 0 || hrtime(true) > $this->frist || memory_get_usage() - $this->speicherStart > self::MAX_SPEICHER) {
			throw new PdfFehler('zu_aufwendig');
		}
	}

	/**
	 * Nächstes Vorkommen von $wort ab $ab, mit Merker: Weil die Objekte der Reihe nach gelesen werden, wird jede Stelle
	 * der Datei höchstens einmal durchsucht (sonst kostete jedes Objekt ohne „endobj“ einen Lauf bis zum Dateiende).
	 *
	 * @param array{0: int, 1: int|false} $merker [gesucht ab, Fundstelle]
	 */
	private function naechstes(string $wort, int $ab, array &$merker): int|false {
		[$von, $fund] = $merker;
		if ($ab < $von || ($fund !== false && $fund < $ab)) {
			$fund = strpos($this->pdf, $wort, $ab);
			$merker = [$ab, $fund];
		}
		return $fund;
	}

	/**
	 * Findet „n g obj“ der Reihe nach; Treffer innerhalb eines schon gelesenen Objekts oder Datenstroms werden übersprungen.
	 * Einzeln mit preg_match ab Versatz statt preg_match_all: Sonst entstünde erst die ganze Trefferliste im Speicher
	 * (eine 2-MB-PDF aus lauter „1 0 obj “ brauchte 196 MB), bevor die Objektgrenze greift (Sicherheit-2 Nr. 17).
	 */
	private function objekteSammeln(): void {
		$bisEnde = -1;
		$laenge = strlen($this->pdf);
		$endobj = [PHP_INT_MAX, false];
		$endstream = [PHP_INT_MAX, false];
		$anzahl = 0;
		$ab = 0;
		while ($ab < $laenge && preg_match('/(?<![0-9])(\d{1,10})\s+(\d{1,5})\s+obj\b/', $this->pdf, $t, PREG_OFFSET_CAPTURE, $ab) === 1) {
			$beginn = $t[0][1];
			$this->verbrauche($beginn - $ab);
			$ab = $beginn + strlen($t[0][0]);
			if (++$anzahl > self::MAX_OBJEKTE) {
				throw new PdfFehler('zu_viele_objekte');
			}
			if ($beginn < $bisEnde) {
				continue;
			}
			$nr = (int)$t[1][0];
			$p = $ab;
			$p += strspn($this->pdf, " \t\r\n\f\0", $p);
			if (substr($this->pdf, $p, 2) === '<<') {
				$ende = $this->dictEnde($this->pdf, $p);
				if ($ende === null) {
					continue;
				}
				$dict = substr($this->pdf, $p, $ende - $p);
				$p = $ende;
			} else {
				// einfache Objekte (Zahl, Name, Array): bis endobj
				$e = $this->naechstes('endobj', $p, $endobj);
				$dict = substr($this->pdf, $p, $e === false ? 200 : min(65536, $e - $p));
			}
			$this->verbrauche(strlen($dict));
			$bisEnde = max($bisEnde, $p);
			$start = null;
			$stromEnde = null;
			$q = $p + strspn($this->pdf, " \t\r\n\f\0", $p);
			if (substr($this->pdf, $q, 6) === 'stream') {
				$q += 6;
				if (substr($this->pdf, $q, 2) === "\r\n") {
					$q += 2;
				} elseif ($q < $laenge && ($this->pdf[$q] === "\n" || $this->pdf[$q] === "\r")) {
					$q++;
				}
				$start = $q;
				$len = null;
				if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R)/', $dict, $lm) === 1) {
					$len = (int)$lm[1];
				}
				if ($len !== null && $start + $len <= $laenge && preg_match('/^\s*endstream/', substr($this->pdf, $start + $len, 32)) === 1) {
					$stromEnde = $start + $len;
				} else {
					$e = $this->naechstes('endstream', $start, $endstream);
					if ($e === false) {
						continue;
					}
					$stromEnde = $e;
					// Zeilenende vor endstream gehört nicht zu den Daten
					if ($stromEnde > $start && $this->pdf[$stromEnde - 1] === "\n") {
						$stromEnde--;
					}
					if ($stromEnde > $start && $this->pdf[$stromEnde - 1] === "\r") {
						$stromEnde--;
					}
				}
				$bisEnde = max($bisEnde, $stromEnde);
			}
			$this->merke(strlen($dict));
			$this->objekte[$nr] = ['dict' => $dict, 'start' => $start, 'ende' => $stromEnde];
		}
		if ($anzahl === 0) {
			throw new PdfFehler('keine_objekte');
		}
	}

	/**
	 * Behaltene Dictionary-Bytes zählen (Speicher, nicht nur Rechenzeit).
	 *
	 * @throws PdfFehler
	 */
	private function merke(int $bytes): void {
		$this->dictsGesamt += $bytes;
		if ($this->dictsGesamt > self::MAX_DICTS_GESAMT) {
			throw new PdfFehler('zu_aufwendig');
		}
	}

	/** Objekte aus komprimierten Objektströmen (/Type /ObjStm, PDF 1.5+) ergänzen. */
	private function objektStroemeSammeln(): void {
		$neu = [];
		foreach ($this->objekte as $nr => $obj) {
			if ($obj['start'] === null || preg_match('/\/Type\s*\/ObjStm\b/', $obj['dict']) !== 1) {
				continue;
			}
			$inhalt = $this->stromInhalt($nr, self::MAX_OBJSTM_BYTES);
			if ($inhalt === null
				|| preg_match('/\/N\s+(\d+)/', $obj['dict'], $nm) !== 1
				|| preg_match('/\/First\s+(\d+)/', $obj['dict'], $fm) !== 1) {
				continue;
			}
			// Kopf „onr off onr off …“ paarweise lesen, höchstens so viele Paare wie noch Objekte erlaubt sind (kein
			// preg_split über den ganzen Kopf: der kann Millionen Zahlen enthalten, Sicherheit-2 Nr. 17)
			$n = min((int)$nm[1], self::MAX_OBJEKTE - count($this->objekte) - count($neu));
			$first = min((int)$fm[1], strlen($inhalt));
			$paare = [];
			$off = 0;
			while (count($paare) < $n && preg_match('/\G\s*(\d{1,10})\s+(\d{1,10})/', $inhalt, $pm, 0, $off) === 1 && $off + strlen($pm[0]) <= $first) {
				$off += strlen($pm[0]);
				$paare[] = [(int)$pm[1], (int)$pm[2]];
			}
			$this->verbrauche($off);
			foreach ($paare as $j => [$onr, $off]) {
				$von = $first + $off;
				$bis = isset($paare[$j + 1]) ? $first + $paare[$j + 1][1] : strlen($inhalt);
				if ($von < 0 || $bis < $von || $von > strlen($inhalt)) {
					continue;
				}
				if (!isset($this->objekte[$onr]) && !isset($neu[$onr])) {
					$neu[$onr] = ['dict' => substr($inhalt, $von, min($bis - $von, 1024 * 1024)), 'start' => null, 'ende' => null];
					$this->verbrauche(strlen($neu[$onr]['dict']));
					$this->merke(strlen($neu[$onr]['dict']));
				}
			}
			if (count($this->objekte) + count($neu) > self::MAX_OBJEKTE) {
				throw new PdfFehler('zu_viele_objekte');
			}
		}
		$this->objekte += $neu;
	}

	/** Entpackter Inhalt eines Datenstroms (nur ohne Filter oder FlateDecode ohne Prädiktor). */
	private function stromInhalt(int $nr, int $grenze): ?string {
		$obj = $this->objekte[$nr] ?? null;
		if ($obj === null || $obj['start'] === null || $obj['ende'] === null) {
			return null;
		}
		$roh = substr($this->pdf, $obj['start'], $obj['ende'] - $obj['start']);
		$dict = $obj['dict'];
		$filter = null;
		if (preg_match('/\/Filter\s*\[([^\]]*)\]/', $dict, $fm) === 1) {
			$namen = preg_match_all('/\/(\w+)/', $fm[1], $nm) > 0 ? $nm[1] : [];
			if (count($namen) > 1) {
				return null; // Filterketten werden nicht unterstützt
			}
			$filter = $namen[0] ?? null;
		} elseif (preg_match('/\/Filter\s*\/(\w+)/', $dict, $fm) === 1) {
			$filter = $fm[1];
		}
		if (preg_match('/\/Predictor\s+(\d+)/', $dict, $pm) === 1 && (int)$pm[1] > 1) {
			return null;
		}
		if ($filter === null) {
			return strlen($roh) > $grenze ? null : $roh;
		}
		if ($filter !== 'FlateDecode') {
			return null;
		}
		return $this->entpacke($roh, $grenze);
	}

	/** zlib-Entpacken in kleinen Schritten mit harter Größengrenze (gegen Dekompressionsbomben). */
	private function entpacke(string $roh, int $grenze): ?string {
		if (++$this->stroeme > self::MAX_STROEME) {
			throw new PdfFehler('zu_aufwendig');
		}
		$ctx = @inflate_init(ZLIB_ENCODING_DEFLATE);
		if ($ctx === false) {
			return null;
		}
		$aus = '';
		$laenge = strlen($roh);
		for ($p = 0; $p < $laenge; $p += 4096) {
			$teil = @inflate_add($ctx, substr($roh, $p, 4096), ZLIB_SYNC_FLUSH);
			if ($teil === false) {
				break; // beschädigtes Ende: bis hierher gelesener Inhalt zählt
			}
			$aus .= $teil;
			if (strlen($aus) > $grenze || $this->entpacktGesamt + strlen($aus) > self::MAX_ENTPACKT_GESAMT) {
				throw new PdfFehler('zu_gross_entpackt');
			}
			if (inflate_get_status($ctx) === ZLIB_STREAM_END) {
				break;
			}
		}
		$this->entpacktGesamt += strlen($aus);
		// Entpackter Inhalt wird wieder durchsucht: Budget wächst mit (gedeckelt über MAX_ENTPACKT_GESAMT)
		$this->budget += self::BUDGET_FAKTOR * strlen($aus);
		return $aus === '' ? null : $aus;
	}

	/**
	 * Position direkt hinter dem zum "<<" bei $p passenden ">>" (Strings und Hex-Strings werden übersprungen).
	 * Gesucht wird höchstens SUCHFENSTER Bytes weit; die durchsuchten Bytes zählen gegen das Budget.
	 *
	 * @throws PdfFehler
	 */
	private function dictEnde(string $s, int $p): ?int {
		$tiefe = 0;
		$n = min(strlen($s), $p + self::SUCHFENSTER);
		$i = $p;
		try {
			while ($i < $n) {
				// Uninteressante Bytes am Stück überspringen
				$i += strcspn($s, '(<>', $i, $n - $i);
				if ($i >= $n) {
					break;
				}
				$c = $s[$i];
				if ($c === '(') {
					$i = self::stringEnde($s, $i, $n) + 1;
					continue;
				}
				$doppelt = ($s[$i + 1] ?? '') === $c;
				if ($c === '<' && $doppelt) {
					$tiefe++;
					$i += 2;
					continue;
				}
				if ($c === '>' && $doppelt) {
					$tiefe--;
					$i += 2;
					if ($tiefe === 0) {
						return $i;
					}
					continue;
				}
				if ($c === '<') {
					// Hex-String bis „>“, nur innerhalb des Fensters
					$e = $i + strcspn($s, '>', $i, $n - $i);
					if ($e >= $n) {
						return null;
					}
					$i = $e + 1;
					continue;
				}
				$i++;
			}
			return null;
		} finally {
			$this->verbrauche(min($i, $n) - $p);
		}
	}

	private static function stringEnde(string $s, int $i, int $n): int {
		$tiefe = 0;
		while ($i < $n) {
			$i += strcspn($s, '\\()', $i, $n - $i);
			if ($i >= $n) {
				break;
			}
			$c = $s[$i];
			if ($c === '\\') {
				$i += 2;
				continue;
			}
			if ($c === '(') {
				$tiefe++;
			} else {
				$tiefe--;
				if ($tiefe === 0) {
					return $i;
				}
			}
			$i++;
		}
		return $n;
	}

	/**
	 * Das kleinste Dictionary, das die Position $p umschließt (höchstens RUECKWAERTS Bytes davor beginnend).
	 *
	 * @throws PdfFehler
	 * @psalm-suppress UnusedVariable Psalm erkennt das Lesen von $tiefe im nächsten Schleifendurchlauf nicht
	 */
	private function umgebendesDict(string $s, int $p): ?string {
		$tiefe = 0;
		$grenze = max(1, $p - self::RUECKWAERTS);
		$i = $p - 1;
		try {
			for (; $i >= $grenze; $i--) {
				if ($s[$i] === '>' && $s[$i - 1] === '>') {
					$tiefe++;
					$i--;
				} elseif ($s[$i] === '<' && $s[$i - 1] === '<') {
					if ($tiefe === 0) {
						$ende = $this->dictEnde($s, $i - 1);
						return $ende === null ? null : substr($s, $i - 1, $ende - $i + 1);
					}
					$tiefe--;
					$i--;
				}
			}
			return null;
		} finally {
			$this->verbrauche($p - $i);
		}
	}

	/** /UF bevorzugt, sonst /F – als Literal- oder Hex-String, UTF-16BE mit BOM wird gewandelt. */
	private static function dateiname(string $fs): ?string {
		foreach (['UF', 'F'] as $schluessel) {
			if (preg_match('/\/' . $schluessel . '\s*\(/', $fs, $m, PREG_OFFSET_CAPTURE) === 1) {
				$start = $m[0][1] + strlen($m[0][0]) - 1;
				$ende = self::stringEnde($fs, $start, strlen($fs));
				return self::text(self::literal(substr($fs, $start + 1, $ende - $start - 1)));
			}
			if (preg_match('/\/' . $schluessel . '\s*<([0-9A-Fa-f\s]*)>/', $fs, $m) === 1) {
				$hex = (string)preg_replace('/\s+/', '', $m[1]);
				if (strlen($hex) % 2 === 1) {
					$hex .= '0';
				}
				$bin = hex2bin($hex);
				return $bin === false ? null : self::text($bin);
			}
		}
		return null;
	}

	private static function text(string $bytes): ?string {
		if (str_starts_with($bytes, "\xFE\xFF")) {
			$bytes = mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
		}
		$bytes = trim($bytes);
		if ($bytes === '' || strlen($bytes) > 255 || !mb_check_encoding($bytes, 'UTF-8')) {
			return null;
		}
		return $bytes;
	}

	private static function literal(string $s): string {
		$aus = '';
		$n = strlen($s);
		for ($i = 0; $i < $n; $i++) {
			$c = $s[$i];
			if ($c !== '\\') {
				$aus .= $c;
				continue;
			}
			$i++;
			$d = $s[$i] ?? '';
			$aus .= match ($d) {
				'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C",
				'(', ')', '\\' => $d,
				"\r", "\n" => '',
				default => '',
			};
			if ($d >= '0' && $d <= '7') {
				$okt = $d;
				for ($k = 0; $k < 2 && isset($s[$i + 1]) && $s[$i + 1] >= '0' && $s[$i + 1] <= '7'; $k++) {
					$okt .= $s[++$i];
				}
				$aus .= chr((int)octdec($okt) & 0xFF);
			}
		}
		return $aus;
	}
}
