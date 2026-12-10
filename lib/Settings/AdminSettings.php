<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Settings;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Lizenz\Uebersicht;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\Settings\IDelegatedSettings;
use OCP\Util;

/**
 * Einstellungsseite der App im eigenen Abschnitt. Sehen dürfen sie Admins und Konten, denen ein Admin genau diese Seite
 * delegiert hat („Verwaltungsrechte delegieren“). Delegierte dürfen die Plus-Seite und die Verwaltung nutzen
 * (#[AuthorizedAdminSetting]), aber Ablagen nur im eigenen Konto anlegen und sich selbst keine Rolle geben.
 * Ablage löschen, Sperre aufheben und Prüfdienst einschalten bleiben vollen Admins vorbehalten.
 *
 * @psalm-api
 */
class AdminSettings implements IDelegatedSettings {
	public function __construct(
		private IInitialState $initialState,
		private Uebersicht $uebersicht,
		private IL10N $l,
	) {
	}

	#[\Override]
	public function getForm(): TemplateResponse {
		// Plus-Seite: vollständiger Stand für Admins (ohne Klartext-Schlüssel), dazu der Kurzstand „lizenz“
		$this->initialState->provideInitialState('plus', $this->uebersicht->fuerAdmin());
		$this->uebersicht->bereitstellen($this->initialState);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-einstellungen');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-einstellungen');
		return new TemplateResponse(Application::APP_ID, 'einstellungen', [], TemplateResponse::RENDER_AS_BLANK);
	}

	#[\Override]
	public function getSection(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getPriority(): int {
		return 10;
	}

	#[\Override]
	public function getName(): ?string {
		return $this->l->t('E-invoice');
	}

	/** Keine App-Einstellungen über die Provisioning-API: die App hat eigene Routen. */
	#[\Override]
	public function getAuthorizedAppConfig(): array {
		return [];
	}
}
