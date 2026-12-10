<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Mail\MailFehler;
use OCA\ERechnung\Mail\ZielPruefung;
use OCP\IConfig;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\TestCase;

/** SSRF-Schutz des Mail-Abrufs: keine Ziele im eigenen Netz, außer allow_local_remote_servers. */
class ZielPruefungTest extends TestCase {
	private function pruefung(bool $lokal, bool $validator = true): ZielPruefung {
		$c = $this->createMock(IConfig::class);
		$c->method('getSystemValueBool')->willReturnCallback(static fn (string $k, bool $d): bool => $k === 'allow_local_remote_servers' ? $lokal : $d);
		$v = $this->createMock(IRemoteHostValidator::class);
		$v->method('isValid')->willReturn($validator);
		return new ZielPruefung($v, $c);
	}

	public function testNormalform(): void {
		$this->assertSame('imap.example.com', ZielPruefung::normalform(' IMAP.Example.COM. '));
		$this->assertSame('::1', ZielPruefung::normalform('[::1]'));
		$this->assertSame('192.0.2.7', ZielPruefung::normalform('192.0.2.7'));
		$this->assertSame('xn--mller-kva.de', ZielPruefung::normalform('müller.de'));
		foreach (['', 'bad host', 'a..b', '-x.de', 'x-.de', 'a/b', 'imap.example.com:993', '127.1', '2130706433', 'user@host', str_repeat('a', 64) . '.de'] as $falsch) {
			$this->assertNull(ZielPruefung::normalform($falsch), $falsch);
		}
	}

	public function testOeffentlich(): void {
		foreach (['8.8.8.8', '192.0.3.1', '2001:4860:4860::8888'] as $ip) {
			$this->assertTrue(ZielPruefung::oeffentlich($ip), $ip);
		}
		foreach (['127.0.0.1', '127.8.8.8', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '255.255.255.255',
			'::1', '::', 'fe80::1', 'fc00::1', 'fd12::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::7f00:1'] as $ip) {
			$this->assertFalse(ZielPruefung::oeffentlich($ip), $ip);
		}
	}

	/** Sicherheit-2 Nr. 46: Sonderbereiche, die PHPs Filter allein nicht abdeckt. */
	public function testSonderbereicheGesperrt(): void {
		foreach (['192.0.0.8', '192.0.2.1', '192.88.99.1', '198.18.0.1', '198.19.255.255', '198.51.100.7', '203.0.113.9',
			'100::1', '2001:2::1', '2001:10::1', '2001:20::1', '2001:db8::1', '3fff::1', '5f00::1', '::ffff:198.18.0.1'] as $ip) {
			$this->assertFalse(ZielPruefung::oeffentlich($ip), $ip);
		}
		foreach (['198.20.0.1', '192.0.3.1', '203.0.114.1', '2001:4860:4860::8888'] as $ip) {
			$this->assertTrue(ZielPruefung::oeffentlich($ip), $ip);
		}
	}

	/** 6to4 (2002::/16) und Teredo (2001::/32) tragen eine IPv4-Adresse, die ebenso geprüft wird. */
	public function testSechsZuVierUndTeredo(): void {
		foreach (['2002:7f00:1::1', '2002:0a00:0001::1', '2002:a9fe:a9fe::1', '2001:0:4136:e378:8000:63bf:80ff:fffe', '2001:0:0a00:0001:8000:63bf:f7f7:f7f7'] as $ip) {
			$this->assertFalse(ZielPruefung::oeffentlich($ip), $ip);
		}
		// Öffentliche IPv4 eingebettet (8.8.8.8 bzw. Client 10.0.0.1 invertiert = f5ff:fffe)
		$this->assertTrue(ZielPruefung::oeffentlich('2002:0808:0808::1'));
		$this->assertTrue(ZielPruefung::oeffentlich('2001:0:4136:e378:8000:63bf:f7f7:f7f7'));
		$this->assertFalse(ZielPruefung::oeffentlich('2001:0:4136:e378:8000:63bf:f5ff:fffe'));
	}

	public function testErlaubtBeimSpeichern(): void {
		$p = $this->pruefung(false);
		$this->assertTrue($p->erlaubt('imap.example.com'));
		$this->assertTrue($p->erlaubt('8.8.8.8'));
		$this->assertFalse($p->erlaubt('127.0.0.1'));
		$this->assertFalse($p->erlaubt('169.254.169.254'));
		$this->assertFalse($this->pruefung(false, false)->erlaubt('localhost'));
		$this->assertTrue($this->pruefung(true, false)->erlaubt('127.0.0.1'));
	}

	public function testAdresseLoestAufUndPrueftJedeAdresse(): void {
		$this->assertSame('8.8.8.8', $this->pruefung(false)->adresse('8.8.8.8'));
		$this->assertSame('127.0.0.1', $this->pruefung(true)->adresse('127.0.0.1'));
		foreach (['127.0.0.1', '::1', 'localhost'] as $host) {
			try {
				// Der Name „localhost“ besteht die reine Namensprüfung (Validator-Attrappe sagt ja), die Adresse nicht.
				$this->pruefung(false)->adresse($host);
				$this->fail($host . ' durchgelassen');
			} catch (MailFehler $e) {
				$this->assertSame('ziel', $e->fehler, $host);
			}
		}
		$this->assertSame('127.0.0.1', $this->pruefung(true)->adresse('localhost'));
	}

	public function testUnbekannterName(): void {
		$this->expectException(MailFehler::class);
		$this->pruefung(true)->adresse('gibt-es-nicht.invalid');
	}
}
