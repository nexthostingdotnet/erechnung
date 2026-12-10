<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Export;

use OCA\ERechnung\Export\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase {
	public function testFormelnWerdenEntschaerft(): void {
		self::assertSame("\"'=1+1\";\"'@SUM(A1)\";\"'+x\";\"'-x\"\r\n", Csv::zeile(['=1+1', '@SUM(A1)', '+x', '-x']));
		self::assertSame("\"'\tx\"\r\n", Csv::zeile(["\tx"]));
	}

	/** Zeilenumbruch oder Leerraum vor der Formel schützt nicht mehr vor dem Schutz. */
	public function testFormelNachZeilenumbruchOderLeerraum(): void {
		self::assertSame("\"' =HYPERLINK(1)\"\r\n", Csv::zeile(["\n=HYPERLINK(1)"]));
		self::assertSame("\"' =HYPERLINK(1)\"\r\n", Csv::zeile(["\r\n=HYPERLINK(1)"]));
		self::assertSame("\"'  @x\"\r\n", Csv::zeile(['  @x']));
		self::assertSame("\"' -x\"\r\n", Csv::zeile([' -x']));
	}

	public function testNegativeBetraegeBleibenZahlen(): void {
		self::assertSame("-12.50;\"'-12.50\";-3,1\r\n", Csv::zeile(['-12.50', '-12.50', '-3,1'], [0, 2]));
		// In einer Betragsspalte bleibt alles andere geschützt
		self::assertSame("\"'-1+2\"\r\n", Csv::zeile(['-1+2'], [0]));
	}

	public function testHarmlosesUnveraendert(): void {
		self::assertSame("Firma GmbH;;a b\r\n", Csv::zeile(['Firma GmbH', null, "a\nb"]));
	}
}
