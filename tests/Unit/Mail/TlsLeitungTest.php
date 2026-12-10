<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Mail\MailFehler;
use OCA\ERechnung\Mail\TlsLeitung;
use PHPUnit\Framework\TestCase;

/** Gegen einen lokalen TCP-Server ohne TLS (sofortTls = false). */
class TlsLeitungTest extends TestCase {
	/** @var resource|null */
	private $server = null;

	protected function tearDown(): void {
		if (is_resource($this->server)) {
			fclose($this->server);
		}
	}

	private function port(): int {
		$s = stream_socket_server('tcp://127.0.0.1:0', $nr, $text);
		self::assertIsResource($s);
		$this->server = $s;
		$name = (string)stream_socket_get_name($s, false);
		return (int)substr($name, (int)strrpos($name, ':') + 1);
	}

	/** Ein Server, der nichts sendet, hält die Verbindung nur bis zur Gesamtfrist fest (nicht 60 s je Lesen). */
	public function testGesamtfristBegrenztLesen(): void {
		$geoeffnet = microtime(true);
		$l = TlsLeitung::oeffne('127.0.0.1', $this->port(), 'localhost', false, null, 1.0);
		$start = microtime(true);
		try {
			$l->zeile(100);
			self::fail('Keine Ausnahme');
		} catch (MailFehler $e) {
			self::assertSame('verbindung', $e->fehler);
		}
		self::assertLessThan(5.0, microtime(true) - $start);
		// Nach Ablauf der Frist ist die Verbindung zu. Bis sicher nach dem Fristende warten: Unter Last kann das Lesen
		// schon vor dem Fristende abbrechen (Gesamtprüfung 10.12.: feste 100 ms reichten dann nicht).
		while (microtime(true) - $geoeffnet < 1.1) {
			usleep(20000);
		}
		$this->expectException(MailFehler::class);
		$l->schreibe("x\r\n");
	}

	/** Passwörter laufen durch schreibe(): nie in Stacktraces. */
	public function testSchreibeIstSensibel(): void {
		$p = (new \ReflectionMethod(TlsLeitung::class, 'schreibe'))->getParameters()[0];
		self::assertNotEmpty($p->getAttributes(\SensitiveParameter::class));
	}
}
