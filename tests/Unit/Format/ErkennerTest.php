<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Format;

use OCA\ERechnung\Format\Erkenner;
use OCA\ERechnung\Format\Profil;
use OCA\ERechnung\Modell\Betrag;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ErkennerTest extends TestCase {
	public function testSchnellOhneParser(): void {
		$e = new Erkenner();
		$ubl = (string)file_get_contents(dirname(__DIR__, 2) . '/daten/ubl-einfach.xml');
		self::assertSame('xrechnung-ubl', $e->schnell($ubl)?->format());
		$cii = (string)file_get_contents(dirname(__DIR__, 2) . '/daten/cii-einfach.xml');
		self::assertSame('facturx-cii', $e->schnell($cii)?->format());
		self::assertNull($e->schnell('<html><body>Rechnung</body></html>'));
		self::assertNull($e->schnell(''));
	}

	/** @return array<string, array{string, ?string, bool, string}> */
	public static function profile(): array {
		return [
			'XRechnung 3' => ['cii', 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0', false, 'xrechnung'],
			'XRechnung Extension' => ['ubl', 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0', false, 'xrechnung-extension'],
			'Peppol' => ['ubl', 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0', false, 'peppol'],
			'Factur-X EN16931' => ['cii', 'urn:cen.eu:en16931:2017', false, 'facturx-en16931'],
			'EN16931 UBL' => ['ubl', 'urn:cen.eu:en16931:2017', false, 'en16931'],
			'Factur-X Basic' => ['cii', 'urn:cen.eu:en16931:2017#compliant#urn:factur-x.eu:1p0:basic', false, 'facturx-basic'],
			'Factur-X Extended' => ['cii', 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended', false, 'facturx-extended'],
			'Minimum' => ['cii', 'urn:factur-x.eu:1p0:minimum', false, 'facturx-minimum'],
			'Basic WL' => ['cii', 'urn:factur-x.eu:1p0:basicwl', false, 'facturx-basicwl'],
			'ohne Kennung' => ['ubl', null, false, 'en16931'],
		];
	}

	#[DataProvider('profile')]
	public function testProfil(string $syntax, ?string $kennung, bool $gs, string $profil): void {
		self::assertSame($profil, Profil::bestimme($syntax, $gs, $kennung)->profil);
	}

	public function testBetrag(): void {
		self::assertSame(1234500, Betrag::lies('123.45'));
		self::assertSame(-50000, Betrag::lies('-5'));
		self::assertNull(Betrag::lies('1,5'));
		self::assertNull(Betrag::lies('abc'));
		self::assertNull(Betrag::lies('1e9'));
		self::assertSame('123.45', Betrag::zweiStellen(1234500));
		self::assertSame(1235000, Betrag::runde2(1234950));
	}
}
