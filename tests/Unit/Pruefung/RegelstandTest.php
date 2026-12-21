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
use OCA\ERechnung\Pruefung\Regelstand;
use OCA\ERechnung\Pruefung\RegelstandEingebaut;
use OCA\ERechnung\Pruefung\Schnellcheck;
use OCA\ERechnung\Tests\Unit\Leser\RechnungsLeserTest;
use PHPUnit\Framework\TestCase;

/**
 * Regelstand (Inhaltspaket „regelstand“, Plus „pruefdienst“): Paket vor eingebautem Stand, Versionshinweis am
 * Rechnungsdatum, deklarative Regeln, unbekannte Regeln werden übersprungen statt das Paket zu verwerfen.
 */
class RegelstandTest extends TestCase {
	private const PAKET = '/lizenz-server/src/inhalte/erechnung/regelstand/0001.json';
	private const XR30 = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

	/** @return array<string, mixed> */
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

	private static function erk(?string $kennung = self::XR30): Erkennung {
		return Profil::bestimme('ubl', false, $kennung);
	}

	/** @param array<array-key, mixed>|null $inhalt */
	private function stand(?array $inhalt, string $zustand = 'aktuell'): Regelstand {
		$i = $this->createMock(Inhalte::class);
		$i->method('aktuell')->with('regelstand')->willReturn($inhalt);
		$i->method('stand')->with('regelstand')->willReturn(['paket' => 'regelstand', 'funktion' => 'pruefdienst', 'zustand' => $inhalt === null ? 'ohne_plus' : $zustand,
			'version' => $inhalt === null ? null : 4, 'stand' => $inhalt === null ? null : '2027-02-01', 'pruefen_bis' => null, 'nutzbar_bis' => null, 'letzter_abruf' => null, 'letzter_fehler' => null]);
		return new Regelstand($i);
	}

	/** @return list<array{string, ?string, ?string}> code, feld, regel */
	private static function meldungen(Regelstand $s, Rechnung $r, ?Erkennung $e = null): array {
		$aus = [];
		foreach ((new Schnellcheck(null, $s))->pruefe($r, $e ?? self::erk()) as $a) {
			$aus[] = [$a['code'], $a['feld'], $a['regel'] ?? null];
		}
		return $aus;
	}

	public function testPaketDesLizenzserversIstGueltigUndGanzAusfuehrbar(): void {
		$q = new GepflegteInhalte();
		self::assertSame(['codelisten' => 'pruefdienst', 'regelstand' => 'pruefdienst'], $q->inhaltPakete());
		self::assertTrue($q->inhaltPruefen('regelstand', self::paket()));
		self::assertFalse($q->inhaltPruefen('codelisten', self::paket()));
		$info = $this->stand(self::paket())->info();
		self::assertSame(['paket', '2027-02-01', 4, 'aktuell', 0], [$info['quelle'], $info['stand'], $info['version'], $info['zustand'], $info['uebersprungen']]);
		self::assertSame(count(self::paket()['regeln']), $info['regeln']);
	}

	public function testEingebauterStandIstGueltigUndTeilDesPakets(): void {
		$e = RegelstandEingebaut::inhalt();
		self::assertTrue(Regelstand::inhaltGueltig($e));
		$p = self::paket();
		foreach (['quelle', 'regelwerk', 'formate', 'neuerungen', 'fristen'] as $k) {
			self::assertSame($p[$k], $e[$k], $k . ' wie Paket Version 1');
		}
		$nachId = array_column($p['regeln'], null, 'id');
		self::assertNotSame([], $e['regeln']);
		foreach ($e['regeln'] as $r) {
			self::assertSame($nachId[$r['id']] ?? null, $r, 'eingebaute Regel ' . $r['id'] . ' steht so auch im Paket');
			self::assertArrayHasKey('code', $r, 'eingebaut sind nur die bisherigen Pflichtangaben');
		}
		$info = (new Regelstand())->info();
		self::assertSame(['eingebaut', RegelstandEingebaut::STAND, null, 'keins'], [$info['quelle'], $info['stand'], $info['version'], $info['zustand']]);
	}

	public function testGuteRechnungMitPaketNurOhneLeistungsdatum(): void {
		self::assertSame([], self::meldungen(new Regelstand(), self::gut()));
		// Die Testrechnung hat weder Leistungsdatum noch Zeitraum: BR-DE-TMP-32 ist nur ein Hinweis
		self::assertSame([['regel_fehlt', 'BT-72', 'BR-DE-TMP-32']], self::meldungen($this->stand(self::paket()), self::gut()));
	}

	public function testXRechnungRegelnNurMitPaketUndNurFuerXRechnung(): void {
		$r = self::gut();
		$r->leistungsdatum = '2026-11-01';
		$r->kaeuferReferenz = null;
		$r->verkaeufer['kontakt']['telefon'] = 'ab';
		$r->kaeufer['e_adresse'] = null;
		self::assertSame([], self::meldungen(new Regelstand(), $r), 'eingebauter Stand kennt BR-DE nicht');
		self::assertSame([
			['regel_fehlt', 'BT-10', 'BR-DE-15'],
			['regel_format', 'BT-42', 'BR-DE-27'],
			['regel_fehlt', 'BT-49', 'PEPPOL-EN16931-R010'],
		], self::meldungen($this->stand(self::paket()), $r));
		// Peppol: nur die Peppol-Regeln
		self::assertSame([['regel_fehlt', 'BT-49', 'PEPPOL-EN16931-R010']],
			self::meldungen($this->stand(self::paket()), $r, self::erk('urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0')));
		// XRechnung 2.3: R010 gilt erst ab 3.0 (die Version selbst ist am Rechnungsdatum veraltet)
		$r->datum = '2023-09-01';
		self::assertSame([['regel_fehlt', 'BT-10', 'BR-DE-15'], ['regel_format', 'BT-42', 'BR-DE-27']],
			self::meldungen($this->stand(self::paket()), $r, self::erk('urn:cen.eu:en16931:2017#compliant#urn:xoev-de:kosit:standard:xrechnung_2.3')));
	}

	public function testBedingteRegeln(): void {
		$s = $this->stand(self::paket());
		$r = self::gut();
		$r->leistungsdatum = '2026-11-01';
		$r->zahlung['art_code'] = '59';
		$r->zahlung['mandat'] = 'M-1';
		$r->zahlung['belastetes_konto'] = 'DE00 kaputt';
		$codes = self::meldungen($s, $r);
		self::assertContains(['regel_format', 'BT-91', 'BR-DE-20'], $codes);
		self::assertContains(['regel_fehlt', 'BT-90', 'BR-DE-30'], $codes);
		self::assertNotContains(['regel_fehlt', 'BG-19', 'BR-DE-25-a'], $codes);
		$r->belegtyp = '384';
		self::assertContains(['regel_fehlt', 'BT-25', 'BR-DE-26'], self::meldungen($s, $r));
		$r->belegtyp = '71';
		self::assertContains(['regel_wert', 'BT-3', 'BR-DE-17'], self::meldungen($s, $r));
	}

	public function testBisherigePflichtangabenBleibenGleich(): void {
		foreach ([new Regelstand(), $this->stand(self::paket())] as $s) {
			$r = self::gut();
			$r->nummer = null;
			$r->verkaeufer['ust_id'] = null;
			$r->verkaeufer['steuernr'] = null;
			$m = self::meldungen($s, $r);
			self::assertSame(['fehlt_nummer', 'BT-1', null], $m[0]);
			self::assertContains(['fehlt_steuerkennung', 'BT-31', null], $m);
		}
	}

	public function testVersionAmRechnungsdatum(): void {
		$s = new Regelstand();
		$xr23 = self::erk('urn:cen.eu:en16931:2017#compliant#urn:xoev-de:kosit:standard:xrechnung_2.3');
		self::assertSame(['code' => 'version_veraltet', 'stufe' => 'warnung', 'feld' => 'BT-24', 'soll' => 'XRechnung 3.0', 'ist' => 'XRechnung 2.3', 'datum' => '2024-01-31'],
			$s->versionHinweis($xr23, '2026-11-03'));
		self::assertNull($s->versionHinweis($xr23, '2023-09-01'), 'damals gültig');
		self::assertSame('2023-08-01', $s->versionHinweis(self::erk(), '2023-05-01')['datum'] ?? null, '3.0 vor dem Stichtag');
		self::assertNull($s->versionHinweis(self::erk(), '2026-11-03'));
		self::assertNull($s->versionHinweis(self::erk('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3'), null, '2026-12-21'), '3.x → 3.0');
		$neu = $s->versionHinweis(self::erk('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_4.0'), '2026-12-21');
		self::assertNotNull($neu);
		self::assertSame(['version_neu', 'XRechnung 4.0', null], [$neu['code'], $neu['ist'] ?? null, array_key_exists('datum', $neu) ? $neu['datum'] : 'x']);
		// ohne lesbares Datum zählt heute
		self::assertSame('version_veraltet', $s->versionHinweis($xr23, 'kaputt', '2026-12-21')['code'] ?? null);
		// in der Prüfung: direkt nach dem Hinweis auf Buchungshilfe, vor den Pflichtangaben
		$r = self::gut();
		$r->nummer = null;
		self::assertSame([['version_veraltet', 'BT-24', null], ['fehlt_nummer', 'BT-1', null]], self::meldungen($s, $r, $xr23));
	}

	public function testPaketHatVorrang(): void {
		$p = self::paket();
		$p['regeln'][0]['stufe'] = 'hinweis';
		$p['formate'][6]['gilt_bis'] = '2030-12-31';
		$s = $this->stand($p);
		$r = self::gut();
		$r->nummer = null;
		$a = (new Schnellcheck(null, $s))->pruefe($r, self::erk('urn:cen.eu:en16931:2017#compliant#urn:xoev-de:kosit:standard:xrechnung_2.3'));
		self::assertSame(['fehlt_nummer', 'hinweis'], [$a[0]['code'], $a[0]['stufe']], '2.3 laut Paket noch angenommen, BR-02 nur Hinweis');
	}

	public function testUnbekannteRegelnWerdenUebersprungen(): void {
		$p = self::paket();
		$p['regeln'][] = ['id' => 'BR-NEU-1', 'art' => 'summe', 'felder' => ['BT-106'], 'stufe' => 'warnung'];
		$p['regeln'][] = ['id' => 'BR-NEU-2', 'art' => 'pflicht', 'felder' => ['BT-DEX-001'], 'stufe' => 'warnung'];
		$p['regeln'][] = ['id' => 'BR-NEU-3', 'art' => 'pflicht', 'felder' => ['BT-10'], 'stufe' => 'warnung', 'nur_montags' => true];
		$p['regeln'][] = ['id' => 'BR-NEU-4', 'art' => 'format', 'felder' => ['BT-10'], 'format' => 'leitweg', 'stufe' => 'warnung'];
		self::assertTrue(Regelstand::inhaltGueltig($p));
		$s = $this->stand($p);
		self::assertSame(4, $s->info()['uebersprungen']);
		self::assertSame('paket', $s->quelle());
		$r = self::gut();
		$r->leistungsdatum = '2026-11-01';
		$r->kaeuferReferenz = null;
		self::assertSame([['regel_fehlt', 'BT-10', 'BR-DE-15']], self::meldungen($s, $r));
	}

	public function testKaputtesPaketWirdNieBenutzt(): void {
		$p = self::paket();
		foreach ([
			static fn (array $p): array => ['quelle' => ['x']] + $p,
			static function (array $p): array {
				$p['regeln'][0]['id'] = 'br 02';
				return $p;
			},
			static function (array $p): array {
				$p['regeln'][] = $p['regeln'][0];
				return $p;
			},
			static function (array $p): array {
				$p['formate'][0]['gilt_bis'] = '2017-01-01';
				return $p;
			},
			static function (array $p): array {
				unset($p['fristen'][0]['text']['en']);
				return $p;
			},
			static function (array $p): array {
				$p['neuerungen'][0]['text']['xx'] = 'Hallo';
				return $p;
			},
			static function (array $p): array {
				$p['fristen'][0]['land'] = 'Deutschland';
				return $p;
			},
		] as $i => $kaputt) {
			$k = $kaputt($p);
			self::assertFalse(Regelstand::inhaltGueltig($k), 'Fall ' . $i);
			$s = $this->stand($k);
			self::assertSame('eingebaut', $s->quelle(), 'Fall ' . $i);
			self::assertSame('eingebaut', $s->info()['quelle']);
		}
	}

	public function testUebersichtMitStatus(): void {
		$u = (new Regelstand())->uebersicht('2026-12-21');
		$status = array_column(array_map(static fn (array $f): array => [$f['name'], $f['status']], $u['formate']), 1, 0);
		self::assertSame('veraltet', $status['XRechnung 2.3']);
		self::assertSame('gilt', $status['XRechnung 3.0']);
		self::assertSame('angekuendigt', $status['XRechnung 4.0']);
		self::assertSame('2026-10-13', $u['neuerungen'][0]['datum'], 'neueste zuerst');
		self::assertSame('2020-11-27', $u['fristen'][0]['ab'], 'Fristen nach Datum');
		self::assertSame('eingebaut', $u['quelle']);
	}

	public function testFormatpruefungen(): void {
		$s = $this->stand(self::paket());
		$r = self::gut();
		$r->leistungsdatum = '2026-11-01';
		foreach (['a@b.de' => true, 'anna@lieferant.example' => false, 'an na@x.de' => true, '.anna@x.de' => true, 'anna@@x.de' => true, 'anna.@x.de' => true] as $mail => $meldung) {
			$r->verkaeufer['kontakt']['email'] = $mail;
			self::assertSame($meldung, in_array(['regel_format', 'BT-43', 'BR-DE-28'], self::meldungen($s, $r), true), $mail);
		}
	}
}
