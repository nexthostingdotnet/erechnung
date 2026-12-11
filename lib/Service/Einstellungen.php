<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IConfig;

/**
 * App-Einstellungen (IAppConfig) und die wenigen Werte, die nur über config.php gesetzt werden dürfen.
 */
class Einstellungen {
	/** Adresse des Prüfdienstes; nur über config.php ('erechnung.pruefdienst_url') überschreibbar. */
	public const PRUEFDIENST_URL = 'https://pruefung.nexthosting.net';

	/**
	 * Öffentliche Schlüssel für die Berichts-Signatur (kid => Base64 der 32 Bytes). Werden beim Aufsetzen des Dienstes
	 * eingetragen (dienste/pruefdienst/betrieb/schluessel.md); bis dahin leer = ohne config.php keine Prüfung möglich.
	 *
	 * @var array<string, string>
	 */
	public const PRUEFDIENST_SCHLUESSEL = [
		'bericht-2026a' => 'ZcWW5CuwPPhLzqd6KEQNRTapALdQZX6hzBqRzCMztek=', // aktiv, apps01
		'bericht-2026b' => 'xJq6BTBUEjdmO7z1Odt5y5Gmh2fTo8YPNeOq/X6lGa0=', // Reserve, offline
	];

	public function __construct(
		private IAppConfig $appConfig,
		private IConfig $config,
	) {
	}

	public function pruefdienstAn(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, 'pruefdienst_an', false);
	}

	/** @return array{uid: string, zeit: int}|null */
	public function pruefdienstZustimmung(): ?array {
		/** @var mixed $z */
		$z = json_decode($this->appConfig->getValueString(Application::APP_ID, 'pruefdienst_zustimmung', ''), true);
		if (!is_array($z) || !is_string($z['uid'] ?? null) || !is_int($z['zeit'] ?? null)) {
			return null;
		}
		return ['uid' => (string)$z['uid'], 'zeit' => (int)$z['zeit']];
	}

	public function pruefdienstSetzen(bool $an, string $uid, int $jetzt): void {
		if ($an) {
			$this->appConfig->setValueString(Application::APP_ID, 'pruefdienst_zustimmung', (string)json_encode(['uid' => $uid, 'zeit' => $jetzt]));
		}
		$this->appConfig->setValueBool(Application::APP_ID, 'pruefdienst_an', $an);
	}

	public function pruefdienstUrl(): string {
		$url = $this->config->getSystemValueString('erechnung.pruefdienst_url', '');
		return rtrim($url !== '' ? $url : self::PRUEFDIENST_URL, '/');
	}

	/** @return array<string, string> */
	public function pruefdienstSchluessel(): array {
		/** @var mixed $eigen */
		$eigen = $this->config->getSystemValue('erechnung.pruefdienst_schluessel', []);
		$aus = self::PRUEFDIENST_SCHLUESSEL;
		if (is_array($eigen)) {
			/** @var mixed $pk */
			foreach ($eigen as $kid => $pk) {
				if (is_string($kid) && is_string($pk) && preg_match('/^[a-z0-9-]{1,32}$/D', $kid) === 1) {
					$aus[$kid] = $pk;
				}
			}
		}
		return $aus;
	}

	public function scanStand(): int {
		return $this->appConfig->getValueInt(Application::APP_ID, 'scan_stand', 0);
	}

	public function scanStandSetzen(int $id): void {
		$this->appConfig->setValueInt(Application::APP_ID, 'scan_stand', $id);
	}

	/** Zeitpunkt der letzten Sammel-Benachrichtigung „neue Belege“ je Ablage (höchstens eine je 15 Minuten). */
	public function letzteMeldung(int $ablageId): int {
		return $this->appConfig->getValueInt(Application::APP_ID, 'meldung_' . $ablageId, 0);
	}

	public function letzteMeldungSetzen(int $ablageId, int $zeit): void {
		$this->appConfig->setValueInt(Application::APP_ID, 'meldung_' . $ablageId, $zeit);
	}
}
