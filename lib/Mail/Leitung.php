<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/**
 * Byte-Leitung zum IMAP-Server (echt: TlsLeitung; in Tests eine Attrappe mit vorgegebenen Antworten).
 * Alle Methoden werfen bei Abbruch oder Zeitüberschreitung MailFehler('verbindung').
 */
interface Leitung {
	public function schreibe(#[\SensitiveParameter] string $daten): void;

	/** Eine Zeile einschließlich Zeilenende; länger als $max Bytes → MailFehler. */
	public function zeile(int $max): string;

	/** Genau $n Bytes. */
	public function lies(int $n): string;

	/** $n Bytes lesen und verwerfen (ohne sie im Speicher zu halten). */
	public function verwirf(int $n): void;

	/** TLS auf der bestehenden Verbindung starten (STARTTLS); Zertifikat und Name werden geprüft. */
	public function tlsStarten(): void;

	public function schliessen(): void;
}
