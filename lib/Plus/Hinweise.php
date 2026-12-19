<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Plus;

use OCA\ERechnung\Lizenz\HinweisQuelle;
use OCA\ERechnung\Pruefung\Zugang;

/**
 * Was diese App für Test- und Bewertungskarte liefert (Beschluss Reichweite 19.12., 1.3). Gehört der App, wird NICHT
 * von lizenz-kopieren überschrieben. Gezählt wird nur COUNT(*) der Tabellen, kein Inhalt.
 * Nutzung: abgelegte Belege.
 *
 * @psalm-api
 */
class Hinweise implements HinweisQuelle {
	public function __construct(
		private Zugang $zugang,
	) {
	}

	#[\Override]
	public function nutzungsTabellen(): array {
		return ['erechnung_beleg'];
	}

	#[\Override]
	public function schwelleTest(): int {
		return 1;
	}

	#[\Override]
	public function schwelleBewertung(): int {
		return 5;
	}

	#[\Override]
	public function imTestWerte(): array {
		// Prüfungen je Tag nur, wenn der Lizenzserver den Prüfdienst im Test freigibt (J1); sonst kein Satz dazu
		return $this->zugang->testFreigabe() ? ['pruefungen' => Zugang::TEST_JE_TAG] : [];
	}
}
