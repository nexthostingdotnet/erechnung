<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Migration;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\BackgroundJob\EingangNachlaufJob;
use OCA\ERechnung\BackgroundJob\EingangVerarbeitenJob;
use OCA\ERechnung\BackgroundJob\IntegritaetJob;
use OCA\ERechnung\BackgroundJob\PostfachAbrufJob;
use OCA\ERechnung\BackgroundJob\PruefJob;
use OCA\ERechnung\BackgroundJob\ScanJob;
use OCA\ERechnung\BackgroundJob\VerlaufAnkerJob;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use OCP\Notification\IManager;

/**
 * Reparaturschritt <uninstall>: entfernt NUR Hintergrundjobs und Benachrichtigungen.
 *
 * Nextcloud führt Uninstall-Schritte schon beim DEAKTIVIEREN aus (AppManager::disableApp), auch wenn Nextcloud die
 * App bei einem Upgrade wegen max-version selbst abschaltet. Daten (Tabellen, Verlauf, Sperren) werden hier deshalb
 * nie gelöscht; das geht nur ausdrücklich mit „occ erechnung:entfernen --bestaetigen“ (Service\Entfernen).
 *
 * @psalm-api
 */
class Deinstallation implements IRepairStep {
	public const JOBS = [EingangVerarbeitenJob::class, EingangNachlaufJob::class, PruefJob::class, ScanJob::class, IntegritaetJob::class, VerlaufAnkerJob::class, PostfachAbrufJob::class];

	public function __construct(
		private IJobList $jobs,
		private IManager $benachrichtigungen,
	) {
	}

	#[\Override]
	public function getName(): string {
		return 'E-Rechnung: Hintergrundjobs und Benachrichtigungen entfernen (Daten bleiben)';
	}

	#[\Override]
	public function run(IOutput $output): void {
		foreach (self::JOBS as $job) {
			$this->jobs->remove($job);
		}
		$n = $this->benachrichtigungen->createNotification();
		$n->setApp(Application::APP_ID);
		$this->benachrichtigungen->markProcessed($n);
	}
}
