<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\Lizenz\Client;
use OCA\ERechnung\Lizenz\Instanz;
use OCA\ERechnung\Lizenz\LizenzDienst;
use OCA\ERechnung\Lizenz\OeffentlicheSchluessel;
use OCA\ERechnung\Lizenz\Speicher;
use OCP\Http\Client\IClientService;
use OCP\IConfig;

/**
 * Vertrag zur Auftragsverarbeitung für den Prüfdienst (docs/SCHNITTSTELLE.md 3.18): Text holen, abschließen, Stand,
 * Ende, Bestätigungsmail erneut. Eigener Aufruf statt Lizenzpaket-Client, weil der Vertragstext größer ist als dessen
 * Antwortgrenze (8 KB) und das Paket nur seine eigenen Endpunkte kennt. Gleiche Adresse (Client::basis) und gleiche
 * Felder (LizenzDienst::leistungsFelder). Jede Antwort ist signiert mit der Zweckzeile „nh-lizenz-avv-v1“ (kann nicht
 * als Lizenzantwort verwendet werden); ohne gültige Signatur, passende nonce, Kennung und Instanz wird nichts übernommen.
 *
 * Datenschutz: Die uid des Admins verlässt die Nextcloud nicht, nur bestaetiger = base64url(SHA-256("nh-avv-uid\n" + uid
 * + "\n" + secret)). Die Angaben (Name, Land, E-Mail …) gibt der Admin für diesen Vertrag ein.
 *
 * @psalm-api
 */
class AvvDienst {
	public const PRAEFIX = "nh-lizenz-avv-v1\n";
	public const MAX_ANTWORT = 256 * 1024;
	public const SPRACHEN = ['de', 'en'];
	public const ZEITLIMIT = 15;

	public function __construct(
		private Client $client,
		private LizenzDienst $lizenzDienst,
		private Speicher $speicher,
		private OeffentlicheSchluessel $schluessel,
		private IClientService $http,
		private AvvSpeicher $avv,
		private IConfig $config,
	) {
	}

	/**
	 * Vorlage in der Sprache holen (Markdown mit Platzhaltern), SHA-256 gegen die Signatur geprüft, lokal gespeichert.
	 *
	 * @return array{fassung: string, datum: string, sprache: string, sha256: string, text: string, adresse: string}
	 * @throws AvvFehler
	 */
	public function text(string $sprache): array {
		$sprache = in_array($sprache, self::SPRACHEN, true) ? $sprache : 'de';
		[$d, $json] = $this->anfragen('avvtext', ['sprache' => $sprache]);
		$text = self::str($json, 'text');
		$sha = self::str($d, 'sha256');
		$fassung = self::str($d, 'fassung');
		if ($text === null || $sha === null || $fassung === null || preg_match('/^\d{1,3}\.\d{1,3}$/D', $fassung) !== 1
			|| !hash_equals($sha, hash('sha256', $text)) || ($d['sprache'] ?? null) !== $sprache) {
			throw new AvvFehler('text_passt_nicht');
		}
		$this->avv->textSetzen($fassung, $sprache, $text);
		return ['fassung' => $fassung, 'datum' => self::str($d, 'datum') ?? '', 'sprache' => $sprache, 'sha256' => $sha, 'text' => $text,
			'adresse' => $this->lizenzDienst->aktuelleInstanz()->adresse()];
	}

	/**
	 * Vertrag verbindlich abschließen. $e: fassung, sprache, sha256 (vom Text, den der Admin gelesen hat), name, land,
	 * email, anschrift, dsb, vertreter, rolle, auftraggeber, genehmigung, gelesen, vertretung_beruflich.
	 * passwort_bestaetigt setzt der Aufrufer (#[PasswordConfirmationRequired]).
	 *
	 * @param array<string, mixed> $e
	 * @return array<string, mixed> gespeicherter Nachweis
	 * @throws AvvFehler
	 */
	public function abschluss(array $e, string $uid): array {
		$felder = ['fassung' => '', 'sprache' => '', 'sha256' => '', 'name' => '', 'land' => '', 'email' => '', 'anschrift' => '', 'dsb' => '',
			'vertreter' => '', 'rolle' => '', 'auftraggeber' => ''];
		$f = [];
		foreach ($felder as $k => $leer) {
			$f[$k] = is_string($e[$k] ?? null) ? trim(str_replace("\r\n", "\n", (string)$e[$k])) : $leer;
		}
		foreach (['gelesen', 'vertretung_beruflich', 'genehmigung'] as $k) {
			$f[$k] = ($e[$k] ?? false) === true;
		}
		$f['passwort_bestaetigt'] = true;
		$f['bestaetiger'] = $this->bestaetiger($uid);
		[$d, $json] = $this->anfragen('avvabschluss', $f);
		if (($d['gueltig'] ?? false) !== true || !is_string($d['nachweis_id'] ?? null)) {
			throw new AvvFehler(self::str($d, 'grund') ?? 'unbekannt', null, 403);
		}
		$n = [];
		foreach (['nachweis_id', 'zeit', 'fassung', 'sprache', 'sha256', 'name', 'land', 'email', 'anschrift', 'dsb', 'vertreter', 'rolle', 'auftraggeber', 'adresse'] as $k) {
			$n[$k] = self::str($d, $k) ?? '';
		}
		$n['ende'] = null;
		$n['ende_grund'] = null;
		$n['kennung'] = (string)($d['kennung'] ?? '');
		// Signierte Antwort unverändert, damit der Nachweis später prüfbar ist
		$n['umschlag'] = ['kid' => $json['kid'], 'daten' => $json['daten'], 'signatur' => $json['signatur']];
		$this->avv->nachweisSetzen($n);
		$this->avv->standSetzen(['nachweis_id' => $n['nachweis_id'], 'email_bestaetigt' => ($d['email_bestaetigt'] ?? false) === true, 'pflicht' => $this->avv->pflichtLautServer(), 'geholt' => time()]);
		// beide Sprachen der Vorlage für Anzeige und Kopie (die gelesene ist meist schon da)
		foreach (self::SPRACHEN as $s) {
			if ($this->avv->text($n['fassung'], $s) === null) {
				try {
					$this->text($s);
				} catch (AvvFehler) {
				}
			}
		}
		return $n;
	}

	/**
	 * Stand beim Lizenzserver holen und lokal merken; ein dort beendeter Vertrag wird lokal beendet.
	 *
	 * @return array<string, mixed>
	 * @throws AvvFehler
	 */
	public function stand(): array {
		[$d] = $this->anfragen('avvstand', []);
		return $this->standUebernehmen($d);
	}

	/**
	 * @return array<string, mixed>
	 * @throws AvvFehler
	 */
	public function mailErneut(): array {
		$n = $this->avv->nachweis();
		if (!$this->avv->laeuft() || $n === null) {
			throw new AvvFehler('kein_vertrag', null, 409);
		}
		[$d] = $this->anfragen('avvmail', ['nachweis_id' => (string)$n['nachweis_id']]);
		if (($d['gueltig'] ?? false) !== true) {
			throw new AvvFehler(self::str($d, 'grund') ?? 'unbekannt', null, 409);
		}
		return $this->standUebernehmen($d) + ['gesendet' => ($d['gesendet'] ?? false) === true];
	}

	/**
	 * Vertrag beenden (§ 12 Abs. 1). Der Lizenzserver bestätigt das Ende per Mail; lokal bleibt die Kopie.
	 *
	 * @throws AvvFehler
	 */
	public function ende(): void {
		$n = $this->avv->nachweis();
		if (!$this->avv->laeuft() || $n === null) {
			throw new AvvFehler('kein_vertrag', null, 409);
		}
		[$d] = $this->anfragen('avvende', ['nachweis_id' => (string)$n['nachweis_id']]);
		if (($d['gueltig'] ?? false) !== true && ($d['grund'] ?? null) !== 'nachweis_unbekannt') {
			throw new AvvFehler(self::str($d, 'grund') ?? 'unbekannt', null, 409);
		}
		$this->avv->endeSetzen(self::str($d, 'ende') ?? gmdate('Y-m-d\TH:i:s\Z'), self::str($d, 'ende_grund') ?? 'kunde');
	}

	/**
	 * Kopie des abgeschlossenen Vertrags als HTML (Vorlage + Werte). null ohne Nachweis oder ohne gespeicherte Vorlage.
	 */
	public function kopie(): ?string {
		$n = $this->avv->nachweis();
		$fassung = $n === null ? null : self::str($n, 'fassung');
		$sprache = $n === null ? null : self::str($n, 'sprache');
		if ($n === null || $fassung === null || $sprache === null) {
			return null;
		}
		$sha = self::str($n, 'sha256') ?? '';
		$id = self::str($n, 'nachweis_id') ?? '';
		$vorlage = $this->avv->text($fassung, $sprache);
		if ($vorlage === null || !hash_equals($sha, hash('sha256', $vorlage))) {
			try {
				$this->text($sprache);
			} catch (AvvFehler) {
			}
			$vorlage = $this->avv->text($fassung, $sprache);
			if ($vorlage === null || !hash_equals($sha, hash('sha256', $vorlage))) {
				return null;
			}
		}
		$de = $sprache === 'de';
		$fuss = ($de ? 'Nachweis-Nummer ' : 'Reference number ') . $id . ' · ' . ($de ? 'Fassung ' : 'version ') . $fassung
			. ' · ' . ($de ? 'SHA-256 der Vorlage ' : 'SHA-256 of the template ') . $sha;
		$ende = self::str($n, 'ende');
		if ($ende !== null) {
			$fuss .= "\n" . ($de ? 'Beendet am ' : 'Ended on ') . $ende;
		}
		return AvvKopie::dokument($vorlage, AvvKopie::werte($n, self::str($n, 'kennung') ?? ''), $sprache, $fuss);
	}

	/** Prüft die gespeicherte Signatur des Nachweises (für Tests und Diagnose). */
	public function nachweisSignaturGueltig(): bool {
		$u = $this->avv->nachweis()['umschlag'] ?? null;
		if (!is_array($u)) {
			return false;
		}
		try {
			$this->oeffnen($u, null, null);
			return true;
		} catch (AvvFehler) {
			return false;
		}
	}

	public function bestaetiger(string $uid): string {
		return Instanz::b64url(hash('sha256', "nh-avv-uid\n" . $uid . "\n" . $this->config->getSystemValueString('secret', ''), true));
	}

	/**
	 * @param array<string, mixed> $d geöffnete Daten von avvstand/avvmail
	 * @return array<string, mixed>
	 */
	private function standUebernehmen(array $d): array {
		$s = [];
		foreach (['nachweis_id', 'fassung', 'zeit', 'ende', 'ende_grund', 'email_maskiert', 'email_frist_bis', 'aktuelle_fassung', 'alte_fassung_bis'] as $k) {
			$s[$k] = self::str($d, $k);
		}
		foreach (['email_bestaetigt', 'mail_versandt', 'mail_fehler', 'pflicht'] as $k) {
			$s[$k] = ($d[$k] ?? false) === true;
		}
		$s['geholt'] = time();
		$this->avv->standSetzen($s);
		$n = $this->avv->nachweis();
		if ($n !== null && ($n['ende'] ?? null) === null) {
			if ($s['nachweis_id'] === $n['nachweis_id'] && is_string($s['ende'])) {
				$this->avv->endeSetzen($s['ende'], is_string($s['ende_grund']) ? $s['ende_grund'] : null);
			} elseif ($s['nachweis_id'] !== $n['nachweis_id']) {
				// Server kennt diesen Vertrag nicht (mehr) für diese Nextcloud, z. B. nach Umzug oder Löschung
				$this->avv->endeSetzen(gmdate('Y-m-d\TH:i:s\Z'), 'unbekannt');
			}
		}
		return $s;
	}

	/**
	 * @param array<string, mixed> $extra
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} geöffnete Daten, rohe Antwort
	 * @throws AvvFehler
	 */
	private function anfragen(string $endpunkt, array $extra): array {
		$schluessel = $this->speicher->schluessel();
		if ($schluessel === null) {
			throw new AvvFehler('schluessel_fehlt', null, 409);
		}
		$instanz = $this->lizenzDienst->aktuelleInstanz();
		$nonce = LizenzDienst::nonce();
		$felder = $this->lizenzDienst->leistungsFelder($schluessel, $instanz, $nonce) + $extra;
		$optionen = [
			'body' => json_encode($felder, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
			'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
			'timeout' => self::ZEITLIMIT,
			'connect_timeout' => 10,
			'allow_redirects' => false,
			'http_errors' => false,
			'stream' => true,
		];
		if ($this->client->testUrl() !== null) {
			$optionen['nextcloud'] = ['allow_local_address' => true];
		}
		try {
			$antwort = $this->http->newClient()->post($this->client->basis() . $endpunkt, $optionen);
			$status = $antwort->getStatusCode();
			$koerper = self::lesen($antwort->getBody());
		} catch (AvvFehler $e) {
			throw $e;
		} catch (\Throwable) {
			throw new AvvFehler('netz');
		}
		/** @var mixed $json */
		$json = json_decode($koerper, true, 8);
		if ($status === 422 || $status === 409) {
			$fehler = is_array($json) ? (string)preg_replace('/[^a-z_]/', '', self::str($json, 'fehler') ?? 'server') : 'server';
			$feld = is_array($json) && self::str($json, 'feld') !== null ? (string)preg_replace('/[^a-z_]/', '', (string)self::str($json, 'feld')) : null;
			throw new AvvFehler($fehler === '' ? 'server' : $fehler, $feld, $status);
		}
		if ($status === 429) {
			throw new AvvFehler('server_429', null, 429);
		}
		if ($status !== 200 || !is_array($json)) {
			throw new AvvFehler('server');
		}
		/** @var array<string, mixed> $roh */
		$roh = $json;
		return [$this->oeffnen($roh, $nonce, $instanz), $roh];
	}

	/** @param array<array-key, mixed> $a */
	private static function str(array $a, string $k): ?string {
		/** @var mixed $w */
		$w = $a[$k] ?? null;
		return is_string($w) ? $w : null;
	}

	/**
	 * Umschlag prüfen und Daten auspacken. Mit $nonce/$instanz auch: Antwort gehört zu dieser Anfrage und Nextcloud.
	 *
	 * @param array<array-key, mixed> $u
	 * @return array<string, mixed>
	 * @throws AvvFehler
	 */
	private function oeffnen(array $u, ?string $nonce, ?Instanz $instanz): array {
		$kid = $u['kid'] ?? null;
		$daten = $u['daten'] ?? null;
		$sig = $u['signatur'] ?? null;
		if (!is_string($kid) || !is_string($daten) || !is_string($sig) || !function_exists('sodium_crypto_sign_verify_detached')) {
			throw new AvvFehler('signatur');
		}
		$pub = $this->schluessel->fuer($kid);
		$sigRoh = base64_decode(strtr($sig, '-_', '+/'), true);
		if ($pub === null || $sigRoh === false || strlen($sigRoh) !== SODIUM_CRYPTO_SIGN_BYTES
			|| !sodium_crypto_sign_verify_detached($sigRoh, self::PRAEFIX . $kid . "\n" . $daten, $pub)) {
			throw new AvvFehler('signatur');
		}
		/** @var mixed $d */
		$d = json_decode((string)base64_decode(strtr($daten, '-_', '+/'), true), true, 8);
		if (!is_array($d) || ($d['typ'] ?? null) !== 'avv' || ($d['app'] ?? null) !== \OCA\ERechnung\AppInfo\Application::APP_ID) {
			throw new AvvFehler('signatur');
		}
		if ($nonce !== null && (($d['nonce'] ?? null) !== $nonce || ($instanz !== null && (($d['kennung'] ?? null) !== $instanz->kennung || ($d['instanz'] ?? null) !== $instanz->instanz)))) {
			throw new AvvFehler('signatur');
		}
		if (($d['gueltig'] ?? false) !== true && in_array($d['grund'] ?? null, ['unbekannt'], true)) {
			throw new AvvFehler('unbekannt', null, 403);
		}
		/** @var array<string, mixed> $d */
		return $d;
	}

	/** @param mixed $koerper string oder Stream */
	private static function lesen(mixed $koerper): string {
		if (is_string($koerper)) {
			$t = $koerper;
		} elseif (is_resource($koerper)) {
			$t = '';
			while (!feof($koerper) && strlen($t) <= self::MAX_ANTWORT) {
				$teil = fread($koerper, 65536);
				if ($teil === false) {
					break;
				}
				$t .= $teil;
			}
			fclose($koerper);
		} else {
			throw new AvvFehler('server');
		}
		if (strlen($t) > self::MAX_ANTWORT) {
			throw new AvvFehler('server');
		}
		return $t;
	}
}
