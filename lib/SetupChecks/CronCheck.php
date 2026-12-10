<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\SetupChecks;

use OCA\ERechnung\Db\AblageMapper;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\SetupCheck\ISetupCheck;
use OCP\SetupCheck\SetupResult;

/**
 * Eingang, Prüfung, Mail-Abruf und Integritätsprüfung laufen im Hintergrund: echtes Cron nötig.
 *
 * @psalm-api
 */
class CronCheck implements ISetupCheck {
	public function __construct(
		private IAppConfig $config,
		private AblageMapper $ablagen,
		private IL10N $l,
	) {
	}

	#[\Override]
	public function getCategory(): string {
		return 'system';
	}

	#[\Override]
	public function getName(): string {
		return $this->l->t('E-Invoice Inbox: background jobs');
	}

	#[\Override]
	public function run(): SetupResult {
		if ($this->ablagen->alle() === []) {
			return SetupResult::success();
		}
		$modus = $this->config->getValueString('core', 'backgroundjobs_mode', 'ajax');
		if ($modus !== 'cron' && $modus !== 'webcron') {
			return SetupResult::warning($this->l->t('The E-Invoice Inbox processes incoming invoices, validation and mail import in background jobs. Please switch background jobs to "Cron".'));
		}
		return SetupResult::success();
	}
}
