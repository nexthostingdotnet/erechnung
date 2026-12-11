<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Lieferant;
use OCA\ERechnung\Db\LieferantMapper;
use OCA\ERechnung\Eingang\LieferantService;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Service\Rechte;
use OCA\ERechnung\Service\StatusFehler;
use OCA\ERechnung\Service\StatusService;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheit-6 Nr. 134: Statuswechsel nur, wenn die Datei noch die eingegangene ist.
 * Sicherheit-6 Nr. 135: Die IBAN gilt erst nach Freigabe oder „bezahlt“ als bekannt, nicht schon beim Eingang.
 */
class StatusServiceTest extends TestCase {
	private const INHALT = '<Invoice>IBAN DE02120300000000202051</Invoice>';

	private string $dateiInhalt = self::INHALT;
	private bool $dateiDa = true;
	private LieferantMapper&MockObject $lieferanten;
	private ?Lieferant $lieferant = null;

	private function dienst(): StatusService {
		$belege = $this->createMock(BelegMapper::class);
		$belege->method('update')->willReturnArgument(0);
		$verlauf = $this->createMock(VerlaufService::class);
		$verlauf->method('gesperrt')->willReturnCallback(static fn (int $id, callable $f): mixed => $f());
		$rechte = $this->createMock(Rechte::class);
		$rechte->method('darf')->willReturn(true);
		$ordner = $this->createMock(Ordner::class);
		$ordner->method('datei')->willReturnCallback(function (): ?File {
			if (!$this->dateiDa) {
				return null;
			}
			$d = $this->createMock(File::class);
			$d->method('fopen')->willReturnCallback(function () {
				$h = fopen('php://memory', 'w+');
				self::assertIsResource($h);
				fwrite($h, $this->dateiInhalt);
				rewind($h);
				return $h;
			});
			return $d;
		});
		$this->lieferanten = $this->createMock(LieferantMapper::class);
		$this->lieferanten->method('finde')->willReturnCallback(fn (int $id): ?Lieferant => $this->lieferant);
		return new StatusService($belege, $verlauf, $rechte, $this->createMock(IDBConnection::class), $this->createMock(ITimeFactory::class),
			$this->createMock(IEventDispatcher::class), $ordner, new LieferantService($this->lieferanten));
	}

	private static function ablage(): Ablage {
		$a = new Ablage();
		$a->setId(3);
		$a->setVierAugen(0);
		return $a;
	}

	private static function beleg(string $status): Beleg {
		$b = new Beleg();
		$b->setId(8);
		$b->setAblageId(3);
		$b->setFileId(77);
		$b->setStatus($status);
		$b->setSha256Datei(hash('sha256', self::INHALT));
		$b->setLieferantId(5);
		$b->setIban('DE02120300000000202051');
		return $b;
	}

	public function testUnveraenderteDateiDarfWeiter(): void {
		$b = $this->dienst()->wechsle('lea', self::ablage(), self::beleg('neu'), 'pruefen');
		self::assertSame('geprueft', $b->getStatus());
	}

	/** Angriff: guter Inhalt geprüft, danach unter derselben Datei-ID überschrieben (andere IBAN). */
	public function testVeraenderteDateiWirdAbgelehnt(): void {
		$this->dateiInhalt = '<Invoice>IBAN DE89370400440532013000</Invoice>';
		foreach (['neu' => 'pruefen', 'geprueft' => 'freigeben', 'freigegeben' => 'bezahlt', 'dublette' => 'behalten'] as $status => $aktion) {
			try {
				$this->dienst()->wechsle('lea', self::ablage(), self::beleg($status), $aktion, ['bezahlt_am' => '2026-12-11']);
				self::fail($aktion . ' trotz veränderter Datei');
			} catch (StatusFehler $e) {
				self::assertSame('datei_veraendert', $e->grund, $aktion);
			}
		}
	}

	public function testFehlendeDateiWirdAbgelehnt(): void {
		$this->dateiDa = false;
		$this->expectExceptionObject(new StatusFehler('datei_veraendert'));
		$this->dienst()->wechsle('lea', self::ablage(), self::beleg('geprueft'), 'freigeben');
	}

	/** Eine veränderte Rechnung muss sich trotzdem ablehnen lassen. */
	public function testAblehnenGehtAuchBeiVeraenderterDatei(): void {
		$this->dateiInhalt = 'anders';
		$b = $this->dienst()->wechsle('lea', self::ablage(), self::beleg('geprueft'), 'ablehnen', ['grund' => 'Datei verändert']);
		self::assertSame('abgelehnt', $b->getStatus());
	}

	public function testIbanErstBeiFreigabeBekannt(): void {
		$l = new Lieferant();
		$l->setId(5);
		$l->setAblageId(3);
		$l->setLetzteIban('DE89370400440532013000');
		$this->lieferant = $l;
		$d = $this->dienst();
		$this->lieferanten->expects(self::never())->method('update');
		$d->wechsle('lea', self::ablage(), self::beleg('neu'), 'pruefen');
		self::assertSame('DE89370400440532013000', $l->getLetzteIban(), 'Prüfen merkt nichts');
	}

	public function testIbanBeiFreigabeGemerkt(): void {
		$l = new Lieferant();
		$l->setId(5);
		$l->setAblageId(3);
		$this->lieferant = $l;
		$d = $this->dienst();
		$this->lieferanten->expects(self::once())->method('update')->with($l);
		$d->wechsle('lea', self::ablage(), self::beleg('geprueft'), 'freigeben');
		self::assertSame('DE02120300000000202051', $l->getLetzteIban());
	}

	/** Angriffsweg aus Nr. 135: zwei Fälschungen mit Täter-IBAN, beide abgelehnt; die echte Rechnung bleibt ohne Warnung. */
	public function testAbgelehnteFaelschungVerschiebtDieWarnungNicht(): void {
		$l = new Lieferant();
		$l->setLetzteIban('DE02120300000000202051');
		$s = new LieferantService($this->createMock(LieferantMapper::class));
		self::assertTrue($s->ibanNeu($l, 'DE89370400440532013000'), 'Fälschung 1 warnt');
		self::assertTrue($s->ibanNeu($l, 'DE89370400440532013000'), 'Fälschung 2 warnt auch');
		self::assertFalse($s->ibanNeu($l, 'DE02120300000000202051'), 'echte Rechnung ohne Warnung');
		self::assertSame('DE02120300000000202051', $l->getLetzteIban());
	}
}
