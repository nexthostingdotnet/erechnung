<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\SetupChecks;

use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\SetupCheck\ISetupCheck;
use OCP\SetupCheck\SetupResult;

/**
 * Ablagen, deren Besitzerkonto fehlt oder deren Ordner verschwunden sind, und Hinweis auf Funktionskonten:
 * wird das Konto des Besitzers gelöscht, verschwinden auch gesperrte Dateien.
 *
 * @psalm-api
 */
class BesitzerCheck implements ISetupCheck {
	public function __construct(
		private AblageMapper $ablagen,
		private Ordner $ordner,
		private IUserManager $nutzer,
		private IL10N $l,
	) {
	}

	#[\Override]
	public function getCategory(): string {
		return 'system';
	}

	#[\Override]
	public function getName(): string {
		return $this->l->t('E-Invoice Inbox: storage folders');
	}

	#[\Override]
	public function run(): SetupResult {
		$kaputt = [];
		foreach ($this->ablagen->alle() as $a) {
			if ($this->nutzer->get($a->getBesitzerUid()) === null) {
				$kaputt[] = $a->getName();
				continue;
			}
			try {
				$this->ordner->eingang($a);
				$this->ordner->ablage($a);
			} catch (\Throwable) {
				$kaputt[] = $a->getName();
			}
		}
		if ($kaputt !== []) {
			return SetupResult::error($this->l->t('These invoice archives have no owner account or their folders are missing: %s', [implode(', ', $kaputt)]));
		}
		return SetupResult::success();
	}
}
