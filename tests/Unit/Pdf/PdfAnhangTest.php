<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pdf;

use OCA\ERechnung\Pdf\PdfAnhang;
use OCA\ERechnung\Pdf\PdfFehler;
use OCA\ERechnung\Tests\Unit\Hilfe\TestPdf;
use PHPUnit\Framework\TestCase;

class PdfAnhangTest extends TestCase {
	private const XML = '<?xml version="1.0"?><rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"/>';

	public function testFlate(): void {
		$x = (new PdfAnhang())->rechnungsXml(TestPdf::mit(['factur-x.xml' => self::XML]));
		self::assertSame(['name' => 'factur-x.xml', 'xml' => self::XML], $x);
	}

	public function testUnkomprimiert(): void {
		$x = (new PdfAnhang())->rechnungsXml(TestPdf::mit(['zugferd-invoice.xml' => self::XML], false));
		self::assertSame(self::XML, $x['xml'] ?? null);
	}

	public function testObjektstrom(): void {
		$x = (new PdfAnhang())->rechnungsXml(TestPdf::mit(['xrechnung.xml' => self::XML], true, true));
		self::assertSame(self::XML, $x['xml'] ?? null);
	}

	public function testNameGrossKlein(): void {
		$x = (new PdfAnhang())->rechnungsXml(TestPdf::mit(['Factur-X.XML' => self::XML]));
		self::assertSame(self::XML, $x['xml'] ?? null);
	}

	public function testRechnungsXmlUnterMehrerenAnhaengen(): void {
		$p = new PdfAnhang();
		$pdf = TestPdf::mit(['bild.png' => 'PNG', 'factur-x.xml' => self::XML, 'liste.csv' => 'a;b']);
		self::assertSame(self::XML, $p->rechnungsXml($pdf)['xml'] ?? null);
		// Nur Dateien mit Rechnungsnamen werden entpackt
		self::assertCount(1, $p->eingebettet($pdf));
	}

	public function testFremdeXmlWirdNichtAlsRechnungGenommen(): void {
		self::assertNull((new PdfAnhang())->rechnungsXml(TestPdf::mit(['andere.xml' => self::XML])));
	}

	public function testVerschluesselt(): void {
		$this->erwarte('verschluesselt', TestPdf::mit(['factur-x.xml' => self::XML], true, false, ' /Encrypt 9 0 R'));
	}

	public function testKeinePdf(): void {
		$this->erwarte('keine_pdf', 'hallo welt');
	}

	public function testKaputt(): void {
		$this->erwarte('keine_objekte', "%PDF-1.4\n%%EOF");
	}

	public function testZipBombeWirdBegrenzt(): void {
		// 30 MB Nullen komprimieren auf wenige KB; das XML-Limit (20 MB) muss greifen, ohne alles zu entpacken.
		$bombe = str_repeat("\0", 30 * 1024 * 1024);
		$pdf = TestPdf::mit(['factur-x.xml' => $bombe]);
		self::assertLessThan(200000, strlen($pdf));
		$vorher = memory_get_usage();
		try {
			$x = (new PdfAnhang())->rechnungsXml($pdf);
			self::assertNull($x);
		} catch (PdfFehler $e) {
			self::assertContains($e->grund, ['zu_gross_entpackt', 'zu_gross']);
		}
		self::assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $vorher + 1);
	}

	public function testZuGrossePdf(): void {
		$this->erwarte('zu_gross', '%PDF-1.7' . str_repeat(' ', PdfAnhang::MAX_PDF + 1));
	}

	public function testVieleObjekte(): void {
		$pdf = "%PDF-1.7\n";
		for ($i = 1; $i <= 50001; $i++) {
			$pdf .= $i . " 0 obj\n1\nendobj\n";
		}
		$this->erwarte('zu_viele_objekte', $pdf);
	}

	/** 100.000 „n 0 obj <<“ ohne schließendes „>>“: früher je Objekt bis zu 4 MB durchsucht (Minuten CPU). */
	public function testOffeneDictsBombe(): void {
		$pdf = "%PDF-1.7\n";
		for ($i = 1; $i <= 100000; $i++) {
			$pdf .= $i . " 0 obj\n<< /Type /Filespec /F (a)\n";
		}
		$this->erwarteSchnell('zu_aufwendig', $pdf . str_repeat(' ', 4 * 1024 * 1024));
	}

	/** Verschachtelte Dictionaries mit Objekten darin: früher überlappende Teilkopien je Objekt. */
	public function testVerschachtelteDictsBombe(): void {
		$pdf = "%PDF-1.7\n";
		for ($i = 1; $i <= 50000; $i++) {
			$pdf .= $i . " 0 obj\n<< /A ";
		}
		$pdf .= str_repeat('>> ', 50000);
		$t = hrtime(true);
		try {
			(new PdfAnhang())->eingebettet($pdf);
		} catch (PdfFehler $e) {
			self::assertContains($e->grund, ['zu_aufwendig']);
		}
		self::assertLessThan(2.0, (hrtime(true) - $t) / 1e9);
	}

	/** Viele einfache Objekte ohne „endobj“: die Suche nach endobj darf nicht je Objekt bis zum Dateiende laufen. */
	public function testOhneEndobjBleibtLinear(): void {
		$pdf = "%PDF-1.7\n";
		for ($i = 1; $i <= 40000; $i++) {
			$pdf .= $i . " 0 obj 1\n";
		}
		$pdf .= str_repeat(' ', 20 * 1024 * 1024);
		$t = hrtime(true);
		self::assertSame([], (new PdfAnhang())->eingebettet($pdf));
		self::assertLessThan(2.0, (hrtime(true) - $t) / 1e9);
	}

	/**
	 * Sicherheit-2 Nr. 17: 2 MB aus lauter „1 0 obj “ brauchten 196 MB, weil preg_match_all erst alle Treffer baute.
	 * Bei einem Mailanhang (bis 30 MB) wären das mehrere GB. Jetzt bricht die Objektgrenze früh und billig ab.
	 */
	public function testObjektTrefferBombeBrauchtWenigSpeicher(): void {
		foreach ([2, 30] as $mb) {
			$pdf = '%PDF-1.7 ' . str_repeat('1 0 obj ', intdiv($mb * 1024 * 1024 - 16, 8));
			memory_reset_peak_usage();
			$vorher = memory_get_usage();
			$t = hrtime(true);
			try {
				(new PdfAnhang())->rechnungsXml($pdf);
				self::fail('Keine Ausnahme');
			} catch (PdfFehler $e) {
				self::assertContains($e->grund, ['zu_viele_objekte', 'zu_aufwendig']);
			}
			self::assertLessThan(32 * 1024 * 1024, memory_get_peak_usage() - $vorher, "$mb MB: zu viel Speicher");
			self::assertLessThan(2.0, (hrtime(true) - $t) / 1e9, "$mb MB: zu langsam");
			unset($pdf);
		}
	}

	/** Viele Objekte mit großen Dictionaries: was im Speicher bleibt, ist gedeckelt (16 MB). */
	public function testBehalteneDictsGedeckelt(): void {
		$fueller = str_repeat('/A 1 ', 120);
		$pdf = "%PDF-1.7\n";
		for ($i = 1; $i <= 40000; $i++) {
			$pdf .= $i . " 0 obj\n<< " . $fueller . ">>\nendobj\n";
		}
		memory_reset_peak_usage();
		$vorher = memory_get_usage();
		$this->erwarte('zu_aufwendig', $pdf);
		self::assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $vorher);
	}

	/** Objektstrom mit Millionen Zahlen im Kopf: kein preg_split über alles, höchstens MAX_OBJEKTE Paare. */
	public function testObjektstromKopfBombe(): void {
		$inhalt = str_repeat('1 0 ', 2_500_000);
		$z = (string)gzcompress($inhalt, 9);
		$pdf = "%PDF-1.7\n1 0 obj\n<< /Type /ObjStm /N 9999999 /First " . strlen($inhalt) . ' /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n" . $z . "\nendstream\nendobj\n";
		memory_reset_peak_usage();
		$vorher = memory_get_usage();
		$t = hrtime(true);
		try {
			self::assertSame([], (new PdfAnhang())->eingebettet($pdf));
		} catch (PdfFehler $e) {
			self::assertContains($e->grund, ['zu_aufwendig', 'zu_viele_objekte']);
		}
		self::assertLessThan(96 * 1024 * 1024, memory_get_peak_usage() - $vorher);
		self::assertLessThan(3.0, (hrtime(true) - $t) / 1e9);
	}

	/** Tausende kleine komprimierte Objektströme: die Zahl der entpackten Ströme ist begrenzt. */
	public function testVieleStroemeBegrenzt(): void {
		$z = (string)gzcompress('1 0 ', 9);
		$pdf = "%PDF-1.7\n";
		for ($i = 1; $i <= 2500; $i++) {
			$pdf .= $i . " 0 obj\n<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n" . $z . "\nendstream\nendobj\n";
		}
		$this->erwarteSchnell('zu_aufwendig', $pdf);
	}

	private function erwarteSchnell(string $grund, string $pdf): void {
		$t = hrtime(true);
		$this->erwarte($grund, $pdf);
		self::assertLessThan(2.0, (hrtime(true) - $t) / 1e9, 'zu langsam');
	}

	private function erwarte(string $grund, string $pdf): void {
		try {
			(new PdfAnhang())->rechnungsXml($pdf);
			self::fail('Keine Ausnahme');
		} catch (PdfFehler $e) {
			self::assertSame($grund, $e->grund);
		}
	}
}
