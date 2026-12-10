<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Mail\Leitung;
use OCA\ERechnung\Mail\MailFehler;

/** Attrappe einer IMAP-Verbindung: liefert eine vorgegebene Server-Mitschrift und merkt sich, was gesendet wurde. */
final class FakeLeitung implements Leitung {
	public string $gesendet = '';
	public bool $tls = false;
	public bool $zu = false;
	private int $pos = 0;
	private string $server;

	/** @param list<string> $zeilen Serverzeilen (CRLF wird angehängt) */
	public function __construct(array $zeilen) {
		$this->server = $zeilen === [] ? '' : implode("\r\n", $zeilen) . "\r\n";
	}

	#[\Override]
	public function schreibe(string $daten): void {
		if ($this->zu) {
			throw new MailFehler('verbindung');
		}
		$this->gesendet .= $daten;
	}

	#[\Override]
	public function zeile(int $max): string {
		$p = strpos($this->server, "\n", $this->pos);
		if ($this->zu || $p === false) {
			throw new MailFehler('verbindung');
		}
		$z = substr($this->server, $this->pos, $p - $this->pos + 1);
		if (strlen($z) > $max) {
			throw new MailFehler('verbindung');
		}
		$this->pos = $p + 1;
		return $z;
	}

	#[\Override]
	public function lies(int $n): string {
		if ($this->pos + $n > strlen($this->server)) {
			throw new MailFehler('verbindung');
		}
		$s = substr($this->server, $this->pos, $n);
		$this->pos += $n;
		return $s;
	}

	#[\Override]
	public function verwirf(int $n): void {
		$this->lies($n);
	}

	#[\Override]
	public function tlsStarten(): void {
		$this->tls = true;
	}

	#[\Override]
	public function schliessen(): void {
		$this->zu = true;
	}

	/** Noch nicht gelesene Bytes der Mitschrift. */
	public function rest(): int {
		return strlen($this->server) - $this->pos;
	}
}
