<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

/**
 * Fehler beim AVV-Aufruf des Lizenzservers. code: schluessel_fehlt, netz, server_429, server, signatur, unbekannt,
 * nachweis_unbekannt, avv_fassung_alt, eingabe (feld), text_passt_nicht, kein_vertrag.
 *
 * @psalm-api
 */
class AvvFehler extends \RuntimeException {
	public function __construct(
		public readonly string $grund,
		public readonly ?string $feld = null,
		public readonly int $http = 503,
	) {
		parent::__construct($grund);
	}
}
