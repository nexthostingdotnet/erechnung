<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Lizenz\Lizenz;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\Files\File;
use Psr\Log\LoggerInterface;

/**
 * Alle 15 Minuten: Dateien, die direkt im Eingang liegen geblieben sind (Ereignis verpasst, Lizenz war kurz weg,
 * Datei per Sync/externem Speicher), nachträglich verarbeiten. Höchstens 50 je Lauf und Ablage.
 *
 * @psalm-api
 */
class EingangNachlaufJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private AblageMapper $ablagen,
		private Ordner $ordner,
		private Verarbeitung $verarbeitung,
		private Lizenz $lizenz,
		private LoggerInterface $log,
	) {
		parent::__construct($time);
		$this->setInterval(900);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		if (!$this->lizenz->hat('eingang')) {
			return;
		}
		foreach ($this->ablagen->alle() as $a) {
			try {
				$n = 0;
				$eingang = $this->ordner->eingang($a);
				foreach ($eingang->getDirectoryListing() as $node) {
					// Freigaben anderer Konten: nie verarbeiten, auch nicht bei jedem Lauf neu melden (Sicherheit-3 Nr. 74)
					if (!$node instanceof File || !Ordner::selberSpeicher($node, $eingang)) {
						continue;
					}
					$this->verarbeitung->verarbeite($a, $node);
					if (++$n >= 50) {
						break;
					}
				}
			} catch (\Throwable $e) {
				$this->log->warning('E-Rechnung: Nachlauf Ablage {id} fehlgeschlagen', ['id' => $a->getId(), 'exception' => $e]);
			}
		}
	}
}
