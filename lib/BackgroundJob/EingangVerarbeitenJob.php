<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Eine Datei aus dem Eingang verarbeiten (Plus „eingang“, geprüft in Verarbeitung::verarbeite()).
 *
 * @psalm-api
 */
class EingangVerarbeitenJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private AblageMapper $ablagen,
		private Ordner $ordner,
		private Verarbeitung $verarbeitung,
		private LoggerInterface $log,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$ablageId = is_array($argument) && is_int($argument['ablage'] ?? null) ? (int)$argument['ablage'] : 0;
		$dateiId = is_array($argument) && is_int($argument['datei'] ?? null) ? (int)$argument['datei'] : 0;
		if ($ablageId === 0 || $dateiId === 0) {
			return;
		}
		$a = $this->ablagen->finde($ablageId);
		if ($a === null) {
			return;
		}
		$datei = $this->ordner->datei($a, $dateiId);
		if ($datei === null) {
			return;
		}
		try {
			$this->verarbeitung->verarbeite($a, $datei);
		} catch (\Throwable $e) {
			$this->log->warning('E-Rechnung: Eingang Datei {id} fehlgeschlagen', ['id' => $dateiId, 'exception' => $e]);
		}
	}
}
