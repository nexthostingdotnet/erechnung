<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pruefung;

use OCA\ERechnung\Format\Erkennung;
use OCA\ERechnung\Format\Profil;
use OCA\ERechnung\Lizenz\Inhalte;
use OCA\ERechnung\Modell\Rechnung;
use OCA\ERechnung\Plus\GepflegteInhalte;
use OCA\ERechnung\Pruefung\Codelisten;
use OCA\ERechnung\Pruefung\Schnellcheck;
use OCA\ERechnung\Tests\Unit\Leser\RechnungsLeserTest;
use PHPUnit\Framework\TestCase;

/**
 * Gepflegte Codelisten (Inhaltspaket „codelisten“, Plus „pruefdienst“): Ohne Paket bleibt der Schnellcheck wie
 * bisher; mit Paket meldet er unbekannte Codes; ein kaputtes Paket wird nie benutzt.
 */
class CodelistenTest extends TestCase {
	private const PAKET = '/lizenz-server/src/inhalte/erechnung/codelisten/0001.json';

	/** @return array<array-key, mixed> */
	private static function paket(): array {
		$datei = dirname(__DIR__, 5) . self::PAKET;
		if (!is_file($datei)) {
			self::markTestSkipped('Paketdatei nicht in dieser Kopie');
		}
		$j = json_decode((string)file_get_contents($datei), true);
		self::assertIsArray($j);
		self::assertIsArray($j['inhalt']);
		return $j['inhalt'];
	}

	private static function gut(): Rechnung {
		$g = RechnungsLeserTest::leser()->lies((string)file_get_contents(dirname(__DIR__, 2) . '/daten/ubl-einfach.xml'));
		self::assertNotNull($g->rechnung);
		return $g->rechnung;
	}

	private static function erk(): Erkennung {
		return Profil::bestimme('ubl', false, 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0');
	}

	/** @param array<array-key, mixed>|null $inhalt */
	private function check(?array $inhalt, bool $wirft = false): Schnellcheck {
		$i = $this->createMock(Inhalte::class);
		if ($wirft) {
			$i->method('aktuell')->willThrowException(new \RuntimeException('weg'));
		} else {
			$i->method('aktuell')->with('codelisten')->willReturn($inhalt);
		}
		return new Schnellcheck(new Codelisten($i));
	}

	/** @return list<array{string, ?string, ?string}> */
	private static function meldungen(Schnellcheck $s, Rechnung $r): array {
		$aus = [];
		foreach ($s->pruefe($r, self::erk()) as $a) {
			$aus[] = [$a['code'], $a['feld'], $a['ist'] ?? null];
		}
		return $aus;
	}

	public function testPaketDesLizenzserversIstGueltig(): void {
		$q = new GepflegteInhalte();
		self::assertSame(['codelisten' => 'pruefdienst', 'regelstand' => 'pruefdienst'], $q->inhaltPakete());
		self::assertTrue($q->inhaltPruefen('codelisten', self::paket()));
		self::assertFalse($q->inhaltPruefen('laenderprofile', self::paket()));
	}

	public function testGuteRechnungOhneMeldungMitPaket(): void {
		self::assertSame([], self::meldungen($this->check(self::paket()), self::gut()));
	}

	public function testUnbekannteCodesWerdenGemeldet(): void {
		$r = self::gut();
		$r->belegtyp = '999';
		$r->waehrung = 'XYZ';
		$r->zahlung['art_code'] = '0815';
		$r->kaeufer['anschrift']['land'] = 'QQ';
		self::assertNotSame([], $r->positionen);
		$r->positionen[0]['einheit'] = 'KISTE';
		$m = self::meldungen($this->check(self::paket()), $r);
		self::assertContains(['code_unbekannt', 'BT-3', '999'], $m);
		self::assertContains(['code_unbekannt', 'BT-5', 'XYZ'], $m);
		self::assertContains(['code_unbekannt', 'BT-81', '0815'], $m);
		self::assertContains(['code_unbekannt', 'BT-55', 'QQ'], $m);
		self::assertContains(['code_unbekannt', 'BT-130', 'KISTE'], $m);
	}

	public function testOhnePaketOderBeiFehlerKeineCodePruefung(): void {
		$r = self::gut();
		$r->waehrung = 'XYZ';
		self::assertSame([], self::meldungen($this->check(null), $r));
		self::assertSame([], self::meldungen($this->check(null, true), $r));
		self::assertSame([], self::meldungen(new Schnellcheck(), $r));
	}

	public function testKaputtesPaketWirdNieBenutzt(): void {
		$p = self::paket();
		$r = self::gut();
		$r->waehrung = 'XYZ';
		$faelle = [];
		$a = $p;
		unset($a['listen']['waehrung']);
		$faelle[] = $a;
		$a = $p;
		$a['listen']['unbekannt'] = ['A'];
		$faelle[] = $a;
		$a = $p;
		$a['listen']['waehrung'][] = '<script>';
		$faelle[] = $a;
		$a = $p;
		$a['listen']['waehrung'] = [];
		$faelle[] = $a;
		$a = $p;
		$a['mehr'] = 1;
		$faelle[] = $a;
		foreach ($faelle as $i => $kaputt) {
			self::assertFalse(Codelisten::inhaltGueltig($kaputt), (string)$i);
			self::assertSame([], self::meldungen($this->check($kaputt), $r), (string)$i);
		}
	}
}
