<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Mail\ImapZugriff;
use OCA\ERechnung\Mail\MailFehler;
use PHPUnit\Framework\TestCase;

/** IMAP-Client gegen eine vorgegebene Server-Mitschrift (FakeLeitung). */
class ImapZugriffTest extends TestCase {
	private const PW = 'Geh"eim\\1';

	/**
	 * Angemeldeter Client (LOGIN = E1); danach beginnen die Befehle bei E2.
	 *
	 * @param list<string> $danach
	 * @return array{0: ImapZugriff, 1: FakeLeitung}
	 */
	private function angemeldet(array $danach, string $faehig = 'IMAP4rev1 MOVE LITERAL+'): array {
		$l = new FakeLeitung(array_merge([
			'* OK [CAPABILITY IMAP4rev1 LITERAL+ AUTH=PLAIN] Dovecot ready.',
			'E1 OK [CAPABILITY ' . $faehig . '] Logged in',
		], $danach));
		$z = new ImapZugriff($l);
		$z->anmelden(false, 'rechnung@firma.de', 'geheim');
		$l->gesendet = '';
		return [$z, $l];
	}

	private function fehlerCode(callable $f): string {
		try {
			$f();
		} catch (MailFehler $e) {
			return $e->fehler;
		}
		$this->fail('MailFehler erwartet');
	}

	public function testLoginMitAnfuehrungszeichenUndBackslash(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1] hi', 'E1 OK [CAPABILITY IMAP4rev1 MOVE] ok']);
		(new ImapZugriff($l))->anmelden(false, 'u', self::PW);
		$this->assertSame("E1 LOGIN \"u\" \"Geh\\\"eim\\\\1\"\r\n", $l->gesendet);
	}

	public function testLoginMitUmlautAlsLiteralMitFortsetzung(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1] hi', '+ go ahead', 'E1 OK done', '* CAPABILITY IMAP4rev1 MOVE', 'E2 OK']);
		$z = new ImapZugriff($l);
		$z->anmelden(false, 'u', 'pässwort');
		$this->assertSame("E1 LOGIN \"u\" {9}\r\npässwort\r\nE2 CAPABILITY\r\n", $l->gesendet);
		$this->assertTrue($z->kannVerschieben());
	}

	public function testLoginMitLiteralPlusOhneWarten(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1 LITERAL+] hi', 'E1 OK [CAPABILITY IMAP4rev1] ok']);
		(new ImapZugriff($l))->anmelden(false, "u\r\nx", 'pw');
		$this->assertSame("E1 LOGIN {4+}\r\nu\r\nx \"pw\"\r\n", $l->gesendet);
	}

	public function testFalschesPasswortOhnePasswortInDerAusnahme(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1] hi', 'E1 NO [AUTHENTICATIONFAILED] Authentication failed.']);
		try {
			(new ImapZugriff($l))->anmelden(false, 'u', 'Sehr9Geheim');
			$this->fail('Anmeldung hätte scheitern müssen');
		} catch (MailFehler $e) {
			$this->assertSame('anmeldung', $e->fehler);
			$this->assertStringNotContainsString('Sehr9Geheim', (string)$e);
			$this->assertStringNotContainsString('Sehr9Geheim', print_r($e->getTrace(), true));
		}
	}

	public function testStarttlsSchaltetVorDerAnmeldungUm(): void {
		$l = new FakeLeitung([
			'* OK [CAPABILITY IMAP4rev1 STARTTLS LOGINDISABLED] hi',
			'E1 OK Begin TLS negotiation now.',
			'* CAPABILITY IMAP4rev1 AUTH=PLAIN',
			'E2 OK',
			'E3 OK [CAPABILITY IMAP4rev1 MOVE] Logged in',
		]);
		(new ImapZugriff($l))->anmelden(true, 'u', 'pw');
		$this->assertTrue($l->tls);
		$this->assertSame("E1 STARTTLS\r\nE2 CAPABILITY\r\nE3 LOGIN \"u\" \"pw\"\r\n", $l->gesendet);
	}

	public function testOhneStarttlsKeineAnmeldung(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1 AUTH=PLAIN] hi']);
		$this->assertSame('tls_pflicht', $this->fehlerCode(static fn () => (new ImapZugriff($l))->anmelden(true, 'u', 'pw')));
		$this->assertSame('', $l->gesendet);
	}

	public function testPreauthVorStarttlsWirdAbgelehnt(): void {
		$l = new FakeLeitung(['* PREAUTH [CAPABILITY IMAP4rev1 STARTTLS] hi']);
		$this->assertSame('tls_pflicht', $this->fehlerCode(static fn () => (new ImapZugriff($l))->anmelden(true, 'u', 'pw')));
	}

	public function testStarttlsAbgelehnt(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1 STARTTLS] hi', 'E1 BAD no']);
		$this->assertSame('tls_pflicht', $this->fehlerCode(static fn () => (new ImapZugriff($l))->anmelden(true, 'u', 'pw')));
		$this->assertFalse($l->tls);
	}

	public function testAuthenticatePlainWennLoginGesperrt(): void {
		$l = new FakeLeitung(['* OK [CAPABILITY IMAP4rev1 LOGINDISABLED AUTH=PLAIN] hi', '+ ', 'E1 OK [CAPABILITY IMAP4rev1] ok']);
		(new ImapZugriff($l))->anmelden(false, 'u', 'pw');
		$this->assertSame("E1 AUTHENTICATE PLAIN\r\n" . base64_encode("\0u\0pw") . "\r\n", $l->gesendet);
	}

	public function testBegruessungBye(): void {
		$l = new FakeLeitung(['* BYE too many connections']);
		$this->assertSame('verbindung', $this->fehlerCode(static fn () => (new ImapZugriff($l))->anmelden(false, 'u', 'pw')));
	}

	public function testWaehleLiestUidvalidity(): void {
		[$z, $l] = $this->angemeldet(['* FLAGS (\\Seen)', '* 3 EXISTS', '* OK [UIDVALIDITY 1702466133] UIDs valid', '* OK [UIDNEXT 9] Predicted', 'E2 OK [READ-WRITE] Select completed.']);
		$this->assertSame(1702466133, $z->waehle('Rechnungen/Eingänge'));
		$this->assertSame("E2 SELECT \"Rechnungen/Eing&AOQ-nge\"\r\n", $l->gesendet);
	}

	public function testWaehleOrdnerFehlt(): void {
		[$z] = $this->angemeldet(['E2 NO [NONEXISTENT] Mailbox doesn\'t exist: X']);
		$this->assertSame('ordner_fehlt', $this->fehlerCode(static fn () => $z->waehle('X')));
	}

	public function testUidsAbFiltertDieImmerGelieferteHoechsteUid(): void {
		[$z, $l] = $this->angemeldet(['* SEARCH 7', 'E2 OK', '* SEARCH 9 12 10', 'E3 OK']);
		$this->assertSame([], $z->uidsAb(8));
		$this->assertSame([9, 10, 12], $z->uidsAb(9));
		$this->assertSame("E2 UID SEARCH UID 8:*\r\nE3 UID SEARCH UID 9:*\r\n", $l->gesendet);
	}

	/** Sicherheit-2 Nr. 46: Server liefert 100.000 UIDs durcheinander → nur die kleinsten MAX_UIDS bleiben. */
	public function testRiesigeSearchAntwortWirdGekappt(): void {
		$uids = range(100000, 1);
		[$z] = $this->angemeldet(['* SEARCH ' . implode(' ', $uids), 'E2 OK']);
		$aus = $z->uidsAb(1);
		$this->assertCount(ImapZugriff::MAX_UIDS, $aus);
		$this->assertSame(range(1, ImapZugriff::MAX_UIDS), $aus);
	}

	public function testGroessenInBeliebigerReihenfolgeUndMitFremdenFetches(): void {
		[$z, $l] = $this->angemeldet([
			'* 1 FETCH (UID 7 RFC822.SIZE 1234)',
			'* 2 FETCH (FLAGS (\\Seen $ERechnung))',
			'* 3 FETCH (RFC822.SIZE 99 UID 9)',
			'* 4 FETCH (UID 99 RFC822.SIZE 5)',
			'E2 OK Fetch completed.',
		]);
		$this->assertSame([7 => 1234, 9 => 99], $z->groessen([7, 9]));
		$this->assertSame("E2 UID FETCH 7,9 (RFC822.SIZE)\r\n", $l->gesendet);
	}

	public function testHolenLiestLiteralMitKlammernUndZeilenumbruechen(): void {
		$mail = "Subject: (x) {3}\r\n\r\nInhalt mit ) und \"\r\n";
		[$z, $l] = $this->angemeldet([
			'* 1 FETCH (UID 7 BODY[] {' . strlen($mail) . '}',
			$mail . ' FLAGS (\\Recent))',
			'E2 OK Fetch completed.',
		]);
		$this->assertSame($mail, $z->holen(7, 1000));
		$this->assertSame("E2 UID FETCH 7 (BODY.PEEK[])\r\n", $l->gesendet);
	}

	public function testHolenUeberDerGrenzeVerwirftUndBleibtImTakt(): void {
		$gross = str_repeat('x', 500);
		[$z, $l] = $this->angemeldet([
			'* 1 FETCH (UID 7 BODY[] {500}',
			$gross . ')',
			'E2 OK Fetch completed.',
			'* SEARCH 8',
			'E3 OK',
		]);
		$this->assertNull($z->holen(7, 100));
		$this->assertSame([8], $z->uidsAb(8));
		$this->assertSame(0, $l->rest());
	}

	/** Ein Literal über 64 MB wird nicht mehr verworfen (gelesen), die Verbindung wird beendet. */
	public function testRiesigesLiteralBeendetDieVerbindung(): void {
		[$z, $l] = $this->angemeldet([
			'* 1 FETCH (UID 7 BODY[] {67108865}',
			'x)',
			'E2 OK Fetch completed.',
		]);
		$this->assertSame('verbindung', $this->fehlerCode(static fn () => $z->holen(7, 100)));
		$this->assertTrue($l->zu, 'Verbindung geschlossen');
		$this->assertSame('verbindung', $this->fehlerCode(static fn () => $z->uidsAb(1)));
	}

	public function testKopfMitHeaderFieldsSchluessel(): void {
		$kopf = "Message-ID: <a@b>\r\nSubject: Rechnung\r\n\r\n";
		[$z] = $this->angemeldet([
			'* 5 FETCH (UID 12 BODY[HEADER.FIELDS (MESSAGE-ID FROM SUBJECT DATE)] {' . strlen($kopf) . '}',
			$kopf . ')',
			'E2 OK',
		]);
		$this->assertSame($kopf, $z->kopf(12));
	}

	public function testOrdnerListeMitLiteralNilUndNoselect(): void {
		[$z] = $this->angemeldet([
			'* LIST (\\HasNoChildren) "/" INBOX',
			'* LIST (\\Noselect \\HasChildren) "/" "Archiv"',
			'* LIST (\\HasNoChildren) "/" "Archiv/2026"',
			'* LIST () NIL {7}',
			'Spezial',
			'* LIST (\\HasNoChildren \\Drafts) "/" "Entw&APw-rfe"',
			'* LIST (\\NonExistent) "/" "Weg"',
			'E2 OK List completed.',
		]);
		$this->assertSame(['INBOX', 'Archiv/2026', 'Spezial', 'Entwürfe'], $z->ordnerListe());
	}

	public function testVerschiebenUndMarkierenMitRueckfall(): void {
		[$z, $l] = $this->angemeldet(['E2 OK Move done', 'E3 NO [CANNOT] keywords not allowed', 'E4 OK']);
		$z->verschieben(7, 'Erledigt');
		$z->markieren(8);
		$this->assertSame("E2 UID MOVE 7 \"Erledigt\"\r\nE3 UID STORE 8 +FLAGS.SILENT (\\Seen \$ERechnung)\r\nE4 UID STORE 8 +FLAGS.SILENT (\\Seen)\r\n", $l->gesendet);
		$this->assertStringNotContainsString('Deleted', $l->gesendet);
		$this->assertStringNotContainsString('EXPUNGE', $l->gesendet);
	}

	public function testOhneMoveKeinVerschieben(): void {
		[$z, $l] = $this->angemeldet([], 'IMAP4rev1');
		$this->assertFalse($z->kannVerschieben());
		$this->assertSame('ordner_fehlt', $this->fehlerCode(static fn () => $z->verschieben(7, 'Erledigt')));
		$this->assertSame('', $l->gesendet);
	}

	public function testVerschiebenZielFehlt(): void {
		[$z] = $this->angemeldet(['E2 NO [TRYCREATE] Mailbox doesn\'t exist']);
		$this->assertSame('ordner_fehlt', $this->fehlerCode(static fn () => $z->verschieben(7, 'Weg')));
	}

	public function testByeMittenImBefehl(): void {
		[$z] = $this->angemeldet(['* BYE Server shutting down']);
		$this->assertSame('verbindung', $this->fehlerCode(static fn () => $z->uidsAb(1)));
	}

	public function testUnerwarteteFortsetzung(): void {
		[$z] = $this->angemeldet(['+ huh']);
		$this->assertSame('verbindung', $this->fehlerCode(static fn () => $z->uidsAb(1)));
	}

	public function testAbmeldenSchliesstEinmal(): void {
		[$z, $l] = $this->angemeldet(['* BYE Logging out', 'E2 OK Logout completed.']);
		$z->abmelden();
		$z->abmelden();
		$this->assertTrue($l->zu);
		$this->assertSame("E2 LOGOUT\r\n", $l->gesendet);
	}

	public function testAbmeldenNachAbbruchWirftNicht(): void {
		[$z, $l] = $this->angemeldet([]);
		$z->abmelden();
		$this->assertTrue($l->zu);
	}

	public function testOrdnernamenModifiedUtf7(): void {
		$this->assertSame('Entw&APw-rfe', ImapZugriff::ordnerKodieren('Entwürfe'));
		$this->assertSame('A&-B', ImapZugriff::ordnerKodieren('A&B'));
		$this->assertSame('&ZeVnLIqe-', ImapZugriff::ordnerKodieren('日本語'));
		foreach (['Entwürfe', 'A&B', 'Rechnungen/2026/März', '日本語', 'INBOX'] as $name) {
			$this->assertSame($name, ImapZugriff::ordnerDekodieren(ImapZugriff::ordnerKodieren($name)));
		}
	}
}
