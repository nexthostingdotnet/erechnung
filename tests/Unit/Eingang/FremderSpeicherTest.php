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
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\VerlaufService;
use OCA\ERechnung\Sperre\SperreService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Sicherheit-3 Nr. 74: Der Besitzer einer Ablage schiebt eine mit ihm geteilte Datei in seinen Eingang. Die Datei liegt
 * im Speicher der Eigentümerin; früher wurde sie gelesen, verschoben und bis zu 30 Jahre gesperrt.
 */
class FremderSpeicherTest extends TestCase {
	private function speicher(string $id, bool $geteilt): IStorage {
		$s = $this->createMock(IStorage::class);
		$s->method('getId')->willReturn($id);
		$s->method('instanceOfStorage')->willReturnCallback(static fn (string $k): bool => $geteilt && $k === ISharedStorage::class);
		return $s;
	}

	/** @return array{Verarbeitung, VerlaufService&\PHPUnit\Framework\MockObject\MockObject, Folder} */
	private function aufbau(bool $leserErwartet): array {
		$eingang = $this->createMock(Folder::class);
		$eingang->method('getId')->willReturn(10);
		$eingang->method('getStorage')->willReturn($this->speicher('home::chef', false));
		$ordner = $this->createMock(Ordner::class);
		$ordner->method('eingang')->willReturn($eingang);
		$ordner->expects(self::never())->method('verschiebe');
		$belege = $this->createMock(BelegMapper::class);
		$belege->method('mitDatei')->willReturn(null);
		$belege->expects(self::never())->method('insert');
		$leser = $this->createMock(RechnungsLeser::class);
		$leser->expects($leserErwartet ? self::any() : self::never())->method('lies');
		$sperre = $this->createMock(SperreService::class);
		$sperre->expects(self::never())->method('setzeFuerBeleg');
		$lizenz = $this->createMock(Lizenz::class);
		$lizenz->method('hat')->willReturn(true);
		$verlauf = $this->createMock(VerlaufService::class);
		$v = new Verarbeitung($belege, $leser, $this->createMock(LieferantService::class), $ordner, $sperre, $verlauf,
			$this->createMock(Einstellungen::class), $lizenz, $this->createMock(ITimeFactory::class),
			$this->createMock(IEventDispatcher::class), $this->createMock(LoggerInterface::class), $this->createMock(\OCA\ERechnung\Pruefung\Zugang::class));
		return [$v, $verlauf, $eingang];
	}

	private function datei(Folder $eltern, IStorage $speicher): File {
		$d = $this->createMock(File::class);
		$d->method('getId')->willReturn(77);
		$d->method('getName')->willReturn('rechnung.xml');
		$d->method('getParent')->willReturn($eltern);
		$d->method('getStorage')->willReturn($speicher);
		$d->expects(self::never())->method('getContent');
		$d->expects(self::never())->method('move');
		return $d;
	}

	public function testGeteilteDateiImEingangWirdNichtVerarbeitet(): void {
		[$v, $verlauf, $eingang] = $this->aufbau(false);
		$verlauf->expects(self::once())->method('schreibe')->with(4, null, null, 'nicht_erkannt', null, null, 'Datei 77: fremder_speicher');
		$a = new Ablage();
		$a->setId(4);
		self::assertNull($v->verarbeite($a, $this->datei($eingang, $this->speicher('shared::/fremd', true))));
	}

	public function testDateiAusAnderemSpeicherWirdNichtVerarbeitet(): void {
		[$v, $verlauf, $eingang] = $this->aufbau(false);
		$verlauf->expects(self::once())->method('schreibe')->with(4, null, null, 'nicht_erkannt', null, null, 'Datei 77: fremder_speicher');
		$a = new Ablage();
		$a->setId(4);
		self::assertNull($v->verarbeite($a, $this->datei($eingang, $this->speicher('local::/mnt/extern', false))));
	}

	public function testSelberSpeicher(): void {
		$eingang = $this->createMock(Folder::class);
		$eingang->method('getStorage')->willReturn($this->speicher('home::chef', false));
		$eigen = $this->createMock(File::class);
		$eigen->method('getStorage')->willReturn($this->speicher('home::chef', false));
		$fremd = $this->createMock(File::class);
		$fremd->method('getStorage')->willReturn($this->speicher('home::chef', true));
		self::assertTrue(Ordner::selberSpeicher($eigen, $eingang));
		self::assertFalse(Ordner::selberSpeicher($fremd, $eingang), 'Freigabe-Speicher zählt nie als eigener');
	}
}
