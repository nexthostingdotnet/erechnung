<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Mail\MailFehler;
use OCA\ERechnung\Mail\PostfachZugriff;

/** Postfach im Speicher (ein Ordner plus Zielordner) für die Abruf-Tests. */
final class FakePostfach implements PostfachZugriff {
	public int $uidvalidity = 100;
	public bool $move = true;
	/** @var array<int, string> UID => Mail */
	public array $mails = [];
	/** @var array<int, int> UID => vorgetäuschte Größe */
	public array $groesse = [];
	/** @var array<int, list<string>> UID => Kennzeichen */
	public array $flags = [];
	/** @var array<int, string> UID => Zielordner */
	public array $verschoben = [];
	/** @var list<int> */
	public array $geholt = [];
	public int $abgemeldet = 0;
	public ?string $fehlerBeiHolen = null;
	public bool $markierenWirft = false;
	private int $naechste = 1;

	public function neu(string $mail, ?int $groesse = null): int {
		$uid = $this->naechste++;
		$this->mails[$uid] = $mail;
		if ($groesse !== null) {
			$this->groesse[$uid] = $groesse;
		}
		return $uid;
	}

	#[\Override]
	public function ordnerListe(): array {
		return ['INBOX', 'Erledigt'];
	}

	#[\Override]
	public function waehle(string $ordner): int {
		if ($ordner !== 'INBOX') {
			throw new MailFehler('ordner_fehlt');
		}
		return $this->uidvalidity;
	}

	#[\Override]
	public function uidsAb(int $ab): array {
		return array_values(array_filter(array_keys($this->mails), static fn (int $u): bool => $u >= $ab));
	}

	#[\Override]
	public function groessen(array $uids): array {
		$aus = [];
		foreach ($uids as $u) {
			if (isset($this->mails[$u])) {
				$aus[$u] = $this->groesse[$u] ?? strlen($this->mails[$u]);
			}
		}
		return $aus;
	}

	#[\Override]
	public function kopf(int $uid): string {
		$m = $this->mails[$uid] ?? '';
		$p = strpos($m, "\r\n\r\n");
		return $p === false ? $m : substr($m, 0, $p + 4);
	}

	#[\Override]
	public function holen(int $uid, int $max): ?string {
		if ($this->fehlerBeiHolen !== null) {
			throw new MailFehler($this->fehlerBeiHolen);
		}
		$this->geholt[] = $uid;
		return isset($this->mails[$uid]) && strlen($this->mails[$uid]) <= $max ? $this->mails[$uid] : null;
	}

	#[\Override]
	public function kannVerschieben(): bool {
		return $this->move;
	}

	#[\Override]
	public function verschieben(int $uid, string $ziel): void {
		if ($ziel !== 'Erledigt') {
			throw new MailFehler('ordner_fehlt');
		}
		$this->verschoben[$uid] = $ziel;
		unset($this->mails[$uid]);
	}

	#[\Override]
	public function markieren(int $uid): void {
		if ($this->markierenWirft) {
			throw new MailFehler('verbindung');
		}
		$this->flags[$uid] = ['\\Seen', self::SCHLAGWORT];
	}

	#[\Override]
	public function abmelden(): void {
		$this->abgemeldet++;
	}
}
