<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\VerlaufAnker;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Wöchentlich: Verlaufskette je Ablage prüfen und ihr Ende außerhalb der Datenbank aufheben (Sicherheit-3 Nr. 18).
 *
 * Eigener Job (Sicherheit-5 Nr. 114b): Früher hing das an der Prüfung der gesperrten Dateien und wurde nie erreicht,
 * wenn die in einem Stück starb. Die Runde gilt erst nach Erfolg als erledigt. Versuche werden vorher gezählt; beim
 * MELDEN_AB-ten Versuch ohne Erfolg (auch wenn PHP stirbt) bekommen die Admins eine Nachricht.
 *
 * @psalm-api
 */
class VerlaufAnkerJob extends TimedJob {
	public const MELDEN_AB = 3;

	public function __construct(
		ITimeFactory $time,
		private VerlaufAnker $anker,
		private IAppConfig $config,
		private Melder $melder,
		private LoggerInterface $log,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$jetzt = $this->time->getTime();
		$app = Application::APP_ID;
		if ($jetzt - $this->config->getValueInt($app, 'verlauf_anker_runde', 0) < 7 * 86400) {
			return;
		}
		$versuche = $this->config->getValueInt($app, 'verlauf_anker_versuche', 0) + 1;
		$this->config->setValueInt($app, 'verlauf_anker_versuche', $versuche);
		if ($versuche === self::MELDEN_AB) {
			$this->log->error('E-Rechnung: Aufheben der Verlaufskette scheiterte {n}-mal in Folge', ['n' => $versuche - 1]);
			$this->melder->anAdmins('verlauf_anker_fehler', ['versuche' => $versuche - 1]);
		}
		$this->anker->alle();
		$this->config->setValueInt($app, 'verlauf_anker_runde', $jetzt);
		$this->config->setValueInt($app, 'verlauf_anker_versuche', 0);
	}
}
