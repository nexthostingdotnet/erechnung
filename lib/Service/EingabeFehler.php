<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

/** Ungültige Eingabe; $feld ist ein fester Code für die Oberfläche. */
final class EingabeFehler extends \RuntimeException {
	public function __construct(
		public readonly string $feld,
	) {
		parent::__construct($feld);
	}
}
