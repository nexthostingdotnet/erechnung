<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Xml;

use OCA\ERechnung\Xml\SichererLader;
use OCA\ERechnung\Xml\XmlFehler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Angriffskorpus gegen den einzigen XML-Parser der App.
 */
class SichererLaderTest extends TestCase {
	private SichererLader $lader;
	private string $geheim;

	protected function setUp(): void {
		$this->lader = new SichererLader();
		$this->geheim = tempnam(sys_get_temp_dir(), 'erech-geheim-');
		file_put_contents($this->geheim, 'GEHEIMER-INHALT-42');
	}

	protected function tearDown(): void {
		@unlink($this->geheim);
	}

	/** @return array<string, array{string, string}> */
	public static function angriffe(): array {
		$datei = '/etc/hostname';
		return [
			'XXE extern' => ['<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file://' . $datei . '">]><r>&x;</r>', 'doctype'],
			'Parameter-Entity' => ['<?xml version="1.0"?><!DOCTYPE r [<!ENTITY % p SYSTEM "http://127.0.0.1:1/x.dtd"> %p;]><r/>', 'doctype'],
			'externe DTD' => ['<?xml version="1.0"?><!DOCTYPE r SYSTEM "http://127.0.0.1:1/x.dtd"><r/>', 'doctype'],
			'Billion Laughs' => ['<?xml version="1.0"?><!DOCTYPE l [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;&b;&b;">]><l>&c;</l>', 'doctype'],
			'Doctype klein geschrieben' => ["<?xml version=\"1.0\"?>\n<!doctype r [<!ENTITY x \"y\">]><r>&x;</r>", 'doctype'],
			'nur ENTITY ohne Doctype' => ['<r><!ENTITY x "y"></r>', 'doctype'],
			'leer' => ['', 'leer'],
			'kaputt' => ['<r><a></r>', 'ungueltig'],
			'kein XML' => ['%PDF-1.7 hallo', 'ungueltig'],
			'falsche Kodierung erklärt' => ['<?xml version="1.0" encoding="ISO-8859-1"?><r>ä</r>', 'kodierung'],
		];
	}

	#[DataProvider('angriffe')]
	public function testAngriffWirdAbgelehnt(string $xml, string $grund): void {
		try {
			$this->lader->lade($xml);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame($grund, $e->grund);
		}
	}

	public function testUtf16MitDoctypeWirdErkannt(): void {
		$xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE r [<!ENTITY x SYSTEM "file://' . $this->geheim . '">]><r>&x;</r>';
		$utf16 = "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');
		$this->expectException(XmlFehler::class);
		$this->lader->lade($utf16);
	}

	public function testUtf16OhneDoctypeWirdGelesen(): void {
		$xml = '<?xml version="1.0" encoding="UTF-16"?><r>Grüße</r>';
		$doc = $this->lader->lade("\xFE\xFF" . mb_convert_encoding($xml, 'UTF-16BE', 'UTF-8'));
		self::assertSame('Grüße', $doc->documentElement?->textContent);
	}

	public function testXIncludeWirdNichtAusgefuehrt(): void {
		$xml = '<r xmlns:xi="http://www.w3.org/2001/XInclude"><xi:include href="file://' . $this->geheim . '" parse="text"/></r>';
		$doc = $this->lader->lade($xml);
		self::assertStringNotContainsString('GEHEIMER-INHALT', (string)$doc->saveXML());
	}

	public function testTiefeVerschachtelungOhneAbsturz(): void {
		$xml = str_repeat('<a>', 5000) . str_repeat('</a>', 5000);
		try {
			$doc = $this->lader->lade($xml);
			self::assertNotNull($doc->documentElement);
		} catch (XmlFehler $e) {
			self::assertContains($e->grund, ['ungueltig', 'zu_viele_elemente']);
		}
	}

	public function testZuVieleElemente(): void {
		$xml = '<r>' . str_repeat('<a/>', 200001) . '</r>';
		$this->expectExceptionObject(new XmlFehler('zu_viele_elemente'));
		$this->lader->lade($xml);
	}

	/** Kommentare sind keine Elemente: Die Grenze greift schon vor dem Parsen über die Zahl der „<“. */
	public function testZuVieleSpitzenVorDemParsen(): void {
		$xml = '<r>' . str_repeat('<!---->', SichererLader::MAX_SPITZE) . '</r>';
		$this->expectExceptionObject(new XmlFehler('zu_viele_elemente'));
		$this->lader->lade($xml);
	}

	public function testNulNachUmwandlungAbgelehnt(): void {
		foreach (["<r>a\0b</r>", "\xFF\xFE" . mb_convert_encoding("<r>a\0b</r>", 'UTF-16LE', 'UTF-8')] as $xml) {
			try {
				$this->lader->lade($xml);
				self::fail('Keine Ausnahme');
			} catch (XmlFehler $e) {
				self::assertSame('kodierung', $e->grund);
			}
		}
	}

	public function testZuGross(): void {
		$xml = '<r>' . str_repeat('x', 1024 * 1024) . '</r>';
		try {
			$this->lader->lade($xml, 1024 * 1024);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('zu_gross', $e->grund);
		}
	}

	public function testSechzigMegabyteWerdenAbgelehnt(): void {
		$xml = '<r>' . str_repeat('x', 60 * 1024 * 1024) . '</r>';
		try {
			$this->lader->lade($xml);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('zu_gross', $e->grund);
		}
	}

	public function testBomUndUtf8(): void {
		$doc = $this->lader->lade("\xEF\xBB\xBF<?xml version=\"1.0\" encoding=\"utf-8\"?><r>ok</r>");
		self::assertSame('ok', $doc->documentElement?->textContent);
	}

	public function testExterneEntityLoaderNachherZurueckgesetzt(): void {
		$this->lader->lade('<r/>');
		// Nach dem Laden darf kein eigener Loader hängen bleiben, der andere Teile von Nextcloud stört.
		$doc = new \DOMDocument();
		self::assertTrue($doc->loadXML('<x/>'));
	}
}
