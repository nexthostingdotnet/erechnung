<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Lizenz\Hinweise;
use OCA\ERechnung\Lizenz\Uebersicht;
use OCA\ERechnung\Service\Rechte;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

/**
 * Hauptseite der App (Eingangsliste). Inhalte kommen über die API mit Rechteprüfung.
 *
 * @psalm-api
 */
class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private IInitialState $initialState,
		private Uebersicht $uebersicht,
		private Hinweise $hinweise,
		private Rechte $rechte,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[Gratis]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		$uid = (string)$this->session->getUser()?->getUID();
		$this->uebersicht->bereitstellen($this->initialState);
		// Test- oder Bewertungskarte (nur Admins, höchstens eine je Aufruf; Beschluss Reichweite 19.12.)
		$this->hinweise->bereitstellen($this->initialState);
		$this->initialState->provideInitialState('nutzer', [
			'admin' => $this->rechte->istAdmin($uid),
			'rolle' => $this->rechte->hatIrgendeineRolle($uid),
		]);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-main');
		return new TemplateResponse(Application::APP_ID, 'main');
	}
}
