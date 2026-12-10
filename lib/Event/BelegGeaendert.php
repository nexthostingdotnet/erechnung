<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Event;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\Beleg;
use OCP\EventDispatcher\Event;

/**
 * Ein Beleg ist neu oder hat den Status gewechselt. Benachrichtigungen und Aktivitäten hängen hier dran.
 * $aktion: eingang, dublette oder die Status-Aktion (pruefen, freigeben, bezahlt, ablehnen, behalten, verwerfen, zurueck).
 *
 * @psalm-api
 */
class BelegGeaendert extends Event {
	public function __construct(
		public readonly Ablage $ablage,
		public readonly Beleg $beleg,
		public readonly ?string $uid,
		public readonly string $aktion,
		public readonly ?string $alt,
		public readonly ?string $neu,
	) {
		parent::__construct();
	}
}
