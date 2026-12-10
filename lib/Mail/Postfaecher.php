<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

use OCA\ERechnung\Db\MailMapper;
use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Service\EingabeFehler;
use OCP\Security\ICrypto;

/**
 * Postfächer anlegen, ändern, löschen; strenge Prüfung der Eingaben. Das Passwort wird nur verschlüsselt
 * gespeichert (ICrypto) und nie zurückgegeben.
 */
class Postfaecher {
	public const TLS = ['ssl', 'starttls'];
	/** Erlaubte Ports: IMAP mit STARTTLS und IMAPS */
	public const PORTS = [143, 993];
	public const NACH_ABRUF = ['verschieben', 'gelesen'];

	public function __construct(
		private PostfachMapper $postfaecher,
		private MailMapper $mails,
		private ICrypto $crypto,
		private ZielPruefung $ziel,
	) {
	}

	/**
	 * @param array<array-key, mixed> $p
	 * @throws EingabeFehler
	 */
	public function anlegen(int $ablageId, array $p): Postfach {
		$pf = new Postfach();
		$pf->setAblageId($ablageId);
		$this->uebernehmen($pf, $p, true);
		return $this->postfaecher->insert($pf);
	}

	/**
	 * @param array<array-key, mixed> $p
	 * @throws EingabeFehler
	 */
	public function aendern(Postfach $pf, array $p): Postfach {
		$this->uebernehmen($pf, $p, false);
		return $this->postfaecher->update($pf);
	}

	/**
	 * Postfach löschen. Mail-Einträge, aus denen Belege entstanden sind (Status „verarbeitet“), bleiben als
	 * Herkunftsnachweis der Belege (beleg.mail_id); alle anderen werden mit gelöscht.
	 */
	public function loeschen(Postfach $pf): void {
		$this->mails->loescheOhneBeleg($pf->getId());
		$this->postfaecher->delete($pf);
	}

	/**
	 * @param array<array-key, mixed> $p
	 * @throws EingabeFehler
	 */
	private function uebernehmen(Postfach $pf, array $p, bool $neu): void {
		$host = ZielPruefung::normalform(self::text($p, 'host', 255));
		if ($host === null || !$this->ziel->erlaubt($host)) {
			throw new EingabeFehler('host');
		}
		$port = $p['port'] ?? null;
		if (is_string($port) && preg_match('/^\d{1,5}$/D', $port) === 1) {
			$port = (int)$port;
		}
		// Nur die IMAP-Ports (Sicherheit-2 Nr. 46): sonst taugt der Abruf als Portscanner ins Internet
		if (!is_int($port) || !in_array($port, self::PORTS, true)) {
			throw new EingabeFehler('port');
		}
		$tls = $p['tls'] ?? null;
		if (!is_string($tls) || !in_array($tls, self::TLS, true)) {
			throw new EingabeFehler('tls');
		}
		$benutzer = self::text($p, 'benutzer', 255);
		if ($benutzer === '') {
			throw new EingabeFehler('benutzer');
		}
		$passwort = $p['passwort'] ?? '';
		// Keine Steuerzeichen (Sicherheit-2 Nr. 43): Zeilenumbrüche haben in einem IMAP-Befehl nichts zu suchen
		if (!is_string($passwort) || strlen($passwort) > 1024 || preg_match('/[\x00-\x1F\x7F]/', $passwort) === 1) {
			throw new EingabeFehler('passwort');
		}
		$ordner = self::text($p, 'ordner', 200);
		if ($ordner === '') {
			$ordner = 'INBOX';
		}
		$nach = $p['nach_abruf'] ?? null;
		if (!is_string($nach) || !in_array($nach, self::NACH_ABRUF, true)) {
			throw new EingabeFehler('nach_abruf');
		}
		$ziel = null;
		if ($nach === 'verschieben') {
			$ziel = self::text($p, 'ziel_ordner', 200);
			if ($ziel === '' || strcasecmp($ziel, $ordner) === 0) {
				throw new EingabeFehler('ziel_ordner');
			}
		}
		$eml = self::bool($p, 'eml_ablegen', true);
		$aktiv = self::bool($p, 'aktiv', true);
		$name = self::text($p, 'name', 200);
		if ($name === '') {
			$name = mb_substr($benutzer . '@' . $host, 0, 200, 'UTF-8');
		}

		// Anderes Postfach (Server, Konto, Ordner) → Abrufstand von vorn; die Message-ID schützt vor Doppelten.
		$anderesKonto = !$neu && ($pf->getHost() !== $host || $pf->getPort() !== $port || $pf->getBenutzer() !== $benutzer);
		if ($passwort === '' && ($neu || $anderesKonto)) {
			// Ein gespeichertes Passwort geht nie an einen anderen Server oder für ein anderes Konto hinaus.
			throw new EingabeFehler('passwort');
		}
		if ($anderesKonto || (!$neu && $pf->getOrdner() !== $ordner)) {
			$pf->setUidvalidity(null);
			$pf->setLetzteUid(0);
		}
		if ($neu || $anderesKonto || $passwort !== '') {
			$pf->setFehlerZaehler(0);
			$pf->setLetzterFehler(null);
		}
		$pf->setName($name);
		$pf->setHost($host);
		$pf->setPort($port);
		$pf->setTls($tls);
		$pf->setBenutzer($benutzer);
		if ($passwort !== '') {
			$pf->setPasswortEnc($this->crypto->encrypt($passwort));
		}
		$pf->setOrdner($ordner);
		$pf->setNachAbruf($nach);
		$pf->setZielOrdner($ziel);
		$pf->setEmlAblegen($eml ? 1 : 0);
		$pf->setAktiv($aktiv ? 1 : 0);
	}

	/**
	 * Einzeiliger Text ohne Steuerzeichen, höchstens $max Zeichen.
	 *
	 * @param array<array-key, mixed> $p
	 * @throws EingabeFehler
	 */
	private static function text(array $p, string $feld, int $max): string {
		$w = $p[$feld] ?? '';
		if (!is_string($w) || !mb_check_encoding($w, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $w) === 1) {
			throw new EingabeFehler($feld);
		}
		$w = trim($w);
		if (mb_strlen($w, 'UTF-8') > $max) {
			throw new EingabeFehler($feld);
		}
		return $w;
	}

	/**
	 * @param array<array-key, mixed> $p
	 * @throws EingabeFehler
	 */
	private static function bool(array $p, string $feld, bool $standard): bool {
		/** @var mixed $w */
		$w = $p[$feld] ?? $standard;
		return match (true) {
			is_bool($w) => $w,
			$w === 1, $w === '1', $w === 'true' => true,
			$w === 0, $w === '0', $w === 'false' => false,
			default => throw new EingabeFehler($feld),
		};
	}
}
