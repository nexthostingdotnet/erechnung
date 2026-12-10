<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/**
 * TCP-Verbindung mit TLS (sofort oder nach STARTTLS). Zertifikat und Hostname werden immer geprüft;
 * es gibt bewusst keinen Schalter zum Abschalten. $cafile ersetzt nur die Liste vertrauenswürdiger Stellen
 * (in Nextcloud: das Zertifikatsbündel der Instanz).
 */
final class TlsLeitung implements Leitung {
	private const VERBINDEN_SEKUNDEN = 15;
	private const LESEN_SEKUNDEN = 60;
	/** Gesamtfrist je Verbindung (= je Abruflauf eines Postfachs), damit ein tröpfelnder Server den Lauf nicht festhält */
	public const GESAMT_SEKUNDEN = 120;
	private const BLOCK = 1048576;

	/** @var resource */
	private $strom;
	private bool $tls = false;
	private bool $zu = false;
	private float $ende;

	/** @param resource $strom */
	private function __construct($strom, float $gesamtSekunden) {
		$this->strom = $strom;
		$this->ende = microtime(true) + $gesamtSekunden;
	}

	/**
	 * @param string $adresse IP-Adresse oder Name, mit dem verbunden wird (gepinnt, siehe ZielPruefung)
	 * @param string $name Hostname, gegen den das Zertifikat geprüft wird
	 * @throws MailFehler
	 */
	public static function oeffne(string $adresse, int $port, string $name, bool $sofortTls, ?string $cafile, float $gesamtSekunden = self::GESAMT_SEKUNDEN): self {
		$ssl = [
			'verify_peer' => true,
			'verify_peer_name' => true,
			'allow_self_signed' => false,
			'peer_name' => $name,
			'SNI_enabled' => true,
			'disable_compression' => true,
			'capture_peer_cert' => false,
		];
		if ($cafile !== null && $cafile !== '') {
			$ssl['cafile'] = $cafile;
		}
		$kontext = stream_context_create(['ssl' => $ssl]);
		$ziel = str_contains($adresse, ':') ? '[' . $adresse . ']' : $adresse;
		$fehlerNr = 0;
		$fehlerText = '';
		$s = self::still(static fn () => stream_socket_client('tcp://' . $ziel . ':' . $port, $fehlerNr, $fehlerText, self::VERBINDEN_SEKUNDEN, STREAM_CLIENT_CONNECT, $kontext));
		if (!is_resource($s)) {
			throw new MailFehler('verbindung');
		}
		stream_set_timeout($s, self::LESEN_SEKUNDEN);
		$l = new self($s, $gesamtSekunden);
		if ($sofortTls) {
			$l->tlsStarten();
		}
		return $l;
	}

	#[\Override]
	public function tlsStarten(): void {
		if ($this->tls) {
			return;
		}
		$this->offen();
		// STARTTLS-Einschleusung: Was der Server vor dem Handschlag schon nachgeschoben hat, darf nicht als
		// verschlüsselte Antwort gelten.
		if (stream_get_meta_data($this->strom)['unread_bytes'] > 0) {
			$this->schliessen();
			throw new MailFehler('verbindung');
		}
		$meldung = '';
		$ok = self::still(fn () => stream_socket_enable_crypto($this->strom, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT), $meldung);
		if ($ok !== true) {
			$this->schliessen();
			throw new MailFehler(self::istZertifikatsfehler($meldung) ? 'zertifikat' : 'verbindung');
		}
		$this->tls = true;
	}

	/** Zertifikat ungültig, abgelaufen, unbekannte Stelle oder falscher Name (Texte von PHP/OpenSSL). */
	public static function istZertifikatsfehler(string $meldung): bool {
		return preg_match('/certificate|did not match|verify|CN=|peer_name|subjectAltName/i', $meldung) === 1;
	}

	/** Verbindung offen und Gesamtfrist nicht abgelaufen; die Lesefrist wird auf die Restzeit gekürzt. */
	private function offen(): void {
		if ($this->zu) {
			throw new MailFehler('verbindung');
		}
		$rest = $this->ende - microtime(true);
		if ($rest <= 0) {
			$this->schliessen();
			throw new MailFehler('verbindung');
		}
		$rest = min((float)self::LESEN_SEKUNDEN, $rest);
		stream_set_timeout($this->strom, (int)$rest, (int)(($rest - floor($rest)) * 1000000));
	}

	#[\Override]
	public function schreibe(#[\SensitiveParameter] string $daten): void {
		$rest = $daten;
		while ($rest !== '') {
			$this->offen();
			$n = self::still(fn () => fwrite($this->strom, $rest));
			if (!is_int($n) || $n <= 0) {
				throw new MailFehler('verbindung');
			}
			$rest = substr($rest, $n);
		}
	}

	#[\Override]
	public function zeile(int $max): string {
		$aus = '';
		while (!str_ends_with($aus, "\n")) {
			$this->offen();
			$teil = self::still(fn () => fgets($this->strom, 8193));
			if (!is_string($teil) || $teil === '') {
				throw new MailFehler('verbindung');
			}
			$aus .= $teil;
			if (strlen($aus) > $max) {
				throw new MailFehler('verbindung');
			}
		}
		return $aus;
	}

	#[\Override]
	public function lies(int $n): string {
		$teile = [];
		$rest = $n;
		while ($rest > 0) {
			$teil = $this->block(min($rest, self::BLOCK));
			$teile[] = $teil;
			$rest -= strlen($teil);
		}
		return implode('', $teile);
	}

	#[\Override]
	public function verwirf(int $n): void {
		$rest = $n;
		while ($rest > 0) {
			$rest -= strlen($this->block(min($rest, self::BLOCK)));
		}
	}

	/** @param positive-int $max */
	private function block(int $max): string {
		$this->offen();
		$teil = self::still(fn () => fread($this->strom, $max));
		if (!is_string($teil) || $teil === '') {
			throw new MailFehler('verbindung');
		}
		return $teil;
	}

	#[\Override]
	public function schliessen(): void {
		if ($this->zu) {
			return;
		}
		$this->zu = true;
		$s = $this->strom;
		self::still(static fn () => fclose($s));
	}

	/**
	 * Ruft $f auf und fängt PHP-Warnungen ab (sie könnten Hostnamen enthalten und gehören nicht ins Protokoll).
	 *
	 * @template T
	 * @param callable(): T $f
	 * @param-out string $meldung
	 * @return T
	 */
	private static function still(callable $f, ?string &$meldung = null) {
		$meldung = '';
		set_error_handler(static function (int $nr, string $text) use (&$meldung): bool {
			$meldung .= $text . "\n";
			return true;
		});
		try {
			return $f();
		} finally {
			restore_error_handler();
		}
	}
}
