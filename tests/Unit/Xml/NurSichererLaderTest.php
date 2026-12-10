<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Xml;

use PHPUnit\Framework\TestCase;

/**
 * Außerhalb von lib/Xml/SichererLader.php darf kein Code XML parsen. So kann niemand später aus Versehen einen
 * ungeschützten Parser einbauen.
 */
class NurSichererLaderTest extends TestCase {
	private const VERBOTEN = [
		'/->loadXML\s*\(/i',
		'/->load\s*\(\s*\$/i',
		'/->loadHTML/i',
		'/simplexml_load/i',
		'/new\s+\\\\?SimpleXMLElement/i',
		'/new\s+\\\\?XMLReader/i',
		'/XMLReader::/i',
		'/xml_parser_create/i',
		'/->xinclude\s*\(/i',
		'/libxml_disable_entity_loader/i',
		'/LIBXML_NOENT/',
		'/LIBXML_DTDLOAD/',
		'/LIBXML_DTDATTR/',
		'/LIBXML_XINCLUDE/',
		'/LIBXML_PARSEHUGE/',
	];

	public function testKeinParserAusserhalbDesLaders(): void {
		$basis = dirname(__DIR__, 3) . '/lib';
		$funde = [];
		$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($basis, \FilesystemIterator::SKIP_DOTS));
		/** @var \SplFileInfo $datei */
		foreach ($it as $datei) {
			if ($datei->getExtension() !== 'php') {
				continue;
			}
			$pfad = str_replace('\\', '/', $datei->getPathname());
			if (str_ends_with($pfad, '/lib/Xml/SichererLader.php')) {
				continue;
			}
			$code = (string)file_get_contents($pfad);
			foreach (self::VERBOTEN as $muster) {
				if (preg_match($muster, $code) === 1) {
					$funde[] = substr($pfad, strlen($basis)) . ' ' . $muster;
				}
			}
		}
		self::assertSame([], $funde, 'XML-Parser außerhalb von SichererLader');
	}

	public function testLaderSelbstNutztKeineGefaehrlichenSchalter(): void {
		$code = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Xml/SichererLader.php');
		foreach (['LIBXML_NOENT', 'LIBXML_DTDLOAD', 'LIBXML_DTDATTR', 'LIBXML_XINCLUDE', 'LIBXML_PARSEHUGE', 'xinclude'] as $w) {
			self::assertStringNotContainsString($w, $code);
		}
		self::assertStringContainsString('LIBXML_NONET', $code);
	}
}
