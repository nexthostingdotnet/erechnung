<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Eingang;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Eingang\LieferantService;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Leser\KeineRechnung;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Pruefung\Zugang;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\VerlaufService;
use OCA\ERechnung\Sperre\SperreService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Storage\IStorage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Sicherheit-6 Nr. 124: Mail- und Upload-Weg lesen erst und legen dann ab. Stirbt der Prozess beim Lesen, liegt nichts
 * im Eingang, das der Nachlauf danach immer wieder anfasst. Gelesen wird dabei nur einmal.
 */
class ErstLesenTest extends TestCase {
	public function testErstLesenDannAblegen(): void {
		$reihenfolge = [];
		$speicher = $this->createMock(IStorage::class);
		$speicher->method('getId')->willReturn('home::chef');
		$speicher->method('instanceOfStorage')->willReturn(false);
		$eingang = $this->createMock(Folder::class);
		$eingang->method('getId')->willReturn(10);
		$eingang->method('getStorage')->willReturn($speicher);
		$datei = $this->createMock(File::class);
		$datei->method('getId')->willReturn(77);
		$datei->method('getName')->willReturn('x.xml');
		$datei->method('getParent')->willReturn($eingang);
		$datei->method('getStorage')->willReturn($speicher);
		$datei->method('getSize')->willReturn(7);
		$datei->method('getContent')->willReturn('<kaputt');
		$eingang->method('newFile')->willReturnCallback(static function () use (&$reihenfolge, $datei): File {
			$reihenfolge[] = 'ablegen';
			return $datei;
		});
		$ordner = $this->createMock(Ordner::class);
		$ordner->method('eingang')->willReturn($eingang);
		$ordner->method('freierName')->willReturnArgument(1);
		$ordner->expects(self::once())->method('verschiebe');
		$leser = $this->createMock(RechnungsLeser::class);
		$leser->expects(self::once())->method('lies')->willReturnCallback(static function () use (&$reihenfolge): never {
			$reihenfolge[] = 'lesen';
			throw new KeineRechnung('xml_ungueltig');
		});
		$belege = $this->createMock(BelegMapper::class);
		$belege->method('mitDatei')->willReturn(null);
		$lizenz = $this->createMock(Lizenz::class);
		$lizenz->method('hat')->willReturn(true);
		$verlauf = $this->createMock(VerlaufService::class);
		$verlauf->expects(self::once())->method('schreibe')->with(4, null, null, 'nicht_erkannt', null, null, 'Datei 77: xml_ungueltig');
		$v = new Verarbeitung($belege, $leser, $this->createMock(LieferantService::class), $ordner, $this->createMock(SperreService::class), $verlauf,
			$this->createMock(Einstellungen::class), $lizenz, $this->createMock(ITimeFactory::class),
			$this->createMock(IEventDispatcher::class), $this->createMock(LoggerInterface::class), $this->createMock(Zugang::class));
		$a = new Ablage();
		$a->setId(4);
		self::assertNull($v->ablegenUndVerarbeiten($a, 'x.xml', '<kaputt', 'mail', 1));
		self::assertSame(['lesen', 'ablegen'], $reihenfolge);
	}
}
