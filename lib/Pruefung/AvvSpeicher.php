<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Lokaler Stand des Vertrags zur Auftragsverarbeitung (AVV Prüfdienst), appconfig „erechnung“:
 *   avv_nachweis              JSON der signierten Abschluss-Antwort (Felder + umschlag unverändert, später prüfbar), ende
 *   avv_stand                 letzter avvstand des Lizenzservers (E-Mail bestätigt, Pflicht, Fassungen) + geholt
 *   avv_text_<fassung>_<spr>  Vorlage (Markdown mit Platzhaltern), nur nach Prüfung des SHA-256 aus der Signatur
 * Die Werte bleiben bei Updates erhalten (Beschluss 1.1). Gelöscht nur von occ erechnung:entfernen.
 *
 * @psalm-api
 */
class AvvSpeicher {
	public const NACHWEIS = 'avv_nachweis';
	public const STAND = 'avv_stand';
	public const TEXT = 'avv_text_';

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/** @return array<string, mixed>|null */
	public function nachweis(): ?array {
		return $this->json(self::NACHWEIS);
	}

	/** @param array<string, mixed> $n */
	public function nachweisSetzen(array $n): void {
		$this->appConfig->setValueString(Application::APP_ID, self::NACHWEIS, (string)json_encode($n, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), lazy: true);
	}

	/** Vertrag lokal als beendet vermerken (Kopie bleibt). */
	public function endeSetzen(string $ende, ?string $grund): void {
		$n = $this->nachweis();
		if ($n !== null && ($n['ende'] ?? null) === null) {
			$n['ende'] = $ende;
			$n['ende_grund'] = $grund;
			$this->nachweisSetzen($n);
		}
	}

	/** @return array<string, mixed>|null */
	public function stand(): ?array {
		return $this->json(self::STAND);
	}

	/** @param array<string, mixed> $s */
	public function standSetzen(array $s): void {
		$this->appConfig->setValueString(Application::APP_ID, self::STAND, (string)json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), lazy: true);
	}

	public function text(string $fassung, string $sprache): ?string {
		$t = $this->appConfig->getValueString(Application::APP_ID, self::textSchluessel($fassung, $sprache), '', lazy: true);
		return $t === '' ? null : $t;
	}

	public function textSetzen(string $fassung, string $sprache, string $text): void {
		$this->appConfig->setValueString(Application::APP_ID, self::textSchluessel($fassung, $sprache), $text, lazy: true);
	}

	public static function textSchluessel(string $fassung, string $sprache): string {
		return self::TEXT . preg_replace('/[^0-9]/', '_', $fassung) . '_' . ($sprache === 'en' ? 'en' : 'de');
	}

	/** Laufender Vertrag (lokal nicht beendet)? */
	public function laeuft(): bool {
		$n = $this->nachweis();
		return $n !== null && is_string($n['nachweis_id'] ?? null) && ($n['ende'] ?? null) === null;
	}

	/**
	 * Warum der Prüfdienst ohne gültigen AVV nicht senden darf: null = in Ordnung, avv_fehlt (kein laufender Vertrag),
	 * avv_email_offen (Adresse laut letztem avvstand nicht bestätigt).
	 */
	public function grund(): ?string {
		if (!$this->laeuft()) {
			return 'avv_fehlt';
		}
		$s = $this->stand();
		$n = $this->nachweis();
		if ($s === null || ($s['nachweis_id'] ?? null) !== ($n['nachweis_id'] ?? null) || ($s['email_bestaetigt'] ?? false) !== true) {
			return 'avv_email_offen';
		}
		return null;
	}

	/** Lizenzserver meldet die Pflicht auch für Plus (NH_LIZENZ_AVV_PFLICHT_PLUS). */
	public function pflichtLautServer(): bool {
		return ($this->stand()['pflicht'] ?? false) === true;
	}

	/** @return array<string, mixed>|null */
	private function json(string $schluessel): ?array {
		/** @var mixed $j */
		$j = json_decode($this->appConfig->getValueString(Application::APP_ID, $schluessel, '', lazy: true), true);
		/** @var array<string, mixed>|null $r */
		$r = is_array($j) ? $j : null;
		return $r;
	}
}
