<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Notification;

use OCA\ERechnung\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/**
 * Benachrichtigungen der App (ohne Rechnungsinhalte: nur IDs, Zahlen und Status; Namen holt der Notifier beim Anzeigen).
 */
class Melder {
	public function __construct(
		private IManager $manager,
		private IGroupManager $gruppen,
		private ITimeFactory $zeit,
		private LoggerInterface $log,
	) {
	}

	/** @param array<string, scalar|null> $daten */
	public function anAdmins(string $betreff, array $daten, string $objektTyp = 'erechnung', string $objektId = '0'): void {
		$admins = $this->gruppen->get('admin');
		if ($admins === null) {
			return;
		}
		$this->an(array_values(array_map(static fn ($u): string => $u->getUID(), $admins->getUsers())), $betreff, $daten, $objektTyp, $objektId);
	}

	/**
	 * @param list<string> $nutzer
	 * @param array<string, scalar|null> $daten
	 */
	public function an(array $nutzer, string $betreff, array $daten, string $objektTyp, string $objektId): void {
		foreach (array_unique($nutzer) as $uid) {
			try {
				$n = $this->manager->createNotification();
				$n->setApp(Application::APP_ID)
					->setUser($uid)
					->setDateTime($this->zeit->getDateTime())
					->setObject($objektTyp, $objektId)
					->setSubject($betreff, $daten);
				$this->manager->notify($n);
			} catch (\Throwable $e) {
				$this->log->warning('E-Rechnung: Benachrichtigung {b} nicht möglich', ['b' => $betreff, 'exception' => $e]);
			}
		}
	}

	/** Benachrichtigungen zu einem Objekt entfernen (z. B. „wartet auf Freigabe“ nach der Freigabe). */
	public function entferne(string $objektTyp, string $objektId, ?string $betreff = null): void {
		$n = $this->manager->createNotification();
		$n->setApp(Application::APP_ID)->setObject($objektTyp, $objektId);
		if ($betreff !== null) {
			$n->setSubject($betreff);
		}
		$this->manager->markProcessed($n);
	}
}
