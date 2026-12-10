<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\Db\Verlauf;
use OCA\ERechnung\Db\VerlaufMapper;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;

class VerlaufServiceTest extends TestCase {
	/** @var list<Verlauf> */
	private array $zeilen = [];

	private function dienst(string $secret = 'geheim'): VerlaufService {
		$m = $this->createMock(VerlaufMapper::class);
		$m->method('letzteKette')->willReturnCallback(fn (): string => $this->zeilen === [] ? VerlaufMapper::START : end($this->zeilen)->getKette());
		$m->method('insert')->willReturnCallback(function (Verlauf $v): Verlauf {
			$v->setId(count($this->zeilen) + 1);
			$this->zeilen[] = $v;
			return $v;
		});
		$m->method('block')->willReturnCallback(fn (int $ablage, int $nach): array => array_values(array_filter($this->zeilen, static fn (Verlauf $v): bool => $v->getId() > $nach)));
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(1765000000);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('secret')->willReturn($secret);
		return new VerlaufService($m, $zeit, $this->createMock(ILockingProvider::class), $config);
	}

	/** Alter Eintrag v1 (SHA-256 über \n-getrennte Felder), wie ihn frühere Versionen geschrieben haben. */
	private function v1(string $aktion, ?string $notiz = null): void {
		$v = new Verlauf();
		$v->setId(count($this->zeilen) + 1);
		$v->setAblageId(3);
		$v->setAktion($aktion);
		$v->setNotiz($notiz);
		$v->setZeit(1764000000);
		$vorher = $this->zeilen === [] ? VerlaufMapper::START : end($this->zeilen)->getKette();
		$v->setKette(hash('sha256', implode("\n", ['nh-erechnung-verlauf-v1', $vorher, '3', '', '', $aktion, '', '', (string)$notiz, '1764000000'])));
		$this->zeilen[] = $v;
	}

	public function testNeueEintraegeMitHmac(): void {
		$d = $this->dienst();
		$d->schreibe(3, 7, 'lea', 'status', 'neu', 'geprueft', "zeile1\nzeile2");
		$k = $this->zeilen[0]->getKette();
		self::assertStringStartsWith(VerlaufService::V2, $k);
		self::assertLessThanOrEqual(64, strlen($k), 'passt in die Spalte');
		self::assertSame(['geprueft' => 1, 'fehler_bei' => null, 'ende' => $k, 'grund' => null], $d->pruefe(3));
		// Ohne das secret lässt sich die Kette nicht nachrechnen
		self::assertNotSame($k, $this->dienst('anderes')->kette($this->zeilen[0], VerlaufMapper::START));
	}

	/** Sicherheit-2 Nr. 18: Wer die ganze Kette durch eine selbst gerechnete v1-Kette ersetzt, fällt sofort auf. */
	public function testReineV1KetteWirdAbgelehnt(): void {
		$this->v1('anlegen');
		$this->v1('status', 'alt');
		$r = $this->dienst()->pruefe(3);
		self::assertSame(1, $r['fehler_bei']);
		self::assertSame(VerlaufMapper::START, $r['ende']);
	}

	/** Sicherheit-2 Nr. 18: Abschneiden am Ende ist nur über das außerhalb aufgehobene Kettenende sichtbar. */
	public function testAbschneidenSichtbarUeberKettenende(): void {
		$d = $this->dienst();
		$d->schreibe(3, null, 'lea', 'anlegen');
		$d->schreibe(3, 7, 'lea', 'status', 'neu', 'geprueft');
		$d->schreibe(3, 7, 'lea', 'status', 'geprueft', 'freigegeben');
		$text = $d->standText(3, 'Firma', 1765000000);
		$vorher = $d->pruefe(3);
		self::assertStringContainsString('Einträge: 3', $text);
		self::assertStringContainsString('Letzter Kettenwert: ' . $vorher['ende'], $text);
		array_pop($this->zeilen);
		$nachher = $d->pruefe(3);
		self::assertNull($nachher['fehler_bei'], 'die Kette selbst bleibt gültig');
		self::assertSame(2, $nachher['geprueft']);
		self::assertNotSame($vorher['ende'], $nachher['ende']);
	}

	/** Sicherheit-3, Rest Nr. 18: eine ganz gelöschte Kette meldet nicht mehr „0 Einträge, in Ordnung“. */
	public function testGeloeschteKetteIstFehler(): void {
		$r = $this->dienst()->pruefe(3);
		self::assertSame('leer', $r['grund']);
		self::assertNotNull($r['fehler_bei']);
		self::assertStringContainsString('gelöscht', VerlaufService::ergebnisText($r));
		self::assertStringNotContainsString('in Ordnung', $this->dienst()->standText(3, 'Firma', 1765000000));
	}

	/** Sicherheit-3, Rest Nr. 18: aufgehobene Stände decken Abschneiden und Austauschen auf. */
	public function testAnkerDeckenAbschneidenUndAustauschAuf(): void {
		$d = $this->dienst();
		$d->schreibe(3, null, 'lea', 'anlegen');
		$d->schreibe(3, 7, 'lea', 'status', 'neu', 'geprueft');
		$d->schreibe(3, 7, 'lea', 'status', 'geprueft', 'freigegeben');
		$anker = [3 => $d->pruefe(3)['ende']];
		self::assertNull($d->pruefe(3, $anker)['grund']);
		// Am Ende abgeschnitten
		$letzte = array_pop($this->zeilen);
		self::assertSame('anker', $d->pruefe(3, $anker)['grund']);
		// Mit dem gleichen Inhalt neu geschrieben: Kette gültig, aber anderer Wert (andere Zeit oder Schlüssel fehlt dem Angreifer)
		$this->zeilen[] = $letzte;
		$letzte->setNotiz('nachgetragen');
		$letzte->setKette($d->kette($letzte, $this->zeilen[1]->getKette()));
		$r = $d->pruefe(3, $anker);
		self::assertSame('anker', $r['grund']);
		// Neue Einträge nach dem Anker sind in Ordnung
		$this->zeilen = [];
		$d->schreibe(3, null, 'lea', 'anlegen');
		$a2 = [1 => $d->pruefe(3)['ende']];
		$d->schreibe(3, 7, 'lea', 'status', 'neu', 'geprueft');
		self::assertNull($d->pruefe(3, $a2)['grund']);
	}

	public function testV1NachV2IstHerabstufung(): void {
		$d = $this->dienst();
		$d->schreibe(3, null, 'lea', 'anlegen');
		$this->v1('status');
		self::assertSame(2, $d->pruefe(3)['fehler_bei']);
	}

	public function testVeraenderungFaellt(): void {
		$d = $this->dienst();
		$d->schreibe(3, null, 'lea', 'anlegen');
		$d->schreibe(3, null, 'lea', 'status', 'neu', 'geprueft');
		$this->zeilen[1]->setNeu('bezahlt');
		self::assertSame(2, $d->pruefe(3)['fehler_bei']);
	}

	/** Die Kette ist längenkodiert: Zeilenumbrüche in einem Feld sehen nicht wie Feldgrenzen aus. */
	public function testFeldgrenzenEindeutig(): void {
		$a = new Verlauf();
		$a->setAblageId(3);
		$a->setAktion('x');
		$a->setAlt("a\nb");
		$a->setNeu('');
		$a->setNotiz('c');
		$b = new Verlauf();
		$b->setAblageId(3);
		$b->setAktion('x');
		$b->setAlt('a');
		$b->setNeu('b');
		$b->setNotiz("\nc");
		self::assertNotSame($a->kettenTextV2('k'), $b->kettenTextV2('k'));
		$c = new Verlauf();
		$c->setAblageId(3);
		$c->setAktion('x');
		$c->setAlt(null);
		$d = new Verlauf();
		$d->setAblageId(3);
		$d->setAktion('x');
		$d->setAlt('');
		self::assertNotSame($c->kettenTextV2('k'), $d->kettenTextV2('k'));
	}
}
