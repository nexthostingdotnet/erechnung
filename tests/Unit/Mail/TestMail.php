<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Tests\Unit\Hilfe\TestPdf;

/** Baut Test-Mails (MIME) für die Mail-Tests (Unit und Dovecot). */
final class TestMail {
	public const XML = '<?xml version="1.0" encoding="UTF-8"?><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID>R-1</ID></Invoice>';

	/**
	 * multipart/mixed mit Textteil und Anhängen (base64).
	 *
	 * @param list<array{0: string, 1: string, 2: string}> $anhaenge [Content-Type-Kopf (ohne „Content-Type: “), Content-Disposition-Kopf oder '', Inhalt]
	 */
	public static function mit(array $anhaenge, string $messageId = '<r-1@lieferant.example>', string $betreff = 'Rechnung R-1'): string {
		$grenze = '=_grenze_' . substr(hash('sha256', $messageId . $betreff), 0, 12);
		$m = "From: Lieferant GmbH <rechnung@lieferant.example>\r\n"
			. "To: eingang@firma.example\r\n"
			. 'Subject: ' . $betreff . "\r\n"
			. "Date: Wed, 09 Dec 2026 10:15:00 +0100 (CET)\r\n"
			. ($messageId === '' ? '' : 'Message-ID: ' . $messageId . "\r\n")
			. "MIME-Version: 1.0\r\n"
			. 'Content-Type: multipart/mixed; boundary="' . $grenze . "\"\r\n\r\n"
			. "This is a multi-part message in MIME format.\r\n\r\n"
			. '--' . $grenze . "\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
			. "Sehr geehrte Damen und Herren,=0Aanbei die Rechnung.\r\n";
		foreach ($anhaenge as [$typ, $dispo, $inhalt]) {
			$m .= '--' . $grenze . "\r\nContent-Type: " . $typ . "\r\n"
				. ($dispo === '' ? '' : 'Content-Disposition: ' . $dispo . "\r\n")
				. "Content-Transfer-Encoding: base64\r\n\r\n"
				. chunk_split(base64_encode($inhalt), 76, "\r\n");
		}
		return $m . '--' . $grenze . "--\r\n";
	}

	public static function ohneAnhang(string $messageId = '<text@lieferant.example>'): string {
		return "From: a@b.example\r\nSubject: Hallo\r\nMessage-ID: " . $messageId . "\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nNur Text.\r\n";
	}

	public static function xml(string $name = 'rechnung.xml'): array {
		return ['application/xml; name="' . $name . '"', 'attachment; filename="' . $name . '"', self::XML];
	}

	public static function pdf(string $name = 'rechnung.pdf'): array {
		return ['application/pdf; name="' . $name . '"', 'attachment; filename="' . $name . '"', TestPdf::mit(['factur-x.xml' => self::XML])];
	}

	public static function zip(string $name = 'rechnungen.zip'): array {
		return ['application/zip', 'attachment; filename="' . $name . '"', "PK\x03\x04" . str_repeat("\0", 26)];
	}
}
