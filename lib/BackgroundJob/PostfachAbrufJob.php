<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Mail\Abruf;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Mail-Eingang: alle 5 Minuten alle aktiven Postfächer abrufen (nur mit Plus „mail“, sonst tut der Job nichts).
 * Doppellauf verhindert zusätzlich die Sperre je Postfach in Abruf.
 *
 * @psalm-api
 */
class PostfachAbrufJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Abruf $abruf,
		private Lizenz $lizenz,
	) {
		parent::__construct($time);
		$this->setInterval(300);
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		if (!$this->lizenz->hat('mail')) {
			return;
		}
		$this->abruf->alle();
	}
}
