<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Plus;

use OCA\ERechnung\Lizenz\InhaltQuelle;
use OCA\ERechnung\Pruefung\Codelisten;
use OCA\ERechnung\Pruefung\Regelstand;

/**
 * Gepflegte Inhalte dieser App (SCHNITTSTELLE 3.15), beide mit Plus „pruefdienst“:
 *  - codelisten: die Codelisten der EN 16931 in ihrem jeweils aktuellen Stand;
 *  - regelstand: gültige Format-Versionen, Neuerungen, Fristen und die deklarativen Regeln der lokalen Prüfung.
 * Ohne Plus prüft der Schnellcheck mit dem eingebauten Stand.
 *
 * @psalm-api
 */
class GepflegteInhalte implements InhaltQuelle {
	#[\Override]
	public function inhaltPakete(): array {
		return [Codelisten::PAKET => 'pruefdienst', Regelstand::PAKET => 'pruefdienst'];
	}

	#[\Override]
	public function inhaltPruefen(string $paket, array $inhalt): bool {
		return match ($paket) {
			Codelisten::PAKET => Codelisten::inhaltGueltig($inhalt),
			Regelstand::PAKET => Regelstand::inhaltGueltig($inhalt),
			default => false,
		};
	}
}
