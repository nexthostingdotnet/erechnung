<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Export;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\ExportMapper;
use OCA\ERechnung\Db\Rolle;
use OCA\ERechnung\Db\RolleMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Export\ExportService;
use OCA\ERechnung\Service\Rechte;
use OCA\ERechnung\Service\VerlaufAnker;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/** M3: Ein Export der Rolle „leser“ darf den Exportstand (exportiert_am, „nur neue“) nicht verändern. */
class ExportStandTest extends TestCase {
	/** @return list<Beleg> */
	private static function belege(): array {
		$neu = new Beleg();
		$neu->setId(1);
		$alt = new Beleg();
		$alt->setId(2);
		$alt->setExportiertAm(100);
		return [$neu, $alt];
	}

	private function dienst(BelegMapper $belege): ExportService {
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(5000);
		return new ExportService($belege, $this->createMock(ExportMapper::class), $this->createMock(Ordner::class), $this->createMock(VerlaufService::class), $zeit, $this->createMock(VerlaufAnker::class));
	}

	private static function ablage(): Ablage {
		$a = new Ablage();
		$a->setId(3);
		return $a;
	}

	public function testOhneStandSetzenBleibtExportiertAmLeer(): void {
		$m = $this->createMock(BelegMapper::class);
		$m->expects(self::never())->method('update');
		$b = self::belege();
		$this->dienst($m)->protokolliere(self::ablage(), 'leser', 'csv', null, null, $b, false);
		self::assertNull($b[0]->getExportiertAm());
	}

	public function testMitStandSetzenNurNeue(): void {
		$m = $this->createMock(BelegMapper::class);
		$m->expects(self::once())->method('update');
		$b = self::belege();
		$this->dienst($m)->protokolliere(self::ablage(), 'buha', 'csv', null, null, $b, true);
		self::assertSame(5000, $b[0]->getExportiertAm());
		self::assertSame(100, $b[1]->getExportiertAm());
	}

	public function testWerDenStandSetzt(): void {
		$rollen = $this->createMock(RolleMapper::class);
		$rollen->method('fuerNutzer')->willReturnCallback(static function (string $uid): array {
			$r = new Rolle();
			$r->setAblageId(3);
			$r->setRolle(['leser' => 'leser', 'buha' => 'buchhaltung', 'chef' => 'leser'][$uid] ?? 'bearbeiter');
			return [$r];
		});
		$gruppen = $this->createMock(IGroupManager::class);
		$gruppen->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'chef');
		$gruppen->method('getUserGroupIds')->willReturn([]);
		$nutzer = $this->createMock(IUserManager::class);
		$nutzer->method('get')->willReturn($this->createMock(IUser::class));
		$r = new Rechte($rollen, $this->createMock(AblageMapper::class), $gruppen, $nutzer, $this->createMock(\OCP\Group\ISubAdmin::class));
		self::assertFalse($r->setztExportstand('leser', self::ablage()));
		self::assertTrue($r->setztExportstand('buha', self::ablage()));
		self::assertTrue($r->setztExportstand('chef', self::ablage()));
		self::assertFalse($r->setztExportstand('bearb', self::ablage()));
	}
}
