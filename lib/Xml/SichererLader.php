<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Xml;

/**
 * Die EINZIGE Stelle der App, die XML parst (Regel, abgesichert durch einen Test, der jeden anderen XML-Parser im
 * Code verbietet). Fremde Rechnungen gelten als feindlich:
 *  - nur UTF-8 und UTF-16 (UTF-16 wird vorher nach UTF-8 gewandelt),
 *  - jede Datei mit <!DOCTYPE oder <!ENTITY wird abgelehnt (damit gibt es keine Entitäten: kein XXE, kein Billion Laughs),
 *  - geparst wird mit LIBXML_NONET und ohne NOENT/DTDLOAD/DTDATTR/XINCLUDE/PARSEHUGE (libxml-Grenzen bleiben aktiv),
 *  - Größe und Zahl der Elemente sind begrenzt, XInclude und XSLT werden nie ausgeführt,
 *  - vor dem Parsen ein strenger Durchgang (vorlauf()): nur wohlgeformtes Markup, Attribute je Tag und im Dokument,
 *    Tag-Länge, Namensraum-Angaben und Tiefe begrenzt.
 */
final class SichererLader {
	public const MAX_BYTES = 20 * 1024 * 1024;
	public const MAX_ELEMENTE = 200000;
	/** Höchstzahl „<“ im Text (Tags, Kommentare, PIs) vor dem Parsen */
	public const MAX_SPITZE = 500000;
	/** Höchstzahl Attribute (samt Namensraum-Angaben) je Start-Tag, geprüft vor dem Parsen */
	public const MAX_ATTRIBUTE = 200;
	/** Größte Länge eines Start-Tags in Bytes, geprüft vor dem Parsen */
	public const MAX_TAG = 16 * 1024;
	/** Höchstzahl Attribute im ganzen Dokument, geprüft vor dem Parsen */
	public const MAX_ATTRIBUTE_GESAMT = 200000;
	/** Höchstzahl Namensraum-Angaben (xmlns, xmlns:…) im ganzen Dokument; echte Rechnungen haben etwa 5 bis 20 */
	public const MAX_NAMENSRAEUME = 256;
	/** Höchstzahl gleichzeitig offener Elemente; echte Rechnungen sind etwa 10 Ebenen tief */
	public const MAX_TIEFE = 128;
	/** Größte Länge eines Kommentars oder einer PI; libxml bricht bei 10 MB ab und liest dann anders weiter (Nr. 156b) */
	public const MAX_KOMMENTAR = 1024 * 1024;
	/** Größte Länge eines CDATA-Abschnitts, deutlich unter der 10-MB-Grenze von libxml */
	public const MAX_CDATA = 8 * 1024 * 1024;
	/** Größte Länge der XML-Deklaration bis einschließlich „?>“ (Nr. 162) */
	public const MAX_DEKLARATION = 1024;

	/**
	 * @throws XmlFehler
	 */
	public function lade(string $bytes, int $maxBytes = self::MAX_BYTES): \DOMDocument {
		if ($bytes === '') {
			throw new XmlFehler('leer');
		}
		if (strlen($bytes) > $maxBytes) {
			throw new XmlFehler('zu_gross');
		}
		$utf8 = self::nachUtf8($bytes);
		if ($utf8 === '') {
			throw new XmlFehler('leer');
		}
		// NUL ist in XML nie erlaubt (auch nicht nach der Umwandlung aus UTF-16/32)
		if (str_contains($utf8, "\0")) {
			throw new XmlFehler('kodierung');
		}
		// Vor dem Parsen grob begrenzen: libxml baut sonst erst den ganzen Baum, bevor MAX_ELEMENTE greift
		if (substr_count($utf8, '<') > self::MAX_SPITZE) {
			throw new XmlFehler('zu_viele_elemente');
		}
		if (stripos($utf8, '<!DOCTYPE') !== false || stripos($utf8, '<!ENTITY') !== false) {
			throw new XmlFehler('doctype');
		}
		self::vorlauf($utf8);

		$vorher = libxml_use_internal_errors(true);
		// Externe Ressourcen nie laden – auch nicht, falls eine künftige libxml-Version es anders handhabt.
		/** @psalm-suppress UnusedFunctionCall */
		libxml_set_external_entity_loader(static fn (): ?string => null);
		try {
			$doc = new \DOMDocument();
			$doc->resolveExternals = false;
			$doc->substituteEntities = false;
			$doc->validateOnParse = false;
			$ok = $doc->loadXML($utf8, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
			libxml_clear_errors();
		} finally {
			/** @psalm-suppress UnusedFunctionCall */
			libxml_set_external_entity_loader(null);
			libxml_use_internal_errors($vorher);
		}
		if ($ok !== true || $doc->documentElement === null) {
			throw new XmlFehler('ungueltig');
		}
		if ($doc->doctype !== null) {
			throw new XmlFehler('doctype');
		}
		// Sicherheit-7 Nr. 163: libxml muss genau das gelesen haben, was geprüft wurde (UTF-8)
		$gelesen = strtoupper((string)$doc->xmlEncoding);
		if ($gelesen !== '' && $gelesen !== 'UTF-8' && $gelesen !== 'UTF8') {
			throw new XmlFehler('kodierung');
		}
		if ($doc->getElementsByTagName('*')->length > self::MAX_ELEMENTE) {
			throw new XmlFehler('zu_viele_elemente');
		}
		return $doc;
	}

	/**
	 * Sicherheit-6 Nr. 124 und Sicherheit-7 Nr. 156: libxml2 prüft doppelte Attributnamen je Element quadratisch und
	 * sucht Namensräume über alle offenen Ebenen. Es parst nach einem Wohlgeformtheitsfehler weiter, darum darf nichts
	 * Kaputtes an libxml gehen. Vor dem Parsen ein strenger, linearer Durchgang über die Bytes:
	 *  - nach „<“ ist nur erlaubt: Kommentar, CDATA, PI (mit Namen), End-Tag oder Start-Tag mit gültigem Namensanfang;
	 *    jedes andere „<!…“ und jedes nicht geschlossene Konstrukt wird abgelehnt,
	 *  - „<“ in Attributwerten und in Tags ist verboten (wie in XML selbst), in PIs ebenso (strenger als XML),
	 *    Kommentare ohne „--“, Element- und PI-Namen beginnen mit ASCII, Steuerzeichen sind verboten,
	 *  - nach „&“ nur Zeichenverweise und lt/gt/amp/quot/apos,
	 *  - je Start-Tag höchstens MAX_ATTRIBUTE Attribute und MAX_TAG Bytes, im ganzen Dokument höchstens
	 *    MAX_ATTRIBUTE_GESAMT Attribute, MAX_NAMENSRAEUME Namensraum-Angaben und MAX_TIEFE offene Ebenen.
	 * Jedes Byte wird höchstens einmal angesehen (strpos/strcspn springen weiter).
	 *
	 * @throws XmlFehler zu_viele_elemente (Grenze überschritten) oder ungueltig (kein wohlgeformtes Markup)
	 */
	public static function vorlauf(string $xml): void {
		$n = strlen($xml);
		$i = 0;
		$tiefe = 0;
		$attributeGesamt = 0;
		$namensraeume = 0;
		$cdEnde = strpos($xml, ']]>');
		// Steuerzeichen (außer Tab, LF, CR) und U+FFFE/U+FFFF sind in XML nie erlaubt; libxml bricht sonst mitten in
		// einem Kommentar oder CDATA ab und liest danach an einer anderen Stelle weiter als dieser Durchgang.
		if (preg_match('/[\x01-\x08\x0B\x0C\x0E-\x1F]|\xEF\xBF[\xBE\xBF]/', $xml) === 1) {
			throw new XmlFehler('ungueltig');
		}
		while (($lt = strpos($xml, '<', $i)) !== false) {
			self::pruefeText($xml, $i, $lt, $cdEnde);
			$naechstes = $xml[$lt + 1] ?? '';
			if ($naechstes === '!') {
				if (substr_compare($xml, '<!--', $lt, 4) === 0) {
					$e = strpos($xml, '-->', $lt + 4);
					$laenge = 3;
					// „<“ im Kommentar ist erlaubt (auskommentiertes XML ist in echten Rechnungen üblich); ein
					// geschlossener Kommentar ohne „--“ und ohne verbotene Zeichen liest libxml genauso bis „-->“.
					if ($e !== false && ($d = strpos($xml, '--', $lt + 4)) !== false && $d < $e) {
						throw new XmlFehler('ungueltig');
					}
				} elseif (substr_compare($xml, '<![CDATA[', $lt, 9) === 0) {
					$e = strpos($xml, ']]>', $lt + 9);
					$laenge = 3;
				} else {
					throw new XmlFehler('ungueltig');
				}
				if ($e === false) {
					throw new XmlFehler('ungueltig');
				}
				if ($e - $lt > ($xml[$lt + 2] === '[' ? self::MAX_CDATA : self::MAX_KOMMENTAR)) {
					throw new XmlFehler('zu_viele_elemente');
				}
				$i = $e + $laenge;
				continue;
			}
			if ($naechstes === '?') {
				if (!self::namensAnfang($xml[$lt + 2] ?? '')) {
					throw new XmlFehler('ungueltig');
				}
				$e = strpos($xml, '?>', $lt + 2);
				if ($e === false || strcspn($xml, '<', $lt + 2, $e - $lt - 2) !== $e - $lt - 2) {
					throw new XmlFehler('ungueltig');
				}
				if ($e - $lt > self::MAX_KOMMENTAR) {
					throw new XmlFehler('zu_viele_elemente');
				}
				$i = $e + 2;
				continue;
			}
			if ($naechstes === '/') {
				// End-Tag: Name und Leerraum bis „>“, kein „<“ dazwischen
				$j = $lt + 2 + strcspn($xml, '<>', $lt + 2);
				if ($j >= $n || $xml[$j] !== '>' || $j - $lt > self::MAX_TAG) {
					throw new XmlFehler($j - $lt > self::MAX_TAG ? 'zu_viele_elemente' : 'ungueltig');
				}
				$tiefe--;
				$i = $j + 1;
				continue;
			}
			if (!self::namensAnfang($naechstes)) {
				throw new XmlFehler('ungueltig');
			}
			// Start-Tag bis zum „>“ außerhalb von Anführungszeichen; jedes „=“ außerhalb davon ist ein Attribut
			$j = $lt + 1;
			$attribute = 0;
			while (true) {
				$j += strcspn($xml, '"\'<>=', $j);
				if ($j - $lt > self::MAX_TAG) {
					throw new XmlFehler('zu_viele_elemente');
				}
				if ($j >= $n) {
					throw new XmlFehler('ungueltig');
				}
				$z = $xml[$j];
				if ($z === '>') {
					break;
				}
				if ($z === '<') {
					throw new XmlFehler('ungueltig');
				}
				if ($z === '=') {
					if (++$attribute > self::MAX_ATTRIBUTE || ++$attributeGesamt > self::MAX_ATTRIBUTE_GESAMT) {
						throw new XmlFehler('zu_viele_elemente');
					}
					if (self::istNamensraumAngabe($xml, $lt, $j) && ++$namensraeume > self::MAX_NAMENSRAEUME) {
						throw new XmlFehler('zu_viele_elemente');
					}
					$j++;
					continue;
				}
				// Attributwert in ' oder ": bis zum gleichen Zeichen, ohne „<“ darin
				$e = $j + 1 + strcspn($xml, $z . '<', $j + 1);
				if ($e >= $n || $xml[$e] !== $z) {
					throw new XmlFehler('ungueltig');
				}
				self::pruefeVerweise($xml, $j + 1, $e);
				$j = $e + 1;
			}
			if ($xml[$j - 1] !== '/' && ++$tiefe > self::MAX_TIEFE) {
				throw new XmlFehler('zu_viele_elemente');
			}
			$i = $j + 1;
		}
		self::pruefeText($xml, $i, $n, $cdEnde);
	}

	/**
	 * Erster Buchstabe eines Element- oder PI-Namens. Bewusst nur ASCII (Sicherheit-7 Nr. 156a): E-Rechnungen nutzen nur
	 * ASCII-Namen, und ein Nicht-ASCII-Byte, das libxml nicht als Namensanfang ansieht, ließe beide Seiten verschieden lesen.
	 */
	private static function namensAnfang(string $z): bool {
		return $z !== '' && (ctype_alpha($z) || $z === '_' || $z === ':');
	}

	/**
	 * Sicherheit-7 Nr. 161: Nach „&“ im Text und in Attributwerten nur Zeichenverweise und die fünf eingebauten Namen.
	 * Ungültige Verweise sammelt libxml sonst einzeln als Fehler (Millionen davon: Sekunden und Gigabytes).
	 * Geprüft wird nur der Bereich $von bis $bis; strcspn begrenzt die Suche, damit jedes Byte einmal angesehen wird.
	 *
	 * @throws XmlFehler ungueltig
	 */
	private static function pruefeText(string $xml, int $von, int $bis, int|false &$cdEnde): void {
		// „]]>“ ist im Text nie erlaubt (Nr. 161: millionenfach füllt es sonst den Fehlerspeicher). Die Fundstelle
		// wird gemerkt und nur neu gesucht, wenn sie hinter uns liegt: so wird jedes Byte höchstens einmal angesehen.
		if ($cdEnde !== false && $cdEnde < $von) {
			$cdEnde = strpos($xml, ']]>', $von);
		}
		if ($cdEnde !== false && $cdEnde + 3 <= $bis) {
			throw new XmlFehler('ungueltig');
		}
		self::pruefeVerweise($xml, $von, $bis);
	}

	private static function pruefeVerweise(string $xml, int $von, int $bis): void {
		$p = $von;
		while ($p < $bis) {
			$p += strcspn($xml, '&', $p, $bis - $p);
			if ($p >= $bis) {
				return;
			}
			if (preg_match('/\G&(?:#([0-9]{1,7})|#x([0-9a-fA-F]{1,6})|lt|gt|amp|quot|apos);/', $xml, $m, 0, $p) !== 1 || $p + strlen($m[0]) > $bis) {
				throw new XmlFehler('ungueltig');
			}
			// Zeichenverweise nur auf in XML erlaubte Zeichen (Nr. 161: &#0; millionenfach füllt sonst den Speicher)
			if (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '') {
				$c = ($m[1] ?? '') !== '' ? (int)$m[1] : (int)hexdec($m[2]);
				if (!($c === 0x9 || $c === 0xA || $c === 0xD || ($c >= 0x20 && $c <= 0xD7FF) || ($c >= 0xE000 && $c <= 0xFFFD) || ($c >= 0x10000 && $c <= 0x10FFFF))) {
					throw new XmlFehler('ungueltig');
				}
			}
			$p += strlen($m[0]);
		}
	}

	/**
	 * Ist der Attributname vor dem „=“ an Position $gleich „xmlns“ oder „xmlns:…“? Rückwärts nur über Leerraum und den
	 * Namen selbst, höchstens bis zum vorigen „=“, Anführungszeichen oder Tag-Anfang $tag: So liegen die Bereiche zweier
	 * „=“ nie übereinander und jedes Zeichen wird höchstens einmal angesehen (Sicherheit-7 Nr. 156c).
	 */
	private static function istNamensraumAngabe(string $xml, int $tag, int $gleich): bool {
		$k = $gleich - 1;
		while ($k > $tag && ctype_space($xml[$k])) {
			$k--;
		}
		$ende = $k;
		while ($k > $tag && !ctype_space($xml[$k]) && $xml[$k] !== '"' && $xml[$k] !== "'" && $xml[$k] !== '=') {
			$k--;
		}
		$name = substr($xml, $k + 1, $ende - $k);
		return $name === 'xmlns' || str_starts_with($name, 'xmlns:');
	}

	/**
	 * Erkennt BOM bzw. Deklaration und liefert UTF-8 ohne BOM. Andere Kodierungen werden abgelehnt.
	 *
	 * @throws XmlFehler
	 */
	public static function nachUtf8(string $bytes): string {
		$utf16 = false;
		if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
			$bytes = substr($bytes, 3);
		} elseif (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
			$quelle = str_starts_with($bytes, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE';
			$roh = substr($bytes, 2);
			if (strlen($roh) % 2 !== 0 || !mb_check_encoding($roh, $quelle)) {
				throw new XmlFehler('kodierung');
			}
			$bytes = mb_convert_encoding($roh, 'UTF-8', $quelle);
			$utf16 = true;
		} elseif (str_starts_with($bytes, "\x00<") || str_starts_with($bytes, "<\x00")) {
			throw new XmlFehler('kodierung');
		}
		// Sicherheit-7 Nr. 162: Die Deklaration wird nur bis zum ersten Deklarationsende und höchstens MAX_DEKLARATION Bytes gelesen.
		// Reguläre Ausdrücke laufen nur über dieses kurze Stück, und jedes Ergebnis außer einem klaren Treffer oder
		// Nicht-Treffer gilt als Ablehnung (ohne PCRE-JIT bricht preg_match bei langen Eingaben mit false ab).
		// Sicherheit-7 Nr. 163: Nach dem Entfernen genau einer BOM (bzw. der UTF-16-Wandlung) darf keine weitere folgen,
		// und das erste Zeichen nach Leerraum muss „<“ sein. libxml entfernt sonst selbst eine zweite BOM und liest eine
		// Deklaration, die hier nie gesehen wurde.
		$start = strspn($bytes, " \t\r\n");
		if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
			throw new XmlFehler('kodierung');
		}
		if (($bytes[$start] ?? '') !== '<') {
			throw new XmlFehler('ungueltig');
		}
		if (strcasecmp(substr($bytes, $start, 5), '<?xml') === 0) {
			$ende = strpos(substr($bytes, $start, self::MAX_DEKLARATION), '?>');
			if ($ende === false) {
				throw new XmlFehler('kodierung');
			}
			$deklaration = substr($bytes, $start, $ende + 2);
			$treffer = preg_match('/encoding\s*=\s*(["\'])([^"\']*)\1/i', $deklaration, $m);
			if ($treffer === false) {
				throw new XmlFehler('kodierung');
			}
			if ($treffer === 1) {
				$enc = strtoupper($m[2]);
				$erlaubt = $utf16 ? ['UTF-16', 'UTF-16LE', 'UTF-16BE', 'UTF-8', 'UTF8'] : ['UTF-8', 'UTF8'];
				if (!in_array($enc, $erlaubt, true)) {
					throw new XmlFehler('kodierung');
				}
				// Die Deklaration nennt danach immer UTF-8: libxml liest so genau das, was hier geprüft wurde.
				$neu = str_replace($m[0], 'encoding="UTF-8"', $deklaration);
				$bytes = substr($bytes, 0, $start) . $neu . substr($bytes, $start + strlen($deklaration));
			}
		}
		if (!mb_check_encoding($bytes, 'UTF-8')) {
			throw new XmlFehler('kodierung');
		}
		return $bytes;
	}
}
