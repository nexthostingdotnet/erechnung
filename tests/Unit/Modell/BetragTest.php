<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Modell;

use OCA\ERechnung\Modell\Betrag;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BetragTest extends TestCase {
	/** 15 Stellen vor dem Komma passen in Zehntausendsteln nicht in eine ganze Zahl (früher TypeError, HTTP 500). */
	public function testRiesigeBetraegeSindUngueltig(): void {
		self::assertNull(Betrag::lies('999999999999999.99'));
		self::assertNull(Betrag::lies('-100000000000000'));
		self::assertSame(999999999999999999, Betrag::lies('99999999999999.9999'));
	}

	/** @return array<string, array{string, ?string}> */
	public static function eingaben(): array {
		return [
			'deutsch' => ['1.234,56', '1234.56'],
			'englisch' => ['1,234.56', '1234.56'],
			'Punkt' => ['1234.50', '1234.50'],
			'Komma' => ['238,5', '238.50'],
			'ganz' => ['238', '238.00'],
			'mit Währung' => ['1 234,56 €', '1234.56'],
			'Tausender ohne Cent' => ['1.234', '1234.00'],
			'Millionen' => ['1.234.567,89', '1234567.89'],
			'Gutschrift' => ['-20,00', '-20.00'],
			'gemischt' => ['1.234.56', null],
			'zu viele Stellen' => ['1,2345', null],
			'Text' => ['N-1', null],
			'leer' => ['', null],
		];
	}

	#[DataProvider('eingaben')]
	public function testAusEingabe(string $text, ?string $soll): void {
		self::assertSame($soll, Betrag::zweiStellen(Betrag::ausEingabe($text)));
	}
}
