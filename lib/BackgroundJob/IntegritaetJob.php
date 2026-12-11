<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Sperre\SperreService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Integritätsprüfung gesperrter Dateien: läuft stündlich in Blöcken von 200, eine volle Runde je Woche, und sofort
 * nach dem Wiedereinschalten der App (Sicherheit-6 Nr. 146, siehe run()).
 *
 * Sicherheit-5 Nr. 114b: Versuche je Stück werden vor dem Stück gezählt. Stirbt PHP darin (Speicher, Zeitlimit) oder
 * wirft es, bleibt die Zahl stehen; beim MELDEN_AB-ten Versuch am selben Stück bekommen die Admins eine Nachricht.
 * Das Aufheben des Verlaufs-Kettenendes läuft in einem eigenen Job (VerlaufAnkerJob) und hängt nicht mehr hier dran.
 *
 * @psalm-api
 */
class IntegritaetJob extends TimedJob {
	public const MELDEN_AB = 3;

	public function __construct(
		ITimeFactory $time,
		private SperreService $sperre,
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
		// Sicherheit-6 Nr. 146: Sperren greifen nur, solange die App aktiv ist. Beim Deaktivieren entfernt der
		// Uninstall-Schritt diesen Job, beim Einschalten legt Nextcloud ihn neu an (neue Job-ID, sofort fällig). Eine
		// neue ID heißt also: Die App war aus (oder ist neu) – dann sofort eine volle Runde, nicht erst nach einer Woche.
		$jobId = $this->getId();
		if ($this->config->getValueString($app, 'integritaet_job', '') !== $jobId) {
			$this->config->setValueString($app, 'integritaet_job', $jobId);
			$this->config->deleteKey($app, 'integritaet_stand');
			$this->config->deleteKey($app, 'integritaet_runde');
		}
		$stand = $this->config->getValueInt($app, 'integritaet_stand', 0);
		$runde = $this->config->getValueInt($app, 'integritaet_runde', 0);
		if ($stand === 0 && $jetzt - $runde < 7 * 86400) {
			return;
		}
		$versuche = $this->config->getValueInt($app, 'integritaet_versuch_stand', -1) === $stand
			? $this->config->getValueInt($app, 'integritaet_versuche', 0) + 1
			: 1;
		$this->config->setValueInt($app, 'integritaet_versuch_stand', $stand);
		$this->config->setValueInt($app, 'integritaet_versuche', $versuche);
		if ($versuche === self::MELDEN_AB) {
			$this->log->error('E-Rechnung: Integritätsprüfung der gesperrten Dateien scheiterte {n}-mal ab Sperre {stand}', ['n' => $versuche - 1, 'stand' => $stand]);
			$this->melder->anAdmins('integritaet_haengt', ['stand' => $stand, 'versuche' => $versuche - 1]);
		}
		$r = $this->sperre->integritaet($stand, 200);
		if ($stand === 0) {
			// erst nach dem ersten Stück: Stirbt es, beginnt die Runde in der nächsten Stunde neu
			$this->config->setValueInt($app, 'integritaet_runde', $jetzt);
		}
		$this->config->setValueInt($app, 'integritaet_stand', $r['letzte_id'] === $stand ? 0 : $r['letzte_id']);
		$this->config->setValueInt($app, 'integritaet_versuche', 0);
		if ($versuche >= self::MELDEN_AB) {
			$this->melder->entferne('erechnung', '0', 'integritaet_haengt');
		}
	}
}
