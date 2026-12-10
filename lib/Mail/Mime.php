<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/**
 * Schlanker MIME-Zerleger (RFC 2045/2046, Namen nach RFC 2231 und 2047) für den Mail-Eingang.
 * Sucht nur Anhänge .xml und .pdf (höchstens MAX_ANHAENGE), zählt ZIP-Anhänge (werden nicht entpackt).
 * Fremde Mails werden feindlich angenommen: Tiefe und Anzahl der Teile sind begrenzt, kaputte Mails werfen nie,
 * sondern liefern, was sich lesen lässt.
 */
final class Mime {
	public const MAX_ANHAENGE = 20;
	private const MAX_TIEFE = 10;
	private const MAX_TEILE = 500;
	private const MAX_KOPFZEILEN = 2000;
	/** Bytes je Kopfblock (Sicherheit-3 Nr. 71) */
	private const MAX_KOPF = 1048576;
	/** Länge eines Kopfwerts samt Folgezeilen (Sicherheit-4 Nr. 100c: lange Werte machten Parameter-Zerlegung teuer) */
	private const MAX_KOPFWERT = 16384;
	/** Summe der Bytes, die je Mail dekodiert werden (Anhänge und eingebettete Mails, Sicherheit-4 Nr. 100c) */
	public const MAX_DEKODIERT = 64 * 1048576;
	/** Danach werden keine weiteren Teile mehr gelesen */
	private const MAX_SEKUNDEN = 10;
	private const ZIP = ['application/zip', 'application/x-zip', 'application/x-zip-compressed'];

	/** @var list<Anhang> */
	private array $anhaenge = [];
	private int $zip = 0;
	private int $zuViele = 0;
	/** Teile, die wegen Budget, Tiefe, Teilezahl oder Zeit nicht gelesen wurden (Sicherheit-5 Nr. 123) */
	private int $nichtGelesen = 0;
	private int $teile = 0;
	private int $dekodiert = 0;
	/** hrtime-Zeitpunkt (ns), ab dem keine Teile mehr gelesen werden */
	private int $frist = 0;

	private function __construct() {
	}

	public static function zerlege(string $roh): Nachricht {
		$m = new self();
		$m->frist = hrtime(true) + self::MAX_SEKUNDEN * 1_000_000_000;
		$laenge = strlen($roh);
		[$kopf, $rumpf] = self::trenne($roh, 0, $laenge);
		$m->teil($roh, $kopf, $rumpf, $laenge, 0);
		return new Nachricht(
			self::messageId($kopf['message-id'][0] ?? ''),
			self::kurz(self::woerter($kopf['from'][0] ?? '')),
			self::kurz(self::woerter($kopf['subject'][0] ?? '')),
			self::datum($kopf['date'][0] ?? ''),
			$m->anhaenge,
			$m->zip,
			$m->zuViele,
			$m->nichtGelesen,
		);
	}

	/**
	 * Ein Teil der Mail: Rumpf von $von bis $bis in $roh. Gearbeitet wird mit Versätzen in derselben Zeichenkette,
	 * kopiert wird nur ein Anhang beim Dekodieren (Sicherheit-3 Nr. 71: früher je Ebene eine Kopie, 20 MB → 420 MB).
	 *
	 * @param array<string, list<string>> $kopf
	 */
	private function teil(string $roh, array $kopf, int $von, int $bis, int $tiefe): void {
		if (++$this->teile > self::MAX_TEILE || $tiefe > self::MAX_TIEFE || hrtime(true) > $this->frist) {
			$this->nichtGelesen++;
			return;
		}
		[$typ, $param] = self::mitParametern($kopf['content-type'][0] ?? '');
		if ($typ === '') {
			$typ = 'text/plain';
		}
		$cte = strtolower(trim($kopf['content-transfer-encoding'][0] ?? ''));
		if (str_starts_with($typ, 'multipart/')) {
			$grenze = $param['boundary'] ?? '';
			if ($grenze === '' || strlen($grenze) > 200) {
				return;
			}
			foreach (self::abschnitte($roh, $von, $bis, $grenze) as [$a, $b]) {
				[$k, $r] = self::trenne($roh, $a, $b);
				$this->teil($roh, $k, $r, $b, $tiefe + 1);
			}
			return;
		}
		if ($typ === 'message/rfc822') {
			// weitergeleitete Mail als Anhang: ihre Anhänge zählen mit
			if ($cte !== 'base64' && $cte !== 'quoted-printable') {
				[$k, $r] = self::trenne($roh, $von, $bis);
				$this->teil($roh, $k, $r, $bis, $tiefe + 1);
				return;
			}
			$innen = $this->dekodiereMitBudget($roh, $von, $bis, $cte);
			if ($innen === null) {
				return;
			}
			$laenge = strlen($innen);
			[$k, $r] = self::trenne($innen, 0, $laenge);
			$this->teil($innen, $k, $r, $laenge, $tiefe + 1);
			return;
		}
		$dparam = self::mitParametern($kopf['content-disposition'][0] ?? '')[1];
		$name = self::woerter($dparam['filename'] ?? $param['name'] ?? '');
		$endung = self::endung($name);
		if ($endung === 'zip' || in_array($typ, self::ZIP, true)) {
			$this->zip++;
			return;
		}
		$art = match (true) {
			$endung === 'xml' || $endung === 'pdf' => $endung,
			$typ === 'application/pdf' || $typ === 'application/x-pdf' => 'pdf',
			$typ === 'application/xml' || $typ === 'text/xml' => 'xml',
			default => null,
		};
		if ($art === null) {
			return;
		}
		if (count($this->anhaenge) >= self::MAX_ANHAENGE) {
			$this->zuViele++;
			return;
		}
		$bytes = $this->dekodiereMitBudget($roh, $von, $bis, $cte);
		if ($bytes === null) {
			return;
		}
		$this->anhaenge[] = new Anhang(self::dateiname($name, $art, count($this->anhaenge) + 1), $bytes);
	}

	/**
	 * Dekodierte Kopie eines Teils, solange das Budget MAX_DEKODIERT reicht. Danach zählt der Teil als „nicht gelesen“
	 * (Sicherheit-5 Nr. 123: früher als „Anhänge über der Grenze“, der Verlauf nannte so die falsche Ursache).
	 * Eingebettete Mails in base64 kopieren sonst je Ebene den Rest der Mail (Sicherheit-4 Nr. 100c).
	 */
	private function dekodiereMitBudget(string $roh, int $von, int $bis, string $cte): ?string {
		// gezählt wird die Eingabe: Sie wird kopiert und dekodiert, beides liegt kurz gleichzeitig im Speicher
		if ($this->dekodiert + ($bis - $von) > self::MAX_DEKODIERT) {
			$this->nichtGelesen++;
			return null;
		}
		$b = self::dekodiere($roh, $von, $bis, $cte);
		$this->dekodiert += $bis - $von;
		return $b;
	}

	/**
	 * Kopf und Rumpf eines Teils trennen (erste Leerzeile). Gesucht wird nur in den ersten MAX_KOPF Bytes: Ohne
	 * Leerzeile darin ist der Teil nur Kopf, und mehr als MAX_KOPF Kopf wird nicht gelesen.
	 *
	 * @return array{0: array<string, list<string>>, 1: int} Kopf und Beginn des Rumpfs
	 */
	private static function trenne(string $roh, int $von, int $bis): array {
		$fenster = substr($roh, $von, max(0, min($bis - $von, self::MAX_KOPF + 4)));
		if (str_starts_with($fenster, "\r\n")) {
			return [[], $von + 2];
		}
		if (str_starts_with($fenster, "\n")) {
			return [[], $von + 1];
		}
		$p1 = strpos($fenster, "\r\n\r\n");
		$p2 = strpos($fenster, "\n\n");
		if ($p1 === false && $p2 === false) {
			return [self::koepfe(substr($fenster, 0, self::MAX_KOPF)), $bis];
		}
		if ($p2 === false || ($p1 !== false && $p1 < $p2)) {
			return [self::koepfe(substr($fenster, 0, (int)$p1)), $von + (int)$p1 + 4];
		}
		return [self::koepfe(substr($fenster, 0, $p2)), $von + $p2 + 2];
	}

	/**
	 * Zeilen einzeln mit strpos lesen (kein preg_split über den ganzen Block), höchstens MAX_KOPFZEILEN Köpfe.
	 *
	 * @return array<string, list<string>> Name (klein) => Werte (Folgezeilen angehängt)
	 */
	private static function koepfe(string $text): array {
		$aus = [];
		$name = null;
		$wert = '';
		$n = 0;
		$laenge = strlen($text);
		$pos = 0;
		while ($pos <= $laenge) {
			$nl = strpos($text, "\n", $pos);
			$zeile = substr($text, $pos, ($nl === false ? $laenge : $nl) - $pos);
			$pos = $nl === false ? $laenge + 1 : $nl + 1;
			if (str_ends_with($zeile, "\r")) {
				$zeile = substr($zeile, 0, -1);
			}
			if ($zeile !== '' && ($zeile[0] === ' ' || $zeile[0] === "\t")) {
				if ($name !== null && strlen($wert) < self::MAX_KOPFWERT) {
					$wert .= substr($zeile, 0, self::MAX_KOPFWERT - strlen($wert));
				}
				continue;
			}
			if ($name !== null) {
				$aus[$name][] = $wert;
			}
			$name = null;
			if (++$n > self::MAX_KOPFZEILEN) {
				break;
			}
			$p = strpos($zeile, ':');
			if ($p === false || $p === 0) {
				continue;
			}
			$kandidat = strtolower(trim(substr($zeile, 0, $p)));
			if (preg_match('/^[!-9;-~]+$/D', $kandidat) !== 1) {
				continue;
			}
			$name = $kandidat;
			$wert = ltrim(substr($zeile, $p + 1, self::MAX_KOPFWERT));
		}
		if ($name !== null) {
			$aus[$name][] = $wert;
		}
		return $aus;
	}

	/**
	 * Teile eines multipart-Rumpfs ($von bis $bis) zwischen den Trennzeilen „--grenze“ (Vorspann und Nachspann fallen
	 * weg), als Versätze. Fehlt die Schlusszeile („--grenze--“), endet der letzte Teil am Ende des Rumpfs.
	 *
	 * @return list<array{0: int, 1: int}>
	 */
	private static function abschnitte(string $roh, int $von, int $bis, string $grenze): array {
		$trenner = '--' . $grenze;
		$aus = [];
		$start = null;
		$pos = $von;
		while (($p = strpos($roh, $trenner, $pos)) !== false && $p < $bis) {
			$nach = $p + strlen($trenner);
			$pos = $nach;
			if ($nach > $bis) {
				break;
			}
			if ($p > $von && $roh[$p - 1] !== "\n") {
				continue;
			}
			$ende = $nach + 2 <= $bis && substr($roh, $nach, 2) === '--';
			// Rest der Zeile darf nur Leerraum sein (ohne Kopie der Zeile)
			$z = $nach + ($ende ? 2 : 0);
			$z += strspn($roh, " \t\r\0\x0B", $z, max(0, $bis - $z));
			if ($z < $bis && $roh[$z] !== "\n") {
				// nur Anfang einer längeren Zeichenkette, keine Trennzeile
				continue;
			}
			if ($start !== null) {
				$stueckEnde = $p - 1;
				if ($stueckEnde > $start && $roh[$stueckEnde - 1] === "\r") {
					$stueckEnde--;
				}
				$aus[] = [$start, max($start, $stueckEnde)];
				if (count($aus) >= self::MAX_TEILE) {
					return $aus;
				}
			}
			if ($ende) {
				return $aus;
			}
			$start = $z < $bis ? $z + 1 : $bis;
			$pos = $start;
		}
		if ($start !== null && $start < $bis) {
			$aus[] = [$start, $bis];
		}
		return $aus;
	}

	/**
	 * Kopfwert mit Parametern (Content-Type, Content-Disposition), RFC 2231 mit Fortsetzungen und Zeichensatz.
	 *
	 * @return array{0: string, 1: array<string, string>} Wert (klein) und Parameter (Name klein, Wert UTF-8)
	 */
	private static function mitParametern(string $h): array {
		$teile = self::semikolons($h);
		$wert = strtolower(trim(array_shift($teile) ?? ''));
		/** @var array<string, array<int, array{0: string, 1: bool}>> $stuecke */
		$stuecke = [];
		foreach ($teile as $t) {
			$pos = strpos($t, '=');
			if ($pos === false) {
				continue;
			}
			$name = strtolower(trim(substr($t, 0, $pos)));
			if (preg_match('/^([^*\s]+)(?:\*(\d{1,3}))?(\*)?$/D', $name, $m) !== 1) {
				continue;
			}
			$w = trim(substr($t, $pos + 1));
			if (str_starts_with($w, '"')) {
				$w = self::ausAnfuehrung($w);
			}
			$nr = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : -1;
			$erweitert = ($m[3] ?? '') === '*';
			// filename*= (RFC 2231) hat Vorrang vor filename=
			if (isset($stuecke[$m[1]][$nr]) && $stuecke[$m[1]][$nr][1] && !$erweitert) {
				continue;
			}
			$stuecke[$m[1]][$nr] = [$w, $erweitert];
		}
		$aus = [];
		foreach ($stuecke as $basis => $liste) {
			if (count($liste) > 1) {
				unset($liste[-1]);
			}
			ksort($liste);
			$bytes = '';
			$zeichensatz = null;
			$erstes = true;
			foreach ($liste as [$w, $erweitert]) {
				if ($erweitert) {
					if ($erstes && preg_match("/^([^']*)'[^']*'(.*)$/s", $w, $mm) === 1) {
						$zeichensatz = $mm[1];
						$w = $mm[2];
					}
					$bytes .= rawurldecode($w);
				} else {
					$bytes .= $w;
				}
				$erstes = false;
			}
			$aus[$basis] = $zeichensatz !== null ? self::utf8($bytes, $zeichensatz) : $bytes;
		}
		return [$wert, $aus];
	}

	/** @return list<string> an Semikolons außerhalb von Anführungszeichen getrennt */
	private static function semikolons(string $h): array {
		$aus = [];
		$akt = '';
		$inAnf = false;
		$laenge = strlen($h);
		for ($i = 0; $i < $laenge; $i++) {
			$c = $h[$i];
			if ($inAnf && $c === '\\' && $i + 1 < $laenge) {
				$akt .= $c . $h[++$i];
				continue;
			}
			if ($c === '"') {
				$inAnf = !$inAnf;
			} elseif ($c === ';' && !$inAnf) {
				$aus[] = $akt;
				$akt = '';
				continue;
			}
			$akt .= $c;
		}
		$aus[] = $akt;
		return $aus;
	}

	private static function ausAnfuehrung(string $w): string {
		$aus = '';
		$laenge = strlen($w);
		for ($i = 1; $i < $laenge; $i++) {
			$c = $w[$i];
			if ($c === '\\' && $i + 1 < $laenge) {
				$aus .= $w[++$i];
			} elseif ($c === '"') {
				break;
			} else {
				$aus .= $c;
			}
		}
		return $aus;
	}

	/** RFC 2047 („=?utf-8?B?…?=“); benachbarte Wörter werden ohne Leerraum zusammengesetzt. Ergebnis UTF-8. */
	private static function woerter(string $s): string {
		if (!str_contains($s, '=?') || preg_match_all('/=\?([^?\s]+)\?([BbQq])\?([^?\s]*)\?=/', $s, $treffer, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
			return self::utf8($s, null);
		}
		$aus = '';
		$pos = 0;
		// noch nicht umgewandelte Bytes benachbarter Wörter im selben Zeichensatz
		$offenZs = null;
		$offen = '';
		foreach ($treffer as $t) {
			[$ganz, $start] = $t[0];
			$zwischen = substr($s, $pos, $start - $pos);
			$zeichensatz = strtolower(explode('*', $t[1][0])[0]);
			$daten = strtoupper($t[2][0]) === 'B'
				? base64_decode($t[3][0])
				: quoted_printable_decode(str_replace('_', ' ', $t[3][0]));
			if ($offenZs !== null && trim($zwischen) === '' && $offenZs === $zeichensatz) {
				$offen .= $daten;
			} else {
				if ($offenZs !== null) {
					$aus .= self::utf8($offen, $offenZs);
				}
				if ($offenZs === null || trim($zwischen) !== '') {
					$aus .= self::utf8($zwischen, null);
				}
				$offenZs = $zeichensatz;
				$offen = $daten;
			}
			$pos = $start + strlen($ganz);
		}
		if ($offenZs !== null) {
			$aus .= self::utf8($offen, $offenZs);
		}
		return $aus . self::utf8(substr($s, $pos), null);
	}

	/** Bytes im Zeichensatz $zs nach UTF-8; ohne Angabe UTF-8, sonst Windows-1252; Unbekanntes wird ersetzt. */
	private static function utf8(string $b, ?string $zs): string {
		$zs = strtolower(trim((string)$zs));
		if ($zs === '' || $zs === 'utf-8' || $zs === 'utf8' || $zs === 'us-ascii') {
			if (mb_check_encoding($b, 'UTF-8')) {
				return $b;
			}
			$zs = 'windows-1252';
		}
		try {
			$aus = mb_convert_encoding($b, 'UTF-8', $zs);
		} catch (\ValueError) {
			$aus = $b;
		}
		return mb_scrub($aus, 'UTF-8');
	}

	/**
	 * Teil dekodieren, ohne den kodierten Teil vorher als Ganzes zu kopieren: base64 in Stücken von 1 MB (Sicherheit-4
	 * Nr. 100c). Nicht strikt wie base64_decode: Zeilenumbrüche und fremde Zeichen werden übersprungen.
	 */
	private static function dekodiere(string $roh, int $von, int $bis, string $cte): string {
		if ($cte !== 'base64') {
			$r = substr($roh, $von, $bis - $von);
			return $cte === 'quoted-printable' ? quoted_printable_decode($r) : $r;
		}
		$aus = '';
		$rest = '';
		for ($p = $von; $p < $bis; $p += 1048576) {
			$stueck = $rest . (string)preg_replace('/[^A-Za-z0-9+\/=]+/', '', substr($roh, $p, min(1048576, $bis - $p)));
			$ganz = strlen($stueck) - strlen($stueck) % 4;
			$aus .= base64_decode(substr($stueck, 0, $ganz));
			$rest = substr($stueck, $ganz);
		}
		return $rest === '' ? $aus : $aus . base64_decode($rest);
	}

	private static function endung(string $name): string {
		return preg_match('/\.([A-Za-z0-9]{1,10})\s*$/', $name, $m) === 1 ? strtolower($m[1]) : '';
	}

	/**
	 * Sicherer Dateiname: ohne Pfad, ohne Steuer- und Richtungszeichen, ohne Zeichen, die Dateisysteme nicht mögen,
	 * höchstens 100 Zeichen Stamm, immer mit der Endung der erkannten Art.
	 */
	public static function dateiname(string $name, string $art, int $nr): string {
		$n = str_replace('\\', '/', mb_scrub($name, 'UTF-8'));
		$p = strrpos($n, '/');
		if ($p !== false) {
			$n = substr($n, $p + 1);
		}
		$n = (string)preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', '', $n);
		$n = (string)preg_replace('/[:*?"<>|]+/u', '_', $n);
		$n = trim((string)preg_replace('/\s+/u', ' ', $n), ' .');
		if (self::endung($n) === $art) {
			$n = substr($n, 0, (int)strrpos($n, '.'));
		}
		$n = trim($n, ' .');
		if (mb_strlen($n, 'UTF-8') > 100) {
			$n = rtrim(mb_substr($n, 0, 100, 'UTF-8'), ' .');
		}
		return ($n === '' ? 'anhang-' . $nr : $n) . '.' . $art;
	}

	private static function messageId(string $h): ?string {
		$h = trim($h);
		if (preg_match('/<([^<>\s]{1,900})>/', $h, $m) === 1) {
			return $m[1];
		}
		return $h === '' || strlen($h) > 900 ? null : $h;
	}

	private static function kurz(string $s): ?string {
		$s = trim((string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $s));
		$s = (string)preg_replace('/\s{2,}/u', ' ', $s);
		return $s === '' ? null : mb_substr($s, 0, 255, 'UTF-8');
	}

	private static function datum(string $h): ?int {
		$h = trim((string)preg_replace('/\([^)]*\)/', '', $h));
		if ($h === '') {
			return null;
		}
		$t = strtotime($h);
		return $t === false ? null : $t;
	}
}
