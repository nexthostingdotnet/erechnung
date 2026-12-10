<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * Sicherheit-2 Nr. 43: In PHP passt „$“ auch vor einem abschließenden Zeilenumbruch. „2026-01-01\n“ ging so durch
 * jede Datumsprüfung. Jede Prüfung „^…$“ auf ganze Eingaben braucht den Modifikator D.
 */
class RegexAnkerTest extends TestCase {
	/** Antwortzeilen eines IMAP-Servers enden mit CRLF; dort ist „$“ vor dem Zeilenumbruch gewollt. */
	private const AUSNAHMEN = [
		'/^\* SEARCH\b(.*)$/i',
		'/^\* CAPABILITY (.*)$/i',
		'/^\S+ (OK|NO|BAD)\b ?(.*)$/is',
	];

	public function testDatumMitZeilenumbruchFaelltDurch(): void {
		self::assertSame(1, preg_match('/^\d{4}-\d{2}-\d{2}$/', "2026-01-01\n"), 'ohne D: Lücke');
		self::assertSame(0, preg_match('/^\d{4}-\d{2}-\d{2}$/D', "2026-01-01\n"), 'mit D: zu');
	}

	public function testAlleGanzePruefungenMitD(): void {
		$lib = dirname(__DIR__, 3) . '/lib';
		$ohne = [];
		$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($it as $f) {
			/** @var \SplFileInfo $f */
			if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'Lizenz' . DIRECTORY_SEPARATOR) || str_contains($f->getPathname(), '/Lizenz/')) {
				continue;
			}
			$code = (string)file_get_contents($f->getPathname());
			preg_match_all("~'(/\\^(?:[^'\\\\]|\\\\.)*\\$/([a-zA-Z]*))'~", $code, $m, PREG_SET_ORDER);
			foreach ($m as [, $muster, $flags]) {
				if (!str_contains($flags, 'D') && !str_contains($flags, 'm') && !in_array($muster, self::AUSNAHMEN, true)) {
					$ohne[] = basename($f->getPathname()) . ': ' . $muster;
				}
			}
		}
		self::assertSame([], $ohne);
	}
}
