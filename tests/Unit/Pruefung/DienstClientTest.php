<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pruefung;

use OCA\ERechnung\Lizenz\Speicher;
use OCA\ERechnung\Pruefung\DienstClient;
use OCA\ERechnung\Service\Einstellungen;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;

class DienstClientTest extends TestCase {
	/**
	 * Sicherheit-2 Nr. 40: Ohne eingebauten öffentlichen Schlüssel gilt kein Bericht (sicher geschlossen), auch ein
	 * korrekt signierter nicht. Mit dem Schlüssel gilt er, ein fremder Schlüssel oder ein veränderter Body nicht.
	 */
	public function testBerichtSignaturOhneEingebautenSchluesselNie(): void {
		$paar = sodium_crypto_sign_keypair();
		$body = '{"gueltig":true}';
		$sig = sodium_crypto_sign_detached("nh-pruefdienst-bericht-v1\n2026a\n" . $body, sodium_crypto_sign_secretkey($paar));
		$kopf = '2026a.' . rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');
		$pk = base64_encode(sodium_crypto_sign_publickey($paar));
		// Ein zufälliges Schlüsselpaar des Tests ist nie eingebaut: Fremde Signaturen gelten nicht
		self::assertFalse(DienstClient::signaturGueltig($kopf, $body, Einstellungen::PRUEFDIENST_SCHLUESSEL));
		self::assertFalse(DienstClient::signaturGueltig($kopf, $body, []));
		self::assertTrue(DienstClient::signaturGueltig($kopf, $body, ['2026a' => $pk]));
		self::assertFalse(DienstClient::signaturGueltig($kopf, $body . ' ', ['2026a' => $pk]));
		self::assertFalse(DienstClient::signaturGueltig($kopf, $body, ['2026a' => base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()))]));
		self::assertFalse(DienstClient::signaturGueltig($kopf . "\n", $body, ['2026a' => $pk]));
	}

	public function testNurHttpsAusserLokal(): void {
		self::assertSame(['url' => 'https://pruefung.nexthosting.net', 'lokal' => false], DienstClient::ziel('https://pruefung.nexthosting.net/'));
		self::assertSame(['url' => 'http://127.0.0.1:8099', 'lokal' => true], DienstClient::ziel('http://127.0.0.1:8099'));
		self::assertSame(['url' => 'http://localhost:8099', 'lokal' => true], DienstClient::ziel('http://localhost:8099'));
		self::assertTrue(DienstClient::ziel('http://[::1]:8099')['lokal'] ?? false);
		self::assertFalse(DienstClient::ziel('https://intern.example')['lokal'] ?? true, 'https-Ziel ohne lokale Adressen');
		foreach (['http://pruefung.nexthosting.net', 'http://10.0.0.5', 'ftp://localhost', 'https://a:b@x.example', 'pruefung.nexthosting.net', '', 'http://localhost.example.com'] as $falsch) {
			self::assertNull(DienstClient::ziel($falsch), $falsch);
		}
	}

	/** @param string|resource $body */
	private function client(string $url, $body, ?array &$optionen = null): DienstClient {
		$antwort = $this->createMock(IResponse::class);
		$antwort->method('getStatusCode')->willReturn(200);
		$antwort->method('getBody')->willReturn($body);
		$c = $this->createMock(IClient::class);
		$c->method('post')->willReturnCallback(function (string $u, array $o) use ($antwort, &$optionen): IResponse {
			$optionen = $o;
			return $antwort;
		});
		$c->method('get')->willReturn($antwort);
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($c);
		$e = $this->createMock(Einstellungen::class);
		$e->method('pruefdienstUrl')->willReturn($url);
		$e->method('pruefdienstSchluessel')->willReturn([]);
		$s = $this->createMock(Speicher::class);
		$s->method('schluessel')->willReturn('k');
		$s->method('instanz')->willReturn('i');
		return new DienstClient($http, $e, $s, $this->createMock(IAppManager::class));
	}

	public function testHttpZielWirdNichtAngefragt(): void {
		$r = $this->client('http://pruefung.example', '{}')->pruefe('<r/>');
		self::assertSame('url_ungueltig', $r['fehler'] ?? null);
	}

	public function testGrosseAntwortWirdAbgebrochen(): void {
		$f = fopen('php://memory', 'w+');
		self::assertIsResource($f);
		fwrite($f, str_repeat('x', DienstClient::MAX_ANTWORT + 1));
		rewind($f);
		$r = $this->client('https://pruefung.example', $f, $o)->pruefe('<r/>');
		self::assertSame('antwort_zu_gross', $r['fehler'] ?? null);
		self::assertTrue($o['stream'] ?? false, 'Antwort wird gestreamt, nicht ganz geladen');
		self::assertFalse($o['nextcloud']['allow_local_address'] ?? true);
		self::assertFalse($o['allow_redirects'] ?? true, 'Sicherheit-6 Nr. 148: keiner Umleitung folgen');
		self::assertFalse(is_resource($f), 'Stream geschlossen');
		self::assertNull($this->client('https://pruefung.example', str_repeat('x', DienstClient::MAX_ANTWORT + 1))->stand());
	}

	public function testKleineAntwortWirdGelesen(): void {
		$f = fopen('php://memory', 'w+');
		self::assertIsResource($f);
		fwrite($f, '{"regeln":"2026-12"}');
		rewind($f);
		self::assertSame(['regeln' => '2026-12'], $this->client('http://127.0.0.1:8099', $f)->stand());
	}
}
