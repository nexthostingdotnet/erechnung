<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Listener;

use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Db\RolleMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * Nutzer oder Gruppe gelöscht → Rollen entfernen. Der Verlauf behält die uid (Aufbewahrungspflicht).
 *
 * War der Nutzer Besitzer einer Ablage (Sicherheit-2 Nr. 41): Deren Postfächer ruhen ab sofort (aktiv = 0,
 * Fehler „besitzer_fehlt“), das gespeicherte IMAP-Passwort wird gelöscht. Sonst liefe der Abruf alle 5 Minuten ins
 * Leere, und ein Zugang bliebe gespeichert, den niemand mehr braucht. Die Ablage selbst bleibt (Verlauf, Sperren).
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api
 */
class NutzerGeloescht implements IEventListener {
	public function __construct(
		private RolleMapper $rollen,
		private AblageMapper $ablagen,
		private PostfachMapper $postfaecher,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$uid = $event->getUser()->getUID();
			$this->rollen->loescheWer('user', $uid);
			$this->postfaecherStilllegen($uid);
		} elseif ($event instanceof GroupDeletedEvent) {
			$this->rollen->loescheWer('group', $event->getGroup()->getGID());
		}
	}

	private function postfaecherStilllegen(string $uid): void {
		foreach ($this->ablagen->alle() as $a) {
			if ($a->getBesitzerUid() !== $uid) {
				continue;
			}
			foreach ($this->postfaecher->fuerAblage($a->getId()) as $pf) {
				$pf->setAktiv(0);
				$pf->setPasswortEnc(null);
				$pf->setLetzterFehler('besitzer_fehlt');
				$this->postfaecher->update($pf);
			}
		}
	}
}
