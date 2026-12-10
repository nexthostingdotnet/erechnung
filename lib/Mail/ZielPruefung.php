<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

use OCP\IConfig;
use OCP\Security\IRemoteHostValidator;

/**
 * Wohin der Mail-Abruf verbinden darf (gegen SSRF): keine Ziele im eigenen Netz (Loopback, Link-Local, privat,
 * reserviert), außer der Admin erlaubt das in config.php mit 'allow_local_remote_servers' => true.
 * Der Name wird einmal aufgelöst, alle Adressen müssen erlaubt sein, verbunden wird mit genau dieser Adresse
 * (keine zweite Auflösung, die ein DNS-Rebinding ausnutzen könnte). Das Zertifikat wird gegen den Namen geprüft.
 */
class ZielPruefung {
	public function __construct(
		private IRemoteHostValidator $validator,
		private IConfig $config,
	) {
	}

	/** Host aus der Eingabe in Normalform (klein, IPv6 ohne Klammern) oder null, wenn weder Name noch IP. */
	public static function normalform(string $host): ?string {
		$h = strtolower(trim($host));
		if (str_starts_with($h, '[') && str_ends_with($h, ']')) {
			$h = substr($h, 1, -1);
		}
		if (filter_var($h, FILTER_VALIDATE_IP) !== false) {
			return $h;
		}
		$h = rtrim($h, '.');
		if ($h !== '' && preg_match('/[^\x20-\x7E]/', $h) === 1 && function_exists('idn_to_ascii')) {
			$a = idn_to_ascii($h, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
			$h = is_string($a) ? $a : '';
		}
		if (strlen($h) > 253 || preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/D', $h) !== 1) {
			return null;
		}
		// reine Zahlen mit Punkten sind keine Namen (z. B. „127.1“ oder „2130706433“)
		if (preg_match('/^[0-9.]+$/D', $h) === 1) {
			return null;
		}
		return $h;
	}

	private function lokalErlaubt(): bool {
		return $this->config->getSystemValueBool('allow_local_remote_servers', false);
	}

	/** Prüfung beim Speichern (ohne DNS): Name oder IP-Adresse, die nicht ins eigene Netz zeigt. */
	public function erlaubt(string $host): bool {
		if ($this->lokalErlaubt()) {
			return true;
		}
		if (!$this->validator->isValid($host)) {
			return false;
		}
		return filter_var($host, FILTER_VALIDATE_IP) === false || self::oeffentlich($host);
	}

	/**
	 * Adresse zum Verbinden (aufgelöst und geprüft).
	 *
	 * @throws MailFehler ziel (nicht erlaubt) oder verbindung (Name nicht auflösbar)
	 */
	public function adresse(string $host): string {
		$adressen = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->aufloesen($host);
		if ($adressen === []) {
			throw new MailFehler('verbindung');
		}
		if (!$this->lokalErlaubt()) {
			if (!$this->validator->isValid($host)) {
				throw new MailFehler('ziel');
			}
			foreach ($adressen as $ip) {
				if (!self::oeffentlich($ip) || !$this->validator->isValid($ip)) {
					throw new MailFehler('ziel');
				}
			}
		}
		return $adressen[0];
	}

	/** @return list<string> IPv4 zuerst (auch aus /etc/hosts), dann IPv6 */
	private function aufloesen(string $host): array {
		$aus = [];
		$v4 = gethostbynamel($host);
		if (is_array($v4)) {
			$aus = $v4;
		}
		set_error_handler(static fn (): bool => true);
		try {
			$v6 = dns_get_record($host, DNS_AAAA);
		} finally {
			restore_error_handler();
		}
		if (is_array($v6)) {
			foreach ($v6 as $r) {
				if (isset($r['ipv6']) && is_string($r['ipv6'])) {
					$aus[] = $r['ipv6'];
				}
			}
		}
		return array_values(array_unique($aus));
	}

	/** Keine private, Loopback-, Link-Local- oder reservierte Adresse (auch nicht als IPv4 in IPv6). */
	public static function oeffentlich(string $ip): bool {
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
			return false;
		}
		$bin = inet_pton($ip);
		if ($bin === false) {
			return false;
		}
		if (strlen($bin) === 16) {
			// ::ffff:a.b.c.d und ::a.b.c.d (IPv4 eingebettet), 64:ff9b::/96 (NAT64)
			if (str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff") || str_starts_with($bin, str_repeat("\0", 12))
				|| str_starts_with($bin, "\x00\x64\xff\x9b" . str_repeat("\0", 8))) {
				$v4 = inet_ntop(substr($bin, 12));
				return is_string($v4) && self::oeffentlich($v4);
			}
			// 2002::/16 (6to4): IPv4 in Byte 2–5
			if (str_starts_with($bin, "\x20\x02")) {
				$v4 = inet_ntop(substr($bin, 2, 4));
				return is_string($v4) && self::oeffentlich($v4);
			}
			// 2001:0000::/32 (Teredo): Server-IPv4 in Byte 4–7, Client-IPv4 bitweise invertiert in Byte 12–15
			if (str_starts_with($bin, "\x20\x01\x00\x00")) {
				$server = inet_ntop(substr($bin, 4, 4));
				$client = inet_ntop(~substr($bin, 12, 4));
				return is_string($server) && is_string($client) && self::oeffentlich($server) && self::oeffentlich($client);
			}
			// fc00::/7 (ULA), fe80::/10 (Link-Local), ff00::/8 (Multicast)
			$b0 = ord($bin[0]);
			$b1 = ord($bin[1]);
			return ($b0 & 0xFE) !== 0xFC && !($b0 === 0xFE && ($b1 & 0xC0) === 0x80) && $b0 !== 0xFF && self::global($ip);
		}
		$b0 = ord($bin[0]);
		$b1 = ord($bin[1]);
		// 100.64.0.0/10 (CGNAT), 224.0.0.0/4 (Multicast) und höher
		return !($b0 === 100 && ($b1 & 0xC0) === 64) && $b0 < 224 && $b0 !== 0 && $b0 !== 127 && !($b0 === 169 && $b1 === 254) && self::global($ip);
	}

	/**
	 * Nur für reine Adressen (nicht für 6to4, Teredo, eingebettetes IPv4; die prüft oeffentlich() über die IPv4):
	 * PHP 8.2+ kennt alle nicht global erreichbaren Bereiche nach RFC 6890, dazu eigene Sonderbereiche (Sicherheit-2 Nr. 46).
	 */
	private static function global(string $ip): bool {
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
			return false;
		}
		return !self::sonderbereich($ip);
	}

	/**
	 * Sonderbereiche, die FILTER_FLAG_NO_PRIV_RANGE/NO_RES_RANGE nicht kennen (Sicherheit-2 Nr. 46): Dokumentation,
	 * Benchmark, Protokoll-Zuweisungen, 6to4-Relay, Discard, ORCHID, SRv6.
	 */
	private const SONDER = [
		'192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
		'100::/64', '2001:2::/48', '2001:10::/28', '2001:20::/28', '2001:db8::/32', '3fff::/20', '5f00::/16',
	];

	private static function sonderbereich(string $ip): bool {
		$bin = inet_pton($ip);
		if ($bin === false) {
			return true;
		}
		foreach (self::SONDER as $netz) {
			[$basis, $laenge] = explode('/', $netz);
			$b = inet_pton($basis);
			if ($b === false || strlen($b) !== strlen($bin)) {
				continue;
			}
			$bytes = intdiv((int)$laenge, 8);
			$rest = (int)$laenge % 8;
			if (substr($bin, 0, $bytes) !== substr($b, 0, $bytes)) {
				continue;
			}
			if ($rest === 0) {
				return true;
			}
			$maske = (0xFF << (8 - $rest)) & 0xFF;
			if ((ord($bin[$bytes]) & $maske) === (ord($b[$bytes]) & $maske)) {
				return true;
			}
		}
		return false;
	}
}
