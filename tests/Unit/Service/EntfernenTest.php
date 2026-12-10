<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Export\ExportService;
use OCA\ERechnung\Service\Entfernen;
use OCA\ERechnung\Tests\Unit\Hilfe\QbAttrappe;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\ITempManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EntfernenTest extends TestCase {
	use QbAttrappe;

	private IDBConnection&MockObject $db;
	private IAppConfig&MockObject $config;
	private AblageMapper&MockObject $ablagen;
	private Ordner&MockObject $ordner;

	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('tableExists')->willReturn(true);
		$this->db->method('getQueryBuilder')->willReturnCallback(fn () => $this->qb());
		$this->config = $this->createMock(IAppConfig::class);
		$this->ablagen = $this->createMock(AblageMapper::class);
		$this->ordner = $this->createMock(Ordner::class);
	}

	private function dienst(string|false $tmp = false, ?IAppData $appData = null): Entfernen {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturn($tmp);
		return new Entfernen($this->db, $this->config, $this->ablagen, $this->createMock(BelegMapper::class), $this->ordner,
			$this->createMock(ExportService::class), $temp, $this->createMock(ITimeFactory::class),
			$this->createMock(LoggerInterface::class), $appData ?? $this->createMock(IAppData::class));
	}

	private function eineAblage(): Ablage {
		$a = new Ablage();
		$a->setId(3);
		$a->setName('Firma');
		$this->ablagen->method('alle')->willReturn([$a]);
		return $a;
	}

	public function testOhneAbschlussZipBleibtAllesStehen(): void {
		$this->eineAblage();
		$this->db->expects(self::never())->method('dropTable');
		$this->config->expects(self::never())->method('deleteKey');
		$meldungen = [];
		// keine Temp-Datei: ZIP kann nicht entstehen
		self::assertFalse($this->dienst(false)->alles(static function (string $t, bool $f) use (&$meldungen): void {
			$meldungen[] = [$t, $f];
		}));
		self::assertTrue($meldungen[0][1]);
	}

	public function testNewFileSchliesstStromSelbst(): void {
		$this->eineAblage();
		$ordner = $this->createMock(Folder::class);
		// wie Nextcloud: newFile() schließt den übergebenen Strom (Klicktest: fclose-Fehler blockierte das Entfernen)
		$datei = $this->createMock(File::class);
		$ordner->expects(self::once())->method('newFile')->willReturnCallback(static function (string $n, mixed $inhalt) use ($datei): File {
			if (is_resource($inhalt)) {
				fclose($inhalt);
			}
			return $datei;
		});
		$this->ordner->method('ablage')->willReturn($ordner);
		$this->ordner->method('freierName')->willReturn('erechnung-abschluss.zip');
		$this->db->expects(self::exactly(count(Entfernen::TABELLEN)))->method('dropTable');
		$this->config->method('getKeys')->willReturn([]);
		$tmp = (string)tempnam(sys_get_temp_dir(), 'ent');
		self::assertTrue($this->dienst($tmp)->alles(static function (): void {
		}));
		self::assertFileDoesNotExist($tmp);
	}

	public function testBesitzerGeloeschtAbschlussInAppDaten(): void {
		$this->eineAblage();
		$this->ordner->method('ablage')->willThrowException(new NotFoundException('Konto weg'));
		$ziel = $this->createMock(ISimpleFolder::class);
		$ziel->expects(self::once())->method('newFile')
			->with(self::stringStartsWith('ablage-3-abschluss-'), self::stringStartsWith('PK'));
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willThrowException(new NotFoundException('neu'));
		$appData->expects(self::once())->method('newFolder')->with('abschluss')->willReturn($ziel);
		$this->db->expects(self::exactly(count(Entfernen::TABELLEN)))->method('dropTable');
		$this->config->method('getKeys')->willReturn([]);
		$meldungen = [];
		self::assertTrue($this->dienst((string)tempnam(sys_get_temp_dir(), 'ent'), $appData)->alles(static function (string $t, bool $f) use (&$meldungen): void {
			$meldungen[] = [$t, $f];
		}));
		self::assertStringContainsString('abschluss/ablage-3-abschluss-', $meldungen[0][0]);
		self::assertFalse($meldungen[0][1]);
	}

	public function testEntferntTabellenUndEinstellungenAusserLizenz(): void {
		$this->ablagen->method('alle')->willReturn([]);
		$geloescht = [];
		$this->db->expects(self::exactly(count(Entfernen::TABELLEN)))->method('dropTable')
			->willReturnCallback(static function (string $t) use (&$geloescht): void {
				$geloescht[] = $t;
			});
		$this->config->method('getKeys')->with(Application::APP_ID)->willReturn(['lizenz_schluessel', 'scan_stand', 'installed_version', 'lizenz_stand']);
		$keys = [];
		$this->config->method('deleteKey')->willReturnCallback(static function (string $app, string $k) use (&$keys): void {
			$keys[] = $k;
		});
		self::assertTrue($this->dienst()->alles(static function (): void {
		}));
		self::assertSame(Entfernen::TABELLEN, $geloescht);
		self::assertSame(['scan_stand', 'installed_version'], $keys);
	}
}
