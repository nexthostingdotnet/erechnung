<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Lizenz\Speicher;
use OCA\ERechnung\Service\Einstellungen;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;

/**
 * Anfrage an den Prüfdienst (docs/SCHNITTSTELLE-pruefdienst.md Teil 1). Schickt nur das XML, prüft Signatur,
 * xml_sha256 und anfrage. Ein Bericht, der eine dieser Prüfungen nicht besteht, wird verworfen.
 *
 * Datenschutz: Aufruf nur, wenn der Admin den Dienst eingeschaltet hat und die Lizenz „pruefdienst“ enthält
 * (prüft der Aufrufer: BerichtService). Keine Rechnungsdaten in Protokollen.
 */
class DienstClient {
	public const MAX_XML = 10 * 1024 * 1024;
	/** Höchstgröße einer Antwort des Prüfdienstes */
	public const MAX_ANTWORT = 5 * 1024 * 1024;

	public function __construct(
		private IClientService $http,
		private Einstellungen $einstellungen,
		private Speicher $speicher,
		private IAppManager $apps,
		/** Fehlt nur in alten Tests; dann gilt jeder Testschlüssel als gesperrt. */
		private ?Zugang $zugang = null,
	) {
	}

	/**
	 * @return array{status: 'ok', bericht: array<string, mixed>, roh: string, signatur: string}|array{status: 'fehler', fehler: string, http: int, wiederholen: bool}
	 */
	public function pruefe(string $xml): array {
		if (strlen($xml) > self::MAX_XML) {
			return ['status' => 'fehler', 'fehler' => 'zu_gross', 'http' => 413, 'wiederholen' => false];
		}
		$schluessel = $this->speicher->schluessel();
		$instanz = $this->speicher->instanz();
		if ($schluessel === null || $instanz === null) {
			return ['status' => 'fehler', 'fehler' => 'schluessel_fehlt', 'http' => 0, 'wiederholen' => false];
		}
		if (Zugang::testSchluessel($schluessel) && $this->zugang?->testFreigabe() !== true) {
			// Recht: im Test ohne Freigabe des Lizenzservers (J1) kein externer Prüfdienst; letzte Sperre vor dem Senden
			return ['status' => 'fehler', 'fehler' => Zugang::FEHLER_TEST, 'http' => 0, 'wiederholen' => false];
		}
		$avv = $this->zugang?->avvGrund();
		if ($avv !== null) {
			// AVV Prüfdienst: ohne laufenden Vertrag mit bestätigter Adresse geht keine Rechnung hinaus
			return ['status' => 'fehler', 'fehler' => $avv, 'http' => 0, 'wiederholen' => false];
		}
		$ziel = self::ziel($this->einstellungen->pruefdienstUrl());
		if ($ziel === null) {
			return ['status' => 'fehler', 'fehler' => 'url_ungueltig', 'http' => 0, 'wiederholen' => false];
		}
		$anfrage = bin2hex(random_bytes(16));
		try {
			$antwort = $this->http->newClient()->post($ziel['url'] . '/v1/pruefen', [
				'body' => $xml,
				'headers' => [
					'Content-Type' => 'application/xml',
					'X-NH-Schluessel' => $schluessel,
					'X-NH-Instanz' => $instanz,
					'X-NH-App-Version' => $this->apps->getAppVersion(Application::APP_ID),
					'X-NH-Anfrage' => $anfrage,
				],
				'timeout' => 30,
				'http_errors' => false,
				// Sicherheit-6 Nr. 148: keiner Umleitung folgen (Rechnungs-XML und Schlüssel gehen nur an das Ziel)
				'allow_redirects' => false,
				'stream' => true,
				'nextcloud' => ['allow_local_address' => $ziel['lokal']],
			]);
			$code = $antwort->getStatusCode();
			$body = self::lies($antwort);
		} catch (\Throwable) {
			return ['status' => 'fehler', 'fehler' => 'nicht_erreichbar', 'http' => 0, 'wiederholen' => true];
		}
		if ($body === null) {
			return ['status' => 'fehler', 'fehler' => 'antwort_zu_gross', 'http' => $code, 'wiederholen' => false];
		}
		if ($code !== 200) {
			$fehler = self::fehlerCode($body) ?? 'http_' . $code;
			return ['status' => 'fehler', 'fehler' => $fehler, 'http' => $code, 'wiederholen' => $code === 429 || $code >= 500 || $fehler === 'keine_pruefung'];
		}
		$sig = $antwort->getHeader('X-NH-Signatur');
		if (!self::signaturGueltig($sig, $body, $this->einstellungen->pruefdienstSchluessel())) {
			return ['status' => 'fehler', 'fehler' => 'signatur', 'http' => 200, 'wiederholen' => true];
		}
		/** @var mixed $bericht */
		$bericht = json_decode($body, true);
		$sha = is_array($bericht) ? ($bericht['xml_sha256'] ?? null) : null;
		if (!is_array($bericht) || ($bericht['anfrage'] ?? null) !== $anfrage || !is_string($sha)
			|| !hash_equals(hash('sha256', $xml), $sha)
			|| !in_array($bericht['ergebnis'] ?? null, ['gueltig', 'gueltig_mit_hinweisen', 'ungueltig'], true)) {
			return ['status' => 'fehler', 'fehler' => 'bericht_passt_nicht', 'http' => 200, 'wiederholen' => true];
		}
		/** @var array<string, mixed> $bericht */
		return ['status' => 'ok', 'bericht' => $bericht, 'roh' => $body, 'signatur' => $sig];
	}

	/** Fehlerkennung aus einer Fehlerantwort (nur a-z und _). */
	private static function fehlerCode(string $body): ?string {
		/** @var mixed $j */
		$j = json_decode($body, true);
		if (!is_array($j) || !is_string($j['fehler'] ?? null)) {
			return null;
		}
		$c = (string)preg_replace('/[^a-z_]/', '', (string)$j['fehler']);
		return $c === '' ? null : substr($c, 0, 40);
	}

	/** Stand des Regelwerks (öffentlich, ohne Schlüssel). */
	public function stand(): ?array {
		$ziel = self::ziel($this->einstellungen->pruefdienstUrl());
		if ($ziel === null) {
			return null;
		}
		try {
			$a = $this->http->newClient()->get($ziel['url'] . '/v1/stand', [
				'timeout' => 10,
				'http_errors' => false,
				'allow_redirects' => false,
				'stream' => true,
				'nextcloud' => ['allow_local_address' => $ziel['lokal']],
			]);
			$body = $a->getStatusCode() === 200 ? self::lies($a) : null;
		} catch (\Throwable) {
			return null;
		}
		/** @var mixed $j */
		$j = $body === null ? null : json_decode($body, true);
		return is_array($j) ? $j : null;
	}

	/**
	 * Erlaubtes Ziel: nur https. http nur für 127.0.0.1, ::1 und localhost (Test-Überschreibung
	 * erechnung.pruefdienst_url); nur dann sind lokale Adressen erlaubt.
	 *
	 * @return array{url: string, lokal: bool}|null
	 */
	public static function ziel(string $url): ?array {
		$t = parse_url($url);
		if (!is_array($t) || !isset($t['scheme'], $t['host']) || isset($t['user']) || isset($t['pass']) || isset($t['query']) || isset($t['fragment'])) {
			return null;
		}
		$schema = strtolower($t['scheme']);
		$host = strtolower(trim($t['host'], '[]'));
		$lokal = in_array($host, ['127.0.0.1', '::1', 'localhost'], true);
		if ($schema !== 'https' && !($schema === 'http' && $lokal)) {
			return null;
		}
		return ['url' => rtrim($url, '/'), 'lokal' => $lokal];
	}

	/** Antwort lesen, höchstens MAX_ANTWORT Bytes (null = zu groß). */
	private static function lies(IResponse $a): ?string {
		$b = $a->getBody();
		if (is_string($b)) {
			return strlen($b) > self::MAX_ANTWORT ? null : $b;
		}
		if (!is_resource($b)) {
			throw new \RuntimeException('lesen');
		}
		$aus = '';
		try {
			while (!feof($b) && strlen($aus) <= self::MAX_ANTWORT) {
				$teil = fread($b, 65536);
				if ($teil === false) {
					throw new \RuntimeException('lesen');
				}
				$aus .= $teil;
			}
		} finally {
			fclose($b);
		}
		return strlen($aus) > self::MAX_ANTWORT ? null : $aus;
	}

	/**
	 * @param array<string, string> $schluessel kid => Base64(öffentlicher Schlüssel)
	 */
	public static function signaturGueltig(string $kopf, string $body, array $schluessel): bool {
		if (!function_exists('sodium_crypto_sign_verify_detached')) {
			return false;
		}
		if (preg_match('/^([a-z0-9-]{1,32})\.([A-Za-z0-9_-]{86})$/D', $kopf, $m) !== 1 || !isset($schluessel[$m[1]])) {
			return false;
		}
		$pk = base64_decode($schluessel[$m[1]], true);
		$sig = base64_decode(strtr($m[2], '-_', '+/') . '==', true);
		if ($pk === false || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
			return false;
		}
		try {
			return sodium_crypto_sign_verify_detached($sig, "nh-pruefdienst-bericht-v1\n" . $m[1] . "\n" . $body, $pk);
		} catch (\SodiumException) {
			return false;
		}
	}
}
