<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Format;

use OCA\ERechnung\Xml\SichererLader;
use OCA\ERechnung\Xml\XmlFehler;

/**
 * Erkennt E-Rechnungen am Inhalt (nicht an der Dateiendung).
 *  - schnell(): nur die ersten 64 KB als Text, ohne XML-Parser (für die Metadaten beim Hochladen).
 *  - ausDokument(): aus dem vollständig und sicher geladenen Dokument (für Anzeige und Eingang).
 */
final class Erkenner {
	public const VORSCHAU_BYTES = 65536;

	private const NS_UBL_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
	private const NS_UBL_CREDIT = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2';
	private const NS_CII = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
	private const NS_ZUGFERD1 = 'urn:ferd:CrossIndustryDocument:invoice:1p0';

	/** Schnelle Erkennung an den ersten Bytes einer XML-Datei. Liefert null, wenn es keine E-Rechnung ist. */
	public function schnell(string $anfang): ?Erkennung {
		try {
			$text = SichererLader::nachUtf8(substr($anfang, 0, self::VORSCHAU_BYTES));
		} catch (XmlFehler) {
			// abgeschnittene Mehrbyte-Folge am Ende ist kein Fehler der Datei
			$text = mb_strcut($anfang, 0, self::VORSCHAU_BYTES - 4, 'UTF-8');
			if (!mb_check_encoding($text, 'UTF-8')) {
				return null;
			}
		}
		// Erstes Element nach Prolog, Kommentaren und Verarbeitungsanweisungen
		$ohne = (string)preg_replace('/<\?.*?\?>|<!--.*?-->/s', '', $text);
		if (preg_match('/<\s*(?:([A-Za-z_][\w.-]*):)?([A-Za-z_][\w.-]*)([^>]*)>/s', $ohne, $m) !== 1) {
			return null;
		}
		$praefix = $m[1];
		$name = $m[2];
		$attr = $m[3];
		$nsAttr = $praefix === '' ? 'xmlns' : 'xmlns:' . $praefix;
		if (preg_match('/\s' . preg_quote($nsAttr, '/') . '\s*=\s*["\']([^"\']*)["\']/', $attr, $n) !== 1) {
			return null;
		}
		$syntax = self::syntax($name, $n[1]);
		if ($syntax === null) {
			return null;
		}
		$kennung = null;
		if ($syntax === Erkennung::UBL && preg_match('/<(?:[\w.-]+:)?CustomizationID[^>]*>\s*([^<]+?)\s*</', $ohne, $k) === 1) {
			$kennung = $k[1];
		} elseif ($syntax === Erkennung::CII && preg_match('/<(?:[\w.-]+:)?GuidelineSpecifiedDocumentContextParameter[^>]*>\s*<(?:[\w.-]+:)?ID[^>]*>\s*([^<]+?)\s*</s', $ohne, $k) === 1) {
			$kennung = $k[1];
		}
		return Profil::bestimme($syntax, $name === 'CreditNote', $kennung === null ? null : html_entity_decode($kennung, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
	}

	public function ausDokument(\DOMDocument $doc): ?Erkennung {
		$wurzel = $doc->documentElement;
		if ($wurzel === null) {
			return null;
		}
		$syntax = self::syntax((string)$wurzel->localName, (string)$wurzel->namespaceURI);
		if ($syntax === null) {
			return null;
		}
		$xp = new \DOMXPath($doc);
		$kennung = null;
		if ($syntax === Erkennung::UBL) {
			$kennung = self::ersterText($xp, '/*/*[local-name()="CustomizationID"]');
		} elseif ($syntax === Erkennung::CII) {
			$kennung = self::ersterText($xp, '/*/*[local-name()="ExchangedDocumentContext"]/*[local-name()="GuidelineSpecifiedDocumentContextParameter"]/*[local-name()="ID"]');
		}
		return Profil::bestimme($syntax, $wurzel->localName === 'CreditNote', $kennung);
	}

	private static function syntax(string $name, string $ns): ?string {
		return match (true) {
			$name === 'Invoice' && $ns === self::NS_UBL_INVOICE, $name === 'CreditNote' && $ns === self::NS_UBL_CREDIT => Erkennung::UBL,
			$name === 'CrossIndustryInvoice' && $ns === self::NS_CII => Erkennung::CII,
			$name === 'CrossIndustryDocument' && $ns === self::NS_ZUGFERD1 => Erkennung::ZUGFERD1,
			default => null,
		};
	}

	private static function ersterText(\DOMXPath $xp, string $ausdruck): ?string {
		$l = $xp->query($ausdruck);
		if ($l === false || $l->length === 0) {
			return null;
		}
		$t = trim((string)$l->item(0)?->textContent);
		return $t === '' ? null : $t;
	}
}
