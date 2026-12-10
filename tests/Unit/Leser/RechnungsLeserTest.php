<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Leser;

use OCA\ERechnung\Format\Erkenner;
use OCA\ERechnung\Leser\KeineRechnung;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Pdf\PdfAnhang;
use OCA\ERechnung\Pruefung\Schnellcheck;
use OCA\ERechnung\Tests\Unit\Hilfe\TestPdf;
use OCA\ERechnung\Xml\SichererLader;
use PHPUnit\Framework\TestCase;

class RechnungsLeserTest extends TestCase {
	public static function leser(): RechnungsLeser {
		return new RechnungsLeser(new SichererLader(), new Erkenner(), new PdfAnhang(), new Schnellcheck());
	}

	private static function datei(string $name): string {
		return (string)file_get_contents(dirname(__DIR__, 2) . '/daten/' . $name);
	}

	public function testUblXRechnung(): void {
		$g = self::leser()->lies(self::datei('ubl-einfach.xml'));
		self::assertSame('ubl', $g->erkennung->syntax);
		self::assertSame('xrechnung', $g->erkennung->profil);
		self::assertSame('xrechnung-ubl', $g->erkennung->format());
		self::assertFalse($g->ausPdf);
		$r = $g->rechnung;
		self::assertNotNull($r);
		self::assertSame('RE-2026-0042', $r->nummer);
		self::assertSame('2026-11-03', $r->datum);
		self::assertSame('2026-12-03', $r->faellig);
		self::assertSame('380', $r->belegtyp);
		self::assertSame('EUR', $r->waehrung);
		self::assertSame('04011000-12345-67', $r->kaeuferReferenz);
		self::assertSame('B-77', $r->bestellnr);
		self::assertSame('Muster Lieferant GmbH', $r->verkaeufer['name']);
		self::assertSame('DE123456789', $r->verkaeufer['ust_id']);
		self::assertSame('Dresden', $r->verkaeufer['anschrift']['ort']);
		self::assertSame('anna@lieferant.example', $r->verkaeufer['kontakt']['email']);
		self::assertSame('Kunde AG', $r->kaeufer['name']);
		self::assertSame('DE02120300000000202051', $r->ersteIban());
		self::assertSame('238.00', $r->summen['zahlbetrag']);
		self::assertSame('38.00', $r->summen['steuer']);
		self::assertCount(2, $r->positionen);
		self::assertSame('Beratung', $r->positionen[0]['name']);
		self::assertSame('HUR', $r->positionen[0]['einheit']);
		self::assertCount(1, $r->steuern);
		self::assertSame('S', $r->steuern[0]['kategorie']);
		self::assertCount(1, $r->anhaenge);
		self::assertSame('stunden.csv', $r->anhaenge[0]['dateiname']);
		self::assertSame([], $g->auffaellig, 'Saubere Rechnung ohne Auffälligkeiten');
	}

	public function testUblAnhangHerunterladen(): void {
		$l = self::leser();
		$g = $l->lies(self::datei('ubl-einfach.xml'));
		self::assertNull($l->anhang($g, 0));
		$a = $l->anhang($g, 1);
		self::assertNotNull($a);
		self::assertSame('stunden.csv', $a['dateiname']);
		self::assertSame('text/csv', $a['mime']);
		self::assertStringStartsWith('datum;stunden', $a['bytes']);
		self::assertNull($l->anhang($g, 5));
	}

	public function testCiiEn16931(): void {
		$g = self::leser()->lies(self::datei('cii-einfach.xml'));
		self::assertSame('cii', $g->erkennung->syntax);
		self::assertSame('facturx-en16931', $g->erkennung->profil);
		$r = $g->rechnung;
		self::assertNotNull($r);
		self::assertSame('CII-77', $r->nummer);
		self::assertSame('2026-11-05', $r->datum);
		self::assertSame('2026-12-05', $r->faellig);
		self::assertSame('Beispiel Hosting UG', $r->verkaeufer['name']);
		self::assertSame('DE987654321', $r->verkaeufer['ust_id']);
		self::assertSame('München', $r->verkaeufer['anschrift']['ort']);
		self::assertSame('119.00', $r->summen['zahlbetrag']);
		self::assertSame([], $g->auffaellig);
	}

	public function testFacturXPdf(): void {
		$pdf = TestPdf::mit(['factur-x.xml' => self::datei('cii-einfach.xml')]);
		$g = self::leser()->lies($pdf);
		self::assertTrue($g->ausPdf);
		self::assertSame('CII-77', $g->rechnung?->nummer);
		self::assertSame('facturx-pdf', $g->erkennung->format(true));
	}

	public function testPdfOhneXml(): void {
		$pdf = TestPdf::mit(['notiz.txt' => 'hallo']);
		try {
			self::leser()->lies($pdf);
			self::fail('Keine Ausnahme');
		} catch (KeineRechnung $e) {
			self::assertSame('pdf_ohne_xml', $e->grund);
		}
	}

	public function testFremdesXml(): void {
		try {
			self::leser()->lies('<?xml version="1.0"?><bestellung><nr>1</nr></bestellung>');
			self::fail('Keine Ausnahme');
		} catch (KeineRechnung $e) {
			self::assertSame('keine_rechnung', $e->grund);
		}
	}

	public function testXxeInRechnungWirdAbgelehnt(): void {
		$xml = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]>', self::datei('ubl-einfach.xml'));
		try {
			self::leser()->lies($xml);
			self::fail('Keine Ausnahme');
		} catch (KeineRechnung $e) {
			self::assertSame('xml_doctype', $e->grund);
		}
	}

	public function testLangeTexteWerdenGekuerztUndSteuerzeichenEntfernt(): void {
		$xml = str_replace('<cbc:ID>RE-2026-0042</cbc:ID>', '<cbc:ID>' . '&#x202E;' . str_repeat('A', 5000) . '</cbc:ID>', self::datei('ubl-einfach.xml'));
		$r = self::leser()->lies($xml)->rechnung;
		self::assertNotNull($r);
		self::assertLessThanOrEqual(1001, mb_strlen((string)$r->nummer));
		self::assertStringStartsWith('AAA', (string)$r->nummer);
	}

	public function testGutschrift(): void {
		$xml = str_replace('<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>', '<cbc:InvoiceTypeCode>381</cbc:InvoiceTypeCode>', self::datei('ubl-einfach.xml'));
		self::assertSame('381', self::leser()->lies($xml)->rechnung?->belegtyp);
	}

	/**
	 * Echter Korpus (offizielle KoSIT-Testsuite, CEN-Beispiele, ZUGFeRD/Factur-X-Beispiele), wenn vorhanden.
	 * Pfad über ERECHNUNG_KORPUS (Standard: die Ablage der WSL-Testumgebung).
	 */
	public function testKorpus(): void {
		$wurzeln = array_filter(explode(':', (string)(getenv('ERECHNUNG_KORPUS') ?: '/srv/nc-dev/erechnung-downloads:/srv/nc-dev/erechnung-korpus')));
		$dateien = [];
		foreach ($wurzeln as $w) {
			$dateien = array_merge(
				$dateien,
				glob($w . '/ts/instances/*/*.xml') ?: [],
				glob($w . '/{cii,ubl}/examples/*.xml', GLOB_BRACE) ?: [],
				glob($w . '/zf/*.pdf') ?: [],
			);
		}
		if ($dateien === []) {
			self::markTestSkipped('Kein Korpus gefunden');
		}
		$erwartetKeine = ['508blanko' => 'pdf_ohne_xml', 'corrupt-factur-x-waytoosmall' => 'pdf_keine_objekte'];
		$gelesen = 0;
		foreach ($dateien as $d) {
			$name = basename($d);
			$soll = null;
			foreach ($erwartetKeine as $teil => $grund) {
				if (str_contains($name, $teil)) {
					$soll = $grund;
				}
			}
			try {
				$g = self::leser()->lies((string)file_get_contents($d));
			} catch (KeineRechnung $e) {
				self::assertSame($soll, $e->grund, $name);
				continue;
			}
			self::assertNull($soll, $name . ' hätte abgelehnt werden müssen');
			if ($g->erkennung->eingeschraenkt()) {
				continue;
			}
			self::assertNotNull($g->rechnung, $name);
			self::assertNotNull($g->rechnung->nummer, $name . ': Nummer');
			self::assertNotNull($g->rechnung->datum, $name . ': Datum');
			self::assertNotNull($g->rechnung->verkaeufer['name'], $name . ': Verkäufer');
			$gelesen++;
		}
		self::assertGreaterThan(50, $gelesen);
	}
}
