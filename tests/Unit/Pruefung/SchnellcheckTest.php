<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pruefung;

use OCA\ERechnung\Format\Erkennung;
use OCA\ERechnung\Format\Profil;
use OCA\ERechnung\Modell\Rechnung;
use OCA\ERechnung\Pruefung\Iban;
use OCA\ERechnung\Pruefung\Schnellcheck;
use OCA\ERechnung\Tests\Unit\Leser\RechnungsLeserTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Je Regel ein guter (keine Meldung) und ein schlechter Fall (genau diese Meldung).
 */
class SchnellcheckTest extends TestCase {
	private static function gut(): Rechnung {
		$g = RechnungsLeserTest::leser()->lies((string)file_get_contents(dirname(__DIR__, 2) . '/daten/ubl-einfach.xml'));
		self::assertNotNull($g->rechnung);
		return $g->rechnung;
	}

	private static function erk(?string $kennung = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0'): Erkennung {
		return Profil::bestimme('ubl', false, $kennung);
	}

	/** @return list<string> */
	private static function codes(Rechnung $r, ?Erkennung $e = null): array {
		return array_map(static fn (array $a): string => $a['code'], (new Schnellcheck())->pruefe($r, $e ?? self::erk()));
	}

	public function testGuteRechnungOhneMeldung(): void {
		self::assertSame([], self::codes(self::gut()));
	}

	/** Rundung je Position: unter einer Währungseinheit nach EN 16931 gültig (BR-CO-17), darum nur ein Hinweis. */
	public function testKleineSteuerabweichungIstNurHinweis(): void {
		$r = self::gut();
		$r->steuern[0]['betrag'] = '38.05';
		$r->summen['steuer'] = '38.05';
		$r->summen['brutto'] = '238.05';
		$r->summen['zahlbetrag'] = '238.05';
		$a = (new Schnellcheck())->pruefe($r, self::erk());
		self::assertSame([['code' => 'steuer_zeile', 'stufe' => 'hinweis', 'feld' => 'BT-117', 'soll' => '38.00', 'ist' => '38.05']], $a);
	}

	/** Zahlungen an Dritte (XRechnung Extension, BG-DEX-09) gehören zum Zahlbetrag. */
	public function testZahlungenAnDritte(): void {
		$xml = str_replace(['  <cac:TaxTotal>', '<cbc:PayableAmount currencyID="EUR">238.00'], ['  <cac:PrepaidPayment><cbc:ID>x</cbc:ID><cbc:PaidAmount currencyID="EUR">19.96</cbc:PaidAmount></cac:PrepaidPayment>
  <cac:TaxTotal>', '<cbc:PayableAmount currencyID="EUR">257.96'], (string)file_get_contents(dirname(__DIR__, 2) . '/daten/ubl-einfach.xml'));
		self::assertSame([], RechnungsLeserTest::leser()->lies($xml)->auffaellig);
	}

	/** Präparierte Beträge brechen die Prüfung nicht ab (Überlauf beim Aufsummieren). */
	public function testRiesigeBetraegeBrechenNichtAb(): void {
		$r = self::gut();
		$p = $r->positionen[0];
		$p['netto'] = '99999999999999.99';
		$r->positionen = array_fill(0, 20, $p);
		$st = $r->steuern[0];
		$st['basis'] = $st['betrag'] = $st['satz'] = '99999999999999.99';
		$r->steuern = array_fill(0, 20, $st);
		self::assertNotContains('summe_positionen', self::codes($r));
	}

	public function testUnmoeglichesDatum(): void {
		$r = self::gut();
		$r->datum = '2026-13-45';
		self::assertContains('datum_ungueltig', self::codes($r));
	}

	/** @return array<string, array{\Closure(Rechnung): void, string}> */
	public static function faelle(): array {
		return [
			'Nummer' => [static function (Rechnung $r): void {
				$r->nummer = null;
			}, 'fehlt_nummer'],
			'Datum' => [static function (Rechnung $r): void {
				$r->datum = null;
			}, 'fehlt_datum'],
			'Belegtyp' => [static function (Rechnung $r): void {
				$r->belegtyp = null;
			}, 'fehlt_belegtyp'],
			'Währung' => [static function (Rechnung $r): void {
				$r->waehrung = null;
			}, 'fehlt_waehrung'],
			'Verkäufer' => [static function (Rechnung $r): void {
				$r->verkaeufer['name'] = null;
			}, 'fehlt_verkaeufer'],
			'Käufer' => [static function (Rechnung $r): void {
				$r->kaeufer['name'] = null;
			}, 'fehlt_kaeufer'],
			'Steuerkennung' => [static function (Rechnung $r): void {
				$r->verkaeufer['ust_id'] = null;
			}, 'fehlt_steuerkennung'],
			'Datumsformat' => [static function (Rechnung $r): void {
				$r->datum = '03.11.2026';
			}, 'datum_ungueltig'],
			'Betrag unlesbar' => [static function (Rechnung $r): void {
				$r->summen['brutto'] = 'zwölf';
			}, 'betrag_ungueltig'],
			'Positionssumme' => [static function (Rechnung $r): void {
				$r->summen['positionen'] = '210.00';
			}, 'summe_positionen'],
			'Netto' => [static function (Rechnung $r): void {
				$r->summen['netto'] = '199.00';
			}, 'summe_netto'],
			'Brutto' => [static function (Rechnung $r): void {
				$r->summen['brutto'] = '240.00';
			}, 'summe_brutto'],
			'Zahlbetrag' => [static function (Rechnung $r): void {
				$r->summen['zahlbetrag'] = '200.00';
			}, 'summe_zahlbetrag'],
			'Steuer gesamt' => [static function (Rechnung $r): void {
				$r->steuern[0]['betrag'] = '30.00';
			}, 'summe_steuer'],
			'Steuerbasis' => [static function (Rechnung $r): void {
				$r->steuern[0]['basis'] = '150.00';
			}, 'summe_basis'],
			'Steuerzeile' => [static function (Rechnung $r): void {
				$r->steuern[0]['satz'] = '7';
			}, 'steuer_zeile'],
			'Fälligkeit vor Datum' => [static function (Rechnung $r): void {
				$r->faellig = '2026-10-01';
			}, 'faellig_vor_datum'],
			'IBAN Prüfziffer' => [static function (Rechnung $r): void {
				$r->zahlung['konten'][0]['iban'] = 'DE03120300000000202051';
			}, 'iban_pruefziffer'],
		];
	}

	/** @param \Closure(Rechnung): void $aendern */
	#[DataProvider('faelle')]
	public function testRegel(\Closure $aendern, string $code): void {
		$r = self::gut();
		$aendern($r);
		self::assertContains($code, self::codes($r));
	}

	public function testKeinePosition(): void {
		$r = self::gut();
		$r->positionen = [];
		self::assertContains('fehlt_position', self::codes($r));
	}

	public function testRundungToleranzEinCent(): void {
		$r = self::gut();
		$r->summen['zahlbetrag'] = '238.01';
		self::assertSame([], self::codes($r));
	}

	public function testBuchungshilfe(): void {
		$e = Profil::bestimme('cii', false, 'urn:factur-x.eu:1p0:minimum');
		self::assertContains('nur_buchungshilfe', self::codes(self::gut(), $e));
	}

	public function testIbanHilfen(): void {
		self::assertTrue(Iban::gueltig('DE02 1203 0000 0000 2020 51'));
		self::assertFalse(Iban::gueltig('DE03120300000000202051'));
		self::assertTrue(Iban::gueltig('GB82WEST12345698765432'));
		self::assertFalse(Iban::siehtAusWieIban('12345'));
		self::assertSame('DE02 1203 0000 0000 2020 51', Iban::anzeigen('DE02120300000000202051'));
	}
}
