<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Eingang;

use OCA\ERechnung\Eingang\Ablagepfad;
use PHPUnit\Framework\TestCase;

class AblagepfadTest extends TestCase {
	private const WERTE = ['lieferant' => 'Muster GmbH', 'datum' => '2026-03-09', 'nummer' => 'RE-1', 'eingang' => 1796000000, 'endung' => 'XML'];

	public function testEnglischesMuster(): void {
		self::assertSame(['Muster GmbH', '2026-03', '2026-03-09_RE-1.xml'], Ablagepfad::teile(Ablagepfad::STANDARD, self::WERTE));
	}

	public function testAlteDeutschePlatzhalterGehenWeiter(): void {
		$alt = '{lieferant}/{jahr}-{monat}/{datum}_{nummer}.{endung}';
		self::assertTrue(Ablagepfad::gueltig($alt));
		self::assertSame(Ablagepfad::teile(Ablagepfad::STANDARD, self::WERTE), Ablagepfad::teile($alt, self::WERTE));
		self::assertSame(['Muster GmbH', '2026', '2026-03-09_RE-1.xml'], Ablagepfad::teile('{lieferant}/{year}/{datum}_{number}', self::WERTE));
	}

	public function testEingangsdatumAltUndNeu(): void {
		$a = Ablagepfad::teile('{eingang_jahr}/{eingang_monat}/{nummer}', self::WERTE);
		$b = Ablagepfad::teile('{received_year}/{received_month}/{number}', self::WERTE);
		self::assertSame($a, $b);
		self::assertSame(date('Y', 1796000000), $a[0]);
	}

	public function testNormalisiere(): void {
		self::assertSame(Ablagepfad::STANDARD, Ablagepfad::normalisiere('{lieferant}/{jahr}-{monat}/{datum}_{nummer}.{endung}'));
		self::assertSame('{supplier}/{unbekannt}', Ablagepfad::normalisiere('{supplier}/{unbekannt}'));
	}

	public function testUnbekanntesBleibtUngueltig(): void {
		self::assertFalse(Ablagepfad::gueltig('{supplier}/{kunde}'));
		self::assertFalse(Ablagepfad::gueltig('{supplier}/../x'));
		self::assertTrue(Ablagepfad::gueltig('{supplier}/{number}'));
	}
}
