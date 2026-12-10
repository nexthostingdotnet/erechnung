<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Db\MailMapper;
use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Mail\Postfaecher;
use OCA\ERechnung\Mail\ZielPruefung;
use OCA\ERechnung\Service\EingabeFehler;
use OCP\IConfig;
use OCP\Security\ICrypto;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Eingaben für Postfächer: streng geprüft, Passwort nur verschlüsselt, nie in der Antwort. */
class PostfaecherTest extends TestCase {
	private MailMapper $mails;

	private function dienst(bool $lokal = false): Postfaecher {
		$pm = $this->createMock(PostfachMapper::class);
		$pm->method('insert')->willReturnCallback(static function (Postfach $p): Postfach {
			$p->setId(7);
			return $p;
		});
		$pm->method('update')->willReturnArgument(0);
		$this->mails = $this->createMock(MailMapper::class);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $s): string => 'enc(' . strrev($s) . ')');
		$c = $this->createMock(IConfig::class);
		$c->method('getSystemValueBool')->willReturn($lokal);
		$v = $this->createMock(IRemoteHostValidator::class);
		$v->method('isValid')->willReturn(true);
		return new Postfaecher($pm, $this->mails, $crypto, new ZielPruefung($v, $c));
	}

	/** @return array<string, mixed> */
	private static function gut(array $anders = []): array {
		return array_merge([
			'name' => 'Rechnungseingang',
			'host' => 'imap.example.com',
			'port' => 993,
			'tls' => 'ssl',
			'benutzer' => 'rechnung@firma.example',
			'passwort' => 'Geheim-123',
			'ordner' => 'INBOX',
			'nach_abruf' => 'verschieben',
			'ziel_ordner' => 'Erledigt',
			'eml_ablegen' => true,
			'aktiv' => true,
		], $anders);
	}

	public function testAnlegen(): void {
		$pf = $this->dienst()->anlegen(3, self::gut(['port' => '143', 'tls' => 'starttls', 'eml_ablegen' => 'false']));
		$this->assertSame(3, $pf->getAblageId());
		$this->assertSame(143, $pf->getPort());
		$this->assertSame('starttls', $pf->getTls());
		$this->assertSame('enc(321-mieheG)', $pf->getPasswortEnc());
		$this->assertSame(0, $pf->getEmlAblegen());
		$json = (string)json_encode($pf->jsonSerialize());
		$this->assertStringNotContainsString('Geheim', $json);
		$this->assertStringNotContainsString('enc(', $json);
		$this->assertTrue($pf->jsonSerialize()['passwort_gesetzt']);
	}

	public function testNameStandardUndGelesenOhneZiel(): void {
		$pf = $this->dienst()->anlegen(3, self::gut(['name' => '', 'nach_abruf' => 'gelesen', 'ziel_ordner' => 'egal']));
		$this->assertSame('rechnung@firma.example@imap.example.com', $pf->getName());
		$this->assertNull($pf->getZielOrdner());
	}

	/** @return array<string, array{array<string, mixed>, string}> */
	public static function falsch(): array {
		return [
			'host leer' => [['host' => ''], 'host'],
			'host mit Port' => [['host' => 'imap.example.com:993'], 'host'],
			'host loopback' => [['host' => '127.0.0.1'], 'host'],
			'host link-local' => [['host' => '[fe80::1]'], 'host'],
			'host metadaten' => [['host' => '169.254.169.254'], 'host'],
			'port 0' => [['port' => 0], 'port'],
			'port zu gross' => [['port' => 65536], 'port'],
			'port text' => [['port' => '99x'], 'port'],
			'tls aus' => [['tls' => 'none'], 'tls'],
			'tls fehlt' => [['tls' => null], 'tls'],
			'benutzer leer' => [['benutzer' => ' '], 'benutzer'],
			'benutzer mit Zeilenumbruch' => [['benutzer' => "a\r\nb"], 'benutzer'],
			'passwort fehlt' => [['passwort' => ''], 'passwort'],
			'passwort NUL' => [['passwort' => "a\0b"], 'passwort'],
			// Sicherheit-2 Nr. 43: Zeilenumbruch am Ende oder mittendrin (IMAP-Befehl einschleusen)
			'passwort mit CRLF' => [['passwort' => "geheim\r\nA1 DELETE INBOX"], 'passwort'],
			'passwort mit LF am Ende' => [['passwort' => "geheim\n"], 'passwort'],
			'port mit LF am Ende' => [['port' => "993\n"], 'port'],
			// Sicherheit-2 Nr. 46: kein Portscan über den Abruf, keine Sonderbereiche
			'port smtp' => [['port' => 25], 'port'],
			'port ssh' => [['port' => '22'], 'port'],
			'host doku-netz' => [['host' => '192.0.2.10'], 'host'],
			'host benchmark-netz' => [['host' => '198.18.0.1'], 'host'],
			'host v6 doku' => [['host' => '[2001:db8::1]'], 'host'],
			'passwort Liste' => [['passwort' => ['x']], 'passwort'],
			'nach_abruf falsch' => [['nach_abruf' => 'loeschen'], 'nach_abruf'],
			'ziel fehlt' => [['ziel_ordner' => ''], 'ziel_ordner'],
			'ziel gleich ordner' => [['ziel_ordner' => 'inbox'], 'ziel_ordner'],
			'eml kein bool' => [['eml_ablegen' => 'ja'], 'eml_ablegen'],
			'aktiv kein bool' => [['aktiv' => 2], 'aktiv'],
			'name zu lang' => [['name' => str_repeat('x', 201)], 'name'],
			'ordner Steuerzeichen' => [['ordner' => "IN\x00BOX"], 'ordner'],
		];
	}

	/** @param array<string, mixed> $anders */
	#[DataProvider('falsch')]
	public function testFalscheEingaben(array $anders, string $feld): void {
		try {
			$this->dienst()->anlegen(3, self::gut($anders));
			$this->fail('angenommen');
		} catch (EingabeFehler $e) {
			$this->assertSame($feld, $e->feld);
		}
	}

	public function testLokalNurMitAllowLocalRemoteServers(): void {
		$pf = $this->dienst(true)->anlegen(3, self::gut(['host' => 'localhost']));
		$this->assertSame('localhost', $pf->getHost());
	}

	public function testAendernPasswortLeerBleibt(): void {
		$d = $this->dienst();
		$pf = $d->anlegen(3, self::gut());
		$pf->setLetzteUid(40);
		$pf->setUidvalidity(5);
		$pf = $d->aendern($pf, self::gut(['passwort' => '', 'name' => 'Neu', 'nach_abruf' => 'gelesen']));
		$this->assertSame('enc(321-mieheG)', $pf->getPasswortEnc());
		$this->assertSame('Neu', $pf->getName());
		$this->assertSame(40, $pf->getLetzteUid());
	}

	public function testAnderesKontoBrauchtNeuesPasswort(): void {
		$d = $this->dienst();
		$pf = $d->anlegen(3, self::gut());
		foreach ([['host' => 'imap.boese.example'], ['port' => 143], ['benutzer' => 'chef@firma.example']] as $anders) {
			try {
				$d->aendern($pf, self::gut(['passwort' => ''] + $anders));
				$this->fail('gespeichertes Passwort an anderes Ziel');
			} catch (EingabeFehler $e) {
				$this->assertSame('passwort', $e->feld);
			}
		}
	}

	public function testAndererOrdnerBeginntVonVorn(): void {
		$d = $this->dienst();
		$pf = $d->anlegen(3, self::gut());
		$pf->setLetzteUid(40);
		$pf->setUidvalidity(5);
		$pf->setFehlerZaehler(4);
		$pf = $d->aendern($pf, self::gut(['ordner' => 'Rechnungen', 'passwort' => '']));
		$this->assertSame(0, $pf->getLetzteUid());
		$this->assertNull($pf->getUidvalidity());
		$this->assertSame(4, $pf->getFehlerZaehler());
		$pf = $d->aendern($pf, self::gut(['ordner' => 'Rechnungen', 'passwort' => 'neu']));
		$this->assertSame(0, $pf->getFehlerZaehler());
		$this->assertSame('enc(uen)', $pf->getPasswortEnc());
	}

	public function testLoeschenBehaeltVerarbeiteteMails(): void {
		$d = $this->dienst();
		$pf = $d->anlegen(3, self::gut());
		$this->mails->expects($this->once())->method('loescheOhneBeleg')->with(7);
		$d->loeschen($pf);
	}
}
