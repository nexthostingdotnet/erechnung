<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/**
 * Fehler beim Mail-Abruf. $fehler ist ein fester Code für Oberfläche und Datenbank (letzter_fehler):
 * verbindung, zertifikat, anmeldung, ordner_fehlt, tls_pflicht, ziel (Ziel nicht erlaubt), laeuft (Abruf läuft schon),
 * ablage_fehlt. Die Nachricht enthält nie Zugangsdaten und nie Antworttext des Servers.
 */
final class MailFehler extends \RuntimeException {
	public function __construct(
		public readonly string $fehler,
	) {
		parent::__construct('IMAP: ' . $fehler);
	}
}
