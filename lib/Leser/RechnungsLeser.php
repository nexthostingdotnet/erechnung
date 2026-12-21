<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Leser;

use OCA\ERechnung\Format\Erkenner;
use OCA\ERechnung\Pdf\PdfAnhang;
use OCA\ERechnung\Pdf\PdfFehler;
use OCA\ERechnung\Pruefung\Schnellcheck;
use OCA\ERechnung\Xml\SichererLader;
use OCA\ERechnung\Xml\XmlFehler;
use OCA\ERechnung\Xml\XPfad;

/**
 * Einstieg für alles, was eine Rechnungsdatei liest: PDF → eingebettete XML, sicher laden, erkennen, lesen, Schnellcheck.
 * Wird von Anzeige, Eingang, Prüfung und Export gleich benutzt.
 */
class RechnungsLeser {
	public function __construct(
		private SichererLader $lader,
		private Erkenner $erkenner,
		private PdfAnhang $pdf,
		private Schnellcheck $schnellcheck,
	) {
	}

	public static function istPdf(string $bytes): bool {
		return str_contains(substr($bytes, 0, 1024), '%PDF-');
	}

	/**
	 * Holt das XML aus den Dateibytes (bei PDF das eingebettete). Null, wenn die PDF keine Rechnungs-XML enthält.
	 *
	 * @return array{xml: string, pdf: bool}|null
	 * @throws PdfFehler
	 */
	public function xmlAus(string $bytes): ?array {
		if (self::istPdf($bytes)) {
			$x = $this->pdf->rechnungsXml($bytes);
			return $x === null ? null : ['xml' => $x['xml'], 'pdf' => true];
		}
		return ['xml' => $bytes, 'pdf' => false];
	}

	/**
	 * @throws KeineRechnung mit festem Grund (keine_rechnung, pdf_ohne_xml, pdf_<grund>, xml_<grund>)
	 */
	public function lies(string $bytes): Gelesen {
		try {
			$x = $this->xmlAus($bytes);
		} catch (PdfFehler $e) {
			throw new KeineRechnung('pdf_' . $e->grund);
		}
		if ($x === null) {
			throw new KeineRechnung('pdf_ohne_xml');
		}
		try {
			$doc = $this->lader->lade($x['xml']);
		} catch (XmlFehler $e) {
			throw new KeineRechnung('xml_' . $e->grund);
		}
		$erkennung = $this->erkenner->ausDokument($doc);
		if ($erkennung === null) {
			throw new KeineRechnung('keine_rechnung');
		}
		$xp = new XPfad($doc);
		$rechnung = match ($erkennung->syntax) {
			'ubl' => (new UblLeser($xp))->lies($doc),
			'cii' => (new CiiLeser($xp))->lies($doc),
			default => null,
		};
		$auffaellig = $rechnung === null ? [['code' => 'altes_format', 'stufe' => 'hinweis', 'feld' => null]] : $this->schnellcheck->pruefe($rechnung, $erkennung);
		return new Gelesen($erkennung, $rechnung, $auffaellig, $x['pdf'], $x['xml'], $doc, $this->schnellcheck->regelstand()->info());
	}

	/**
	 * Eingebetteter Anhang Nr. $nr (BG-24) aus der Rechnung.
	 *
	 * @return array{dateiname: string, mime: string, bytes: string}|null
	 */
	public function anhang(Gelesen $g, int $nr): ?array {
		$xp = new XPfad($g->dokument);
		return match ($g->erkennung->syntax) {
			'ubl' => (new UblLeser($xp))->anhang($g->dokument, $nr),
			'cii' => (new CiiLeser($xp))->anhang($g->dokument, $nr),
			default => null,
		};
	}
}
