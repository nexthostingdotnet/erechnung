<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\Service\Scanner;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;

/**
 * Altbestand nach E-Rechnungen durchsuchen (vom Admin gestartet): 500 Dateien je Lauf, danach neu einreihen.
 *
 * @psalm-api
 */
class ScanJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private Scanner $scanner,
		private IJobList $jobs,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$r = $this->scanner->schritt(500);
		if (!$r['fertig']) {
			$this->jobs->add(self::class, ['weiter' => $r['stand']]);
		}
	}
}
