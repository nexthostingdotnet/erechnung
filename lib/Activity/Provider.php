<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Activity;

use OCA\ERechnung\AppInfo\Application;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IProvider;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;

/**
 * Aktivitäten „E-Rechnung“: Eingang und Statuswechsel. Parameter enthalten nur Beleg-ID, Status und Akteur;
 * Lieferant/Nummer stehen als kurzer Text dabei (sichtbar nur für Nutzer mit Leserecht in der Ablage).
 *
 * @psalm-api
 */
class Provider implements IProvider {
	public function __construct(
		private IFactory $l10n,
		private IURLGenerator $url,
	) {
	}

	#[\Override]
	public function parse($language, IEvent $event, ?IEvent $previousEvent = null): IEvent {
		if ($event->getApp() !== Application::APP_ID) {
			throw new UnknownActivityException();
		}
		$l = $this->l10n->get(Application::APP_ID, $language);
		$p = $event->getSubjectParameters();
		$beleg = (string)($p['beleg'] ?? '');
		$text = match ($event->getSubject()) {
			'eingang' => $l->t('New invoice in the inbox: %s', [$beleg]),
			'dublette' => $l->t('Possible duplicate received: %s', [$beleg]),
			'status_pruefen' => $l->t('Invoice checked: %s', [$beleg]),
			'status_freigeben' => $l->t('Invoice approved: %s', [$beleg]),
			'status_bezahlt' => $l->t('Invoice marked as paid: %s', [$beleg]),
			'status_ablehnen' => $l->t('Invoice rejected: %s', [$beleg]),
			'status_behalten' => $l->t('Duplicate kept as a separate invoice: %s', [$beleg]),
			'status_verwerfen' => $l->t('Duplicate discarded: %s', [$beleg]),
			'status_zurueck' => $l->t('Invoice status reset: %s', [$beleg]),
			default => throw new UnknownActivityException(),
		};
		$event->setParsedSubject($text)
			->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')))
			->setLink($this->url->linkToRouteAbsolute('erechnung.page.index') . '#/beleg/' . $event->getObjectId());
		return $event;
	}
}
