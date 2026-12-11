<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Plus;

use OCA\ERechnung\Lizenz\InhaltQuelle;
use OCA\ERechnung\Pruefung\Codelisten;

/**
 * Gepflegte Inhalte dieser App (SCHNITTSTELLE 3.15): die Codelisten der EN 16931 in ihrem jeweils aktuellen Stand,
 * mit Plus „pruefdienst“. Ohne Plus prüft der Schnellcheck wie bisher ohne Codelisten.
 *
 * @psalm-api
 */
class GepflegteInhalte implements InhaltQuelle {
	#[\Override]
	public function inhaltPakete(): array {
		return [Codelisten::PAKET => 'pruefdienst'];
	}

	#[\Override]
	public function inhaltPruefen(string $paket, array $inhalt): bool {
		return $paket === Codelisten::PAKET && Codelisten::inhaltGueltig($inhalt);
	}
}
