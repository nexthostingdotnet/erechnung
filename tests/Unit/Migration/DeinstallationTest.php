<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Migration;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Command\Entfernen as EntfernenBefehl;
use OCA\ERechnung\Migration\Deinstallation;
use OCA\ERechnung\Service\Entfernen;
use OCP\App\IAppManager;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Nextcloud führt <uninstall>-Schritte schon beim Deaktivieren aus (AppManager::disableApp). Deshalb darf der
 * Schritt keine Daten löschen; das geht nur über occ erechnung:entfernen --bestaetigen.
 */
class DeinstallationTest extends TestCase {
	public function testUninstallSchrittKannKeineDatenLoeschen(): void {
		$parameter = (new \ReflectionClass(Deinstallation::class))->getConstructor()?->getParameters() ?? [];
		$typen = array_map(static fn (\ReflectionParameter $p): string => (string)$p->getType(), $parameter);
		self::assertSame([IJobList::class, IManager::class], $typen);
	}

	public function testUninstallEntferntNurJobsUndBenachrichtigungen(): void {
		$jobs = $this->createMock(IJobList::class);
		$entfernt = [];
		$jobs->expects(self::exactly(count(Deinstallation::JOBS)))->method('remove')
			->willReturnCallback(static function (string $job) use (&$entfernt): void {
				$entfernt[] = $job;
			});
		$n = $this->createMock(INotification::class);
		$n->expects(self::once())->method('setApp')->with(Application::APP_ID)->willReturnSelf();
		$b = $this->createMock(IManager::class);
		$b->method('createNotification')->willReturn($n);
		$b->expects(self::once())->method('markProcessed')->with($n);
		(new Deinstallation($jobs, $b))->run($this->createMock(IOutput::class));
		self::assertSame(Deinstallation::JOBS, $entfernt);
	}

	public function testInfoXmlNenntDenSchrittUndDenBefehl(): void {
		$xml = simplexml_load_file(__DIR__ . '/../../../appinfo/info.xml');
		self::assertNotFalse($xml);
		$schritte = array_map('strval', iterator_to_array($xml->{'repair-steps'}->uninstall->step, false));
		self::assertContains(Deinstallation::class, $schritte);
		$befehle = array_map('strval', iterator_to_array($xml->commands->command, false));
		self::assertContains(EntfernenBefehl::class, $befehle);
	}

	public function testBefehlOhneBestaetigungAendertNichts(): void {
		$dienst = $this->createMock(Entfernen::class);
		$dienst->expects(self::never())->method('alles');
		$apps = $this->createMock(IAppManager::class);
		$apps->expects(self::never())->method('disableApp');
		$t = new CommandTester(new EntfernenBefehl($dienst, $apps));
		self::assertSame(1, $t->execute([]));
		self::assertStringContainsString('--bestaetigen', $t->getDisplay());
	}

	public function testBefehlMitBestaetigungEntferntUndDeaktiviert(): void {
		$dienst = $this->createMock(Entfernen::class);
		$dienst->expects(self::once())->method('alles')->willReturn(true);
		$apps = $this->createMock(IAppManager::class);
		$apps->expects(self::once())->method('disableApp')->with(Application::APP_ID);
		$t = new CommandTester(new EntfernenBefehl($dienst, $apps));
		self::assertSame(0, $t->execute(['--bestaetigen' => true]));
	}

	public function testBefehlDeaktiviertNichtWennAbschlussFehlt(): void {
		$dienst = $this->createMock(Entfernen::class);
		$dienst->method('alles')->willReturn(false);
		$apps = $this->createMock(IAppManager::class);
		$apps->expects(self::never())->method('disableApp');
		$t = new CommandTester(new EntfernenBefehl($dienst, $apps));
		self::assertSame(1, $t->execute(['--bestaetigen' => true]));
	}
}
