<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Plus;

use OCA\ERechnung\Lizenz\FunktionenQuelle;
use OCA\ERechnung\Service\Plaetze;
use OCP\IL10N;

/**
 * Plus-Funktionen dieser App für das Lizenzpaket (Namen aus PLAN-0 3.8, Quelle der Wahrheit:
 * lizenz-server/config/lizenz.php). Diese Datei gehört der App – sie wird NICHT von lizenz-kopieren überschrieben.
 * Durchsetzung im App-Code: $this->lizenz->hat('<name>') serverseitig an jeder Plus-Aktion.
 *
 * @psalm-api
 */
class Funktionen implements FunktionenQuelle {
	public function __construct(
		private IL10N $l,
		private Plaetze $plaetze,
	) {
	}

	#[\Override]
	public function plusFunktionen(): array {
		return [
			'pruefdienst' => $this->l->t('Validation against EN 16931, XRechnung and Peppol, code lists kept up to date'),
			'eingang' => $this->l->t('Inbox folders with automatic filing and duplicate detection'),
			'freigabe' => $this->l->t('Status, approval by a second person and history'),
			'mail' => $this->l->t('Mail import (IMAP)'),
			'export' => $this->l->t('Export (CSV, DATEV)'),
			'sperre' => $this->l->t('Lock against changes and deletion'),
		];
	}

	#[\Override]
	public function plaetzeAusStufe(string $stufe): ?int {
		return match ($stufe) {
			'e1' => 5,
			'e2' => 25,
			'e3' => 0,
			'test' => 0,
			default => null,
		};
	}

	#[\Override]
	public function plaetzeBezeichnung(): ?string {
		return $this->l->t('users with a role in the app');
	}

	#[\Override]
	public function plaetzeGenutzt(): ?int {
		// Zählt die App selbst (siehe App-Plan); null = Anzeige ohne „x von y“. Wird nie an den Server gesendet.
		return $this->plaetze->genutzt();
	}
}
