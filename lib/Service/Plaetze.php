<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\Db\Rolle;
use OCA\ERechnung\Db\RolleMapper;
use OCA\ERechnung\Lizenz\Lizenz;

/**
 * Plätze = Nutzer mit einer arbeitenden Rolle (bearbeiter, freigeber, buchhaltung), Gruppen aufgelöst, ohne Doppelte.
 * Leser zählen nicht. Grenze = Lizenz::plaetze(): null = keine Plätze, 0 = unbegrenzt (vom Aufrufer übergeben, sonst Kreis Lizenz → Funktionen → Plaetze).
 */
class Plaetze {
	public function __construct(
		private RolleMapper $rollen,
		private Rechte $rechte,
	) {
	}

	/**
	 * @param list<Rolle> $rollen
	 * @return array<string, true>
	 */
	public function nutzer(array $rollen): array {
		$aus = [];
		foreach ($rollen as $r) {
			if (!in_array($r->getRolle(), Rolle::ARBEITEND, true)) {
				continue;
			}
			foreach ($this->rechte->aufloesen($r) as $uid) {
				$aus[$uid] = true;
			}
		}
		return $aus;
	}

	public function genutzt(): int {
		return count($this->nutzer($this->rollen->alle()));
	}

	/**
	 * Passt die Rollenvergabe (alle Rollen nach der Änderung) noch in die Lizenz?
	 *
	 * @param list<Rolle> $nachher
	 * @param int|null $grenze Lizenz::plaetze()
	 */
	public function passt(array $nachher, ?int $grenze): bool {
		if ($grenze === null) {
			return false;
		}
		if ($grenze === 0) {
			return true;
		}
		return count($this->nutzer($nachher)) <= $grenze;
	}

	public function ueberschritten(?int $grenze): bool {
		return $grenze !== null && $grenze !== 0 && $this->genutzt() > $grenze;
	}
}
