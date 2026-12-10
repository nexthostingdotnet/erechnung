<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Leser;

/**
 * Die Datei ist keine (lesbare) E-Rechnung. $grund ist ein fester Code für Oberfläche und Protokoll.
 */
final class KeineRechnung extends \RuntimeException {
	public function __construct(
		public readonly string $grund,
	) {
		parent::__construct($grund);
	}
}
