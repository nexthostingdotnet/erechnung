<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Listener;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Lizenz\Uebersicht;
use OCA\ERechnung\Service\Rechte;
use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Util;

/**
 * Lädt die Dateiaktionen „Als E-Rechnung anzeigen/öffnen“ in der Dateien-App (gratis).
 *
 * Als Init-Skript, damit die DAV-Eigenschaft nc:metadata-erechnung-format angemeldet ist, bevor die Dateiliste
 * geladen wird. Dazu der Kurzstand von Plus (nur zum Ein- und Ausblenden) und ob der Nutzer eine Rolle im Eingang hat
 * (für den Link „Im Eingang öffnen“); beides erst, wenn die Seite gebaut wird.
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api
 */
class SkripteLaden implements IEventListener {
	public function __construct(
		private IInitialState $initialState,
		private Uebersicht $uebersicht,
		private Rechte $rechte,
		private IUserSession $session,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof LoadAdditionalScriptsEvent) {
			return;
		}
		Util::addInitScript(Application::APP_ID, Application::APP_ID . '-dateien');
		$this->uebersicht->bereitstellen($this->initialState);
		$this->initialState->provideLazyInitialState('nutzer', function (): array {
			$uid = (string)$this->session->getUser()?->getUID();
			return [
				'admin' => $uid !== '' && $this->rechte->istAdmin($uid),
				'rolle' => $uid !== '' && $this->rechte->hatIrgendeineRolle($uid),
			];
		});
	}
}
