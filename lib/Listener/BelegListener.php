<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Listener;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Event\BelegGeaendert;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\Rechte;
use OCP\Activity\IManager as IActivityManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Benachrichtigungen und Aktivitäten zu Belegen.
 * Bearbeiter: „neue Belege“ höchstens alle 15 Minuten je Ablage. Freigeber: „wartet auf Freigabe“. Bearbeiter: „abgelehnt“.
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api
 */
class BelegListener implements IEventListener {
	public function __construct(
		private Melder $melder,
		private Rechte $rechte,
		private BelegMapper $belege,
		private Einstellungen $einstellungen,
		private IActivityManager $aktivitaet,
		private ITimeFactory $zeit,
		private LoggerInterface $log,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof BelegGeaendert) {
			return;
		}
		$a = $event->ablage;
		$b = $event->beleg;
		$id = (string)$b->getId();
		switch ($event->aktion) {
			case 'eingang':
			case 'dublette':
				$jetzt = $this->zeit->getTime();
				if ($jetzt - $this->einstellungen->letzteMeldung($a->getId()) >= 900) {
					$this->einstellungen->letzteMeldungSetzen($a->getId(), $jetzt);
					$neu = $this->belege->zaehleStatus([$a->getId()]);
					$this->melder->entferne('ablage', (string)$a->getId(), 'neue_belege');
					$this->melder->an($this->rechte->nutzerMitRolle($a->getId(), ['bearbeiter']), 'neue_belege', ['anzahl' => ($neu['neu'] ?? 0) + ($neu['dublette'] ?? 0)], 'ablage', (string)$a->getId());
				}
				break;
			case 'pruefen':
				$freigeber = $this->rechte->nutzerMitRolle($a->getId(), ['freigeber']);
				if ($a->getVierAugen() === 1) {
					$freigeber = array_values(array_diff($freigeber, [(string)$event->uid]));
				}
				$this->melder->an($freigeber, 'wartet_freigabe', [], 'beleg', $id);
				break;
			case 'freigeben':
			case 'zurueck':
				$this->melder->entferne('beleg', $id, 'wartet_freigabe');
				break;
			case 'ablehnen':
				$this->melder->entferne('beleg', $id, 'wartet_freigabe');
				$this->melder->an(array_values(array_diff($this->rechte->nutzerMitRolle($a->getId(), ['bearbeiter']), [(string)$event->uid])), 'abgelehnt', [], 'beleg', $id);
				break;
		}
		$this->aktivitaet($event);
	}

	private function aktivitaet(BelegGeaendert $event): void {
		$a = $event->ablage;
		$b = $event->beleg;
		$betreff = in_array($event->aktion, ['eingang', 'dublette'], true) ? $event->aktion : 'status_' . $event->aktion;
		$text = trim(($b->getLieferantName() ?? '') . ' ' . ($b->getRechnungsnr() ?? ''));
		$leser = $this->rechte->nutzerMitRolle($a->getId(), ['bearbeiter', 'freigeber', 'buchhaltung', 'leser']);
		foreach ($leser as $uid) {
			try {
				$e = $this->aktivitaet->generateEvent();
				$e->setApp(Application::APP_ID)
					->setType('erechnung')
					->setAffectedUser($uid)
					->setAuthor($event->uid ?? '')
					->setTimestamp($this->zeit->getTime())
					->setSubject($betreff, ['beleg' => $text !== '' ? mb_substr($text, 0, 200) : '#' . $b->getId()])
					->setObject('erechnung_beleg', $b->getId(), '#' . $b->getId());
				$this->aktivitaet->publish($e);
			} catch (\Throwable $ex) {
				$this->log->debug('E-Rechnung: Aktivität nicht möglich', ['exception' => $ex]);
				return;
			}
		}
	}
}
