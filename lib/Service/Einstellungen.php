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
	 * Öffentliche Schlüssel für die Berichts-Signatur des Prüfdienstes (kid => Base64 der 32 Bytes). Ein Bericht gilt
	 * nur, wenn seine Signatur zu einem dieser Schlüssel passt; weitere können über config.php
	 * ('erechnung.pruefdienst_schluessel') ergänzt werden.
	 *
	 * @var array<string, string>
	 */
	public const PRUEFDIENST_SCHLUESSEL = [
		'bericht-2026a' => 'ZcWW5CuwPPhLzqd6KEQNRTapALdQZX6hzBqRzCMztek=', // aktiver Schlüssel
		'bericht-2026b' => 'xJq6BTBUEjdmO7z1Odt5y5Gmh2fTo8YPNeOq/X6lGa0=', // Reserveschlüssel
	];

	/** Vorgaben der Tagesgrenze je Postfach (Sicherheit-6 Nr. 133) */
	public const MAIL_TAGESGRENZE_ANZAHL = 500;
	public const MAIL_TAGESGRENZE_MB = 1000;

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

	/** AVV Prüfdienst: lokaler Vermerk, wer in dieser Nextcloud den Vertrag geschlossen hat (uid geht nicht an den Server). */
	public function avvAbschlussVermerken(string $uid, int $jetzt): void {
		$this->appConfig->setValueString(Application::APP_ID, 'pruefdienst_zustimmung', (string)json_encode(['uid' => $uid, 'zeit' => $jetzt]));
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

	/**
	 * Tagesgrenze je Postfach (Sicherheit-6 Nr. 133): höchstens so viele Mails und so viele MB am Tag (UTC). 0 = ohne
	 * Grenze. Einstellbar mit occ config:app:set erechnung mail_tagesgrenze_anzahl|mail_tagesgrenze_mb --value=… --type=integer
	 *
	 * @return array{anzahl: int, mb: int}
	 */
	public function mailTagesgrenze(): array {
		return [
			'anzahl' => max(0, $this->appConfig->getValueInt(Application::APP_ID, 'mail_tagesgrenze_anzahl', self::MAIL_TAGESGRENZE_ANZAHL)),
			'mb' => max(0, $this->appConfig->getValueInt(Application::APP_ID, 'mail_tagesgrenze_mb', self::MAIL_TAGESGRENZE_MB)),
		];
	}

	/**
	 * Verbrauch eines Postfachs am Tag $tag (Y-m-d, UTC); an einem neuen Tag beginnt er bei null.
	 *
	 * @return array{tag: string, anzahl: int, bytes: int, gemeldet: bool}
	 */
	public function mailVerbrauch(int $postfachId, string $tag): array {
		/** @var mixed $j */
		$j = json_decode($this->appConfig->getValueString(Application::APP_ID, 'mail_verbrauch_' . $postfachId, ''), true);
		if (!is_array($j) || ($j['tag'] ?? null) !== $tag) {
			return ['tag' => $tag, 'anzahl' => 0, 'bytes' => 0, 'gemeldet' => false];
		}
		/** @var mixed $anzahl */
		$anzahl = $j['anzahl'] ?? 0;
		/** @var mixed $bytes */
		$bytes = $j['bytes'] ?? 0;
		return ['tag' => $tag, 'anzahl' => is_int($anzahl) ? $anzahl : 0, 'bytes' => is_int($bytes) ? $bytes : 0, 'gemeldet' => ($j['gemeldet'] ?? false) === true];
	}

	/** @param array{tag: string, anzahl: int, bytes: int, gemeldet: bool} $verbrauch */
	public function mailVerbrauchSetzen(int $postfachId, array $verbrauch): void {
		$this->appConfig->setValueString(Application::APP_ID, 'mail_verbrauch_' . $postfachId, (string)json_encode($verbrauch));
	}

	/** Zeitpunkt der letzten Sammel-Benachrichtigung „neue Belege“ je Ablage (höchstens eine je 15 Minuten). */
	public function letzteMeldung(int $ablageId): int {
		return $this->appConfig->getValueInt(Application::APP_ID, 'meldung_' . $ablageId, 0);
	}

	public function letzteMeldungSetzen(int $ablageId, int $zeit): void {
		$this->appConfig->setValueInt(Application::APP_ID, 'meldung_' . $ablageId, $zeit);
	}
}
