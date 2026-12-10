<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

/** Statuswechsel nicht erlaubt; $grund ist ein fester Code (rolle, status, vier_augen, grund_fehlt, datum_ungueltig …). */
final class StatusFehler extends \RuntimeException {
	public function __construct(
		public readonly string $grund,
	) {
		parent::__construct($grund);
	}
}
