<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Activity;

use OCP\Activity\ActivitySettings;
use OCP\IL10N;

/** @psalm-api */
class Einstellung extends ActivitySettings {
	public function __construct(
		private IL10N $l,
	) {
	}

	#[\Override]
	public function getIdentifier() {
		return 'erechnung';
	}

	#[\Override]
	public function getName() {
		return $this->l->t('Changes to invoices in the E-Invoice Inbox');
	}

	#[\Override]
	public function getGroupIdentifier() {
		return 'other';
	}

	#[\Override]
	public function getGroupName() {
		return $this->l->t('Other activities');
	}

	#[\Override]
	public function getPriority() {
		return 60;
	}

	#[\Override]
	public function canChangeMail() {
		return true;
	}

	#[\Override]
	public function isDefaultEnabledMail() {
		return false;
	}
}
