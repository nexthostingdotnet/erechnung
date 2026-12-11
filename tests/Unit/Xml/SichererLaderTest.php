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

	/** Sicherheit-6 Nr. 124: libxml prüft doppelte Attributnamen quadratisch; der Vorlauf lehnt vorher ab. */
	public function testFuenfzigtausendAttributeSchnellAbgelehnt(): void {
		$attribute = '';
		for ($k = 0; $k < 50000; $k++) {
			$attribute .= ' a' . $k . '=""';
		}
		$xml = '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><a' . $attribute . '/></Invoice>';
		$start = hrtime(true);
		try {
			$this->lader->lade($xml);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('zu_viele_elemente', $e->grund);
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
	}

	public function testAttributGrenzeGenau(): void {
		$tag = static fn (int $n): string => '<r' . implode('', array_map(static fn (int $k): string => ' a' . $k . '="1"', range(1, $n))) . '/>';
		self::assertNotNull($this->lader->lade($tag(SichererLader::MAX_ATTRIBUTE))->documentElement);
		$this->expectExceptionObject(new XmlFehler('zu_viele_elemente'));
		$this->lader->lade($tag(SichererLader::MAX_ATTRIBUTE + 1));
	}

	public function testZuLangesStartTagAbgelehnt(): void {
		$this->expectExceptionObject(new XmlFehler('zu_viele_elemente'));
		$this->lader->lade('<r a="' . str_repeat('x', SichererLader::MAX_TAG) . '"/>');
	}

	/** „=“ und „>“ in Attributwerten, Kommentaren, CDATA und PIs zählen nicht; lange Inhalte zwischen Tags auch nicht. */
	public function testVorlaufBeachtetAnfuehrungszeichenKommentareCdataUndPi(): void {
		$viele = str_repeat(' a=b >', 1000);
		$xml = '<?xml version="1.0" encoding="UTF-8"?><?pi' . $viele . '?><r x="' . str_repeat('=>', 300) . '" y=\'' . str_repeat('="', 300) . '\'>'
			. '<!--' . $viele . '--><![CDATA[' . $viele . ']]>' . str_repeat('x', 100000) . '<k>' . $viele . '</k></r>';
		$doc = $this->lader->lade($xml);
		self::assertSame('r', $doc->documentElement?->nodeName);
	}

	/** Sicherheit-7 Nr. 156: kaputtes Markup darf nie an libxml gehen (es parst danach weiter, quadratisch). */
	public function testUnbekanntesAusrufezeichenKonstruktSchnellAbgelehnt(): void {
		$attribute = '';
		for ($k = 0; $k < 200000; $k++) {
			$attribute .= ' a' . $k . '=""';
		}
		$start = hrtime(true);
		foreach (['<r><!x <a' . $attribute . '/></r>', '<r><? <a' . $attribute . '/></r>'] as $xml) {
			try {
				$this->lader->lade($xml);
				self::fail('Keine Ausnahme');
			} catch (XmlFehler $e) {
				self::assertSame('ungueltig', $e->grund);
			}
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
	}

	/** Sicherheit-7 Nr. 156a: Nicht-ASCII-PI-Ziel versteckt ein Tag mit sehr vielen Attributen. */
	public function testPiMitNichtAsciiZielSchnellAbgelehnt(): void {
		$attribute = '';
		for ($k = 0; $k < 200000; $k++) {
			$attribute .= ' a' . $k . '=""';
		}
		$start = hrtime(true);
		foreach (["<r><?\xC2\xA0 <a" . $attribute . '/> ?></r>', "<r><?\xC3\x97 <a" . $attribute . '/> ?></r>'] as $xml) {
			try {
				$this->lader->lade($xml);
				self::fail('Keine Ausnahme');
			} catch (XmlFehler $e) {
				self::assertSame('ungueltig', $e->grund);
			}
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
	}

	/** Sicherheit-7 Nr. 161: Millionen ungültiger Verweise werden vor libxml abgelehnt. */
	public function testVieleUngueltigeVerweiseSchnellAbgelehnt(): void {
		$start = hrtime(true);
		try {
			$this->lader->lade('<r>' . str_repeat('&x;', 3000000) . '</r>');
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('ungueltig', $e->grund);
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
	}

	/** Sicherheit-7 Nr. 156b: ein Tag mit vielen Attributen hinter einem 10-MB-Kommentar. */
	public function testRiesenkommentarSchnellAbgelehnt(): void {
		$attribute = '';
		for ($k = 0; $k < 200000; $k++) {
			$attribute .= ' a' . $k . '=""';
		}
		$xml = '<r><!--' . str_repeat('x', 10 * 1024 * 1024) . ' <a' . $attribute . '/> --></r>';
		$start = hrtime(true);
		try {
			$this->lader->lade($xml);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('zu_viele_elemente', $e->grund);
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
	}

	/** „]]>“ in Attributwerten und in CDATA bleibt erlaubt, viele CDATA-Abschnitte bleiben schnell. */
	public function testCdataEndeAusserhalbDesTextesErlaubt(): void {
		$doc = $this->lader->lade('<r a="]]>"><![CDATA[x]]><![CDATA[y]]>z</r>');
		self::assertSame('xyz', $doc->documentElement?->textContent);
		$start = hrtime(true);
		$this->lader->lade('<r>' . str_repeat('<a>t</a><![CDATA[c]]>', 100000) . '</r>');
		self::assertLessThan(2.0, (hrtime(true) - $start) / 1e9, 'Vorlauf nicht linear');
	}

	/** Sicherheit-7 Nr. 156c: langer Name vor vielen „=“ darf den Vorlauf nicht quadratisch machen. */
	public function testVieleGleichheitszeichenNachLangemNamenSchnell(): void {
		$tag = '<a ' . str_repeat('x', 15800) . str_repeat('=', 200) . '>';
		$start = hrtime(true);
		try {
			SichererLader::vorlauf('<r>' . str_repeat($tag, 100) . '</r>');
		} catch (XmlFehler) {
			// Ablehnung oder Durchlauf sind beide in Ordnung, es geht um die Zeit
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Vorlauf nicht linear');
		// xmlns wird weiter erkannt, auch mit Leerraum um das „=“
		$ns = '';
		for ($k = 0; $k <= SichererLader::MAX_NAMENSRAEUME; $k++) {
			$ns .= ' xmlns:p' . $k . ' = "urn:x' . $k . '"';
		}
		$halb = strpos($ns, ' xmlns', intdiv(strlen($ns), 2));
		self::assertIsInt($halb);
		try {
			SichererLader::vorlauf('<r' . substr($ns, 0, $halb) . '><s' . substr($ns, $halb) . '/></r>');
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('zu_viele_elemente', $e->grund);
		}
	}

	/** Sicherheit-7 Nr. 162: lange Deklaration mit fremder Kodierung wird auch ohne PCRE-JIT abgelehnt. */
	public function testLangeDeklarationOhneJitAbgelehnt(): void {
		$jit = ini_get('pcre.jit');
		ini_set('pcre.jit', '0');
		try {
			$faelle = [
				'<?xml version="1.0" encoding="UTF-7"' . str_repeat(' ', 1048400) . '?><r/>',
				'<?xml version="1.0" encoding="UTF-8"' . str_repeat(' ', 2000) . '?><r/>',
				'<?xml version="1.0" encoding="UTF-8"<r/>',
				'<?xml version="1.0" encoding="UTF-7"?><r/>',
			];
			$start = hrtime(true);
			foreach ($faelle as $xml) {
				try {
					$this->lader->lade($xml);
					self::fail('Keine Ausnahme');
				} catch (XmlFehler $e) {
					self::assertSame('kodierung', $e->grund);
				}
			}
			self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
		} finally {
			ini_set('pcre.jit', (string)$jit);
		}
	}

	/** Sicherheit-7 Nr. 163: doppelte BOM bzw. UTF-16-BOM mit U+FEFF darf keine ungeprüfte Deklaration einschleusen. */
	public function testDoppelteBomAbgelehnt(): void {
		$utf7 = '<?xml version="1.0" encoding="UTF-7"?>+ADw-r/+AD4-';
		$latin = '<?xml version="1.0" encoding="ISO-8859-1"?><r>' . "\xE4" . '</r>';
		$faelle = [
			"\xEF\xBB\xBF\xEF\xBB\xBF" . $utf7,
			"\xEF\xBB\xBF\xEF\xBB\xBF\xEF\xBB\xBF" . $utf7,
			"\xEF\xBB\xBF\xEF\xBB\xBF" . $latin,
			"\xFF\xFE" . mb_convert_encoding("\u{FEFF}" . $utf7, 'UTF-16LE', 'UTF-8'),
			"\xFE\xFF" . mb_convert_encoding("\u{FEFF}" . $utf7, 'UTF-16BE', 'UTF-8'),
		];
		foreach ($faelle as $nr => $xml) {
			try {
				$this->lader->lade($xml);
				self::fail('Keine Ausnahme bei Fall ' . $nr);
			} catch (XmlFehler $e) {
				self::assertSame('kodierung', $e->grund, 'Fall ' . $nr);
			}
		}
	}

	/** Gültige Deklarationen laufen weiter durch, auch mit einfachen Anführungszeichen und Leerraum. */
	public function testGueltigeDeklarationen(): void {
		foreach ([
			"<?xml version='1.0' encoding='utf-8'?><r>a</r>",
			"<?xml version=\"1.0\"\n  encoding = \"UTF-8\" standalone=\"yes\"?>\n<r>a</r>",
			'<?xml version="1.0"?><r>a</r>',
			"\xEF\xBB\xBF<?xml version=\"1.0\" encoding=\"UTF-8\"?><r>a</r>",
		] as $xml) {
			self::assertSame('a', $this->lader->lade($xml)->documentElement?->textContent);
		}
	}

	/** Gültige Verweise in Text und Attributen laufen durch. */
	public function testGueltigeVerweiseErlaubt(): void {
		$doc = $this->lader->lade('<r a="&amp;&lt;&#65;&#x42;">&gt;&quot;&apos;&#228;&#xE4;</r>');
		self::assertSame('>"\'' . "\u{e4}\u{e4}", $doc->documentElement?->textContent);
		self::assertSame('&<AB', $doc->documentElement?->getAttribute('a'));
	}

	/** Sicherheit-7 Nr. 156: viele Ebenen mit je vielen Namensraum-Angaben, sonst innerhalb aller Grenzen. */
	public function testVieleNamensraeumeSchnellAbgelehnt(): void {
		$ns = '';
		for ($k = 0; $k < 199; $k++) {
			$ns .= ' xmlns:p' . $k . '="urn:x' . $k . '"';
		}
		$xml = str_repeat('<e' . $ns . '>', 250) . '<x p1:a="1" p2:b="2"/>' . str_repeat('</e>', 250);
		$start = hrtime(true);
		try {
			$this->lader->lade($xml);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame('zu_viele_elemente', $e->grund);
		}
		self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9, 'Ablehnung dauert zu lange');
	}

	/** @return array<string, array{string, string}> */
	public static function kaputtesMarkup(): array {
		return [
			'< im Attributwert' => ['<r a="<b"/>', 'ungueltig'],
			'< im Tag' => ['<r <a/>', 'ungueltig'],
			'offener Kommentar' => ['<r><!-- x</r>', 'ungueltig'],
			'offenes CDATA' => ['<r><![CDATA[ x</r>', 'ungueltig'],
			'offene PI' => ['<r><?pi x</r>', 'ungueltig'],
			'PI ohne Namen' => ['<r><? x ?></r>', 'ungueltig'],
			'< mit Leerzeichen' => ['<r>a < b</r>', 'ungueltig'],
			'offenes Tag' => ['<r><a x="1"', 'ungueltig'],
			'offener Attributwert' => ['<r a="1/>', 'ungueltig'],
			'PI-Ziel geschütztes Leerzeichen' => ["<r><?\xC2\xA0 x ?></r>", 'ungueltig'],
			'PI-Ziel Nicht-ASCII' => ["<r><?\xC3\x97 x ?></r>", 'ungueltig'],
			'< in PI' => ['<r><?pi <a/> ?></r>', 'ungueltig'],
			'-- im Kommentar' => ['<r><!-- a -- b --></r>', 'ungueltig'],
			'Steuerzeichen' => ["<r>a\x01b</r>", 'ungueltig'],
			'U+FFFF' => ["<r>a\xEF\xBF\xBFb</r>", 'ungueltig'],
			'unbekannter Verweis im Text' => ['<r>&x;</r>', 'ungueltig'],
			'offener Verweis im Text' => ['<r>R&D</r>', 'ungueltig'],
			'unbekannter Verweis im Attribut' => ['<r a="&x;"/>', 'ungueltig'],
			'Verweis nach dem letzten Tag' => ['<r/>&x;', 'ungueltig'],
			'Kommentar zu lang' => ['<r><!--' . str_repeat('x', SichererLader::MAX_KOMMENTAR) . '--></r>', 'zu_viele_elemente'],
			'PI zu lang' => ['<r><?pi ' . str_repeat('x', SichererLader::MAX_KOMMENTAR) . '?></r>', 'zu_viele_elemente'],
			'CDATA zu lang' => ['<r><![CDATA[' . str_repeat('x', SichererLader::MAX_CDATA) . ']]></r>', 'zu_viele_elemente'],
			']]> im Text' => ['<r>a]]>b</r>', 'ungueltig'],
			'&#0;' => ['<r>&#0;</r>', 'ungueltig'],
			'&#xD800; im Attribut' => ['<r a="&#xD800;"/>', 'ungueltig'],
			'&#x110000;' => ['<r>&#x110000;</r>', 'ungueltig'],
			'zu tief' => [str_repeat('<a>', SichererLader::MAX_TIEFE + 1) . str_repeat('</a>', SichererLader::MAX_TIEFE + 1), 'zu_viele_elemente'],
		];
	}

	#[DataProvider('kaputtesMarkup')]
	public function testKaputtesMarkupVorDemParsenAbgelehnt(string $xml, string $grund): void {
		try {
			SichererLader::vorlauf($xml);
			self::fail('Keine Ausnahme');
		} catch (XmlFehler $e) {
			self::assertSame($grund, $e->grund);
		}
	}

	public function testGrenzenGenauErlaubt(): void {
		$tief = str_repeat('<a>', SichererLader::MAX_TIEFE) . str_repeat('</a>', SichererLader::MAX_TIEFE);
		self::assertNotNull($this->lader->lade($tief)->documentElement);
		$ns = '';
		for ($k = 0; $k < SichererLader::MAX_NAMENSRAEUME; $k++) {
			$ns .= ' xmlns:p' . $k . '="urn:x' . $k . '"';
		}
		// 256 Namensraum-Angaben verteilt auf zwei Tags (je Tag höchstens MAX_ATTRIBUTE)
		$halb = intdiv(strlen($ns), 2);
		$schnitt = strpos($ns, ' xmlns', $halb);
		self::assertIsInt($schnitt);
		$xml = '<r' . substr($ns, 0, $schnitt) . '><s' . substr($ns, $schnitt) . ' a = \'x\' /></r>';
		self::assertNotNull($this->lader->lade($xml)->documentElement);
	}

	/** Echte Rechnungen aus den Testdaten laufen weiter durch. */
	public function testBeispielrechnungenWerdenGeladen(): void {
		foreach (['cii-einfach.xml', 'ubl-einfach.xml'] as $datei) {
			$doc = $this->lader->lade((string)file_get_contents(__DIR__ . '/../../daten/' . $datei));
			self::assertNotNull($doc->documentElement, $datei);
		}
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
