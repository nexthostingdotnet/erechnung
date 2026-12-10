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
 *  - Größe und Zahl der Elemente sind begrenzt, XInclude und XSLT werden nie ausgeführt.
 */
final class SichererLader {
	public const MAX_BYTES = 20 * 1024 * 1024;
	public const MAX_ELEMENTE = 200000;
	/** Höchstzahl „<“ im Text (Tags, Kommentare, PIs) vor dem Parsen */
	public const MAX_SPITZE = 500000;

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
		if ($doc->getElementsByTagName('*')->length > self::MAX_ELEMENTE) {
			throw new XmlFehler('zu_viele_elemente');
		}
		return $doc;
	}

	/**
	 * Erkennt BOM bzw. Deklaration und liefert UTF-8 ohne BOM. Andere Kodierungen werden abgelehnt.
	 *
	 * @throws XmlFehler
	 */
	public static function nachUtf8(string $bytes): string {
		if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
			$bytes = substr($bytes, 3);
		} elseif (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
			$quelle = str_starts_with($bytes, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE';
			$roh = substr($bytes, 2);
			if (strlen($roh) % 2 !== 0 || !mb_check_encoding($roh, $quelle)) {
				throw new XmlFehler('kodierung');
			}
			$bytes = mb_convert_encoding($roh, 'UTF-8', $quelle);
			// Die Deklaration nennt noch UTF-16 – an den neuen Inhalt anpassen
			$bytes = (string)preg_replace('/^(<\?xml[^>]*?encoding\s*=\s*)(["\'])utf-16(le|be)?\2/i', '$1$2UTF-8$2', $bytes, 1);
		} elseif (str_starts_with($bytes, "\x00<") || str_starts_with($bytes, "<\x00")) {
			throw new XmlFehler('kodierung');
		}
		if (preg_match('/^\s*<\?xml[^>]*encoding\s*=\s*["\']([^"\']+)["\']/i', $bytes, $m) === 1) {
			$enc = strtoupper($m[1]);
			if ($enc !== 'UTF-8' && $enc !== 'UTF8') {
				throw new XmlFehler('kodierung');
			}
		}
		if (!mb_check_encoding($bytes, 'UTF-8')) {
			throw new XmlFehler('kodierung');
		}
		return $bytes;
	}
}
