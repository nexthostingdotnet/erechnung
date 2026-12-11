<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pruefung;

use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\Bericht;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Pruefung\BerichtService;
use OCA\ERechnung\Tests\Unit\Leser\RechnungsLeserTest;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheit-6 Nr. 134: Prüfbericht und Status hingen an der Datei-ID. Wer den Inhalt unter derselben ID überschreibt,
 * bekam den alten Bericht „gültig“ zum neuen Inhalt angezeigt. Jetzt vergleicht die Anzeige den XML-Hash.
 */
class BerichtVeraltetTest extends TestCase {
	private function service(): BerichtService {
		$args = [];
		foreach ((new \ReflectionClass(BerichtService::class))->getConstructor()?->getParameters() ?? [] as $p) {
			$typ = (string)$p->getType();
			$args[] = $typ === RechnungsLeser::class ? RechnungsLeserTest::leser() : $this->createMock($typ);
		}
		return new BerichtService(...$args);
	}

	private function datei(string $inhalt): File {
		$d = $this->createMock(File::class);
		$d->method('getSize')->willReturn(strlen($inhalt));
		$d->method('getContent')->willReturn($inhalt);
		return $d;
	}

	public function testAktuellerXmlHash(): void {
		$xml = (string)file_get_contents(__DIR__ . '/../../daten/ubl-einfach.xml');
		$b = new Beleg();
		$b->setSha256Datei(hash('sha256', $xml));
		$b->setSha256Xml('xml-hash-vom-eingang');
		$s = $this->service();
		self::assertSame('xml-hash-vom-eingang', $s->aktuellerXmlHash($this->datei($xml), $b), 'Datei unverändert: Wert vom Eingang');
		$neu = $xml . "\n<!-- anders -->";
		self::assertSame(hash('sha256', $neu), $s->aktuellerXmlHash($this->datei($neu), $b), 'Datei verändert: neu berechnet');
		self::assertNull($s->aktuellerXmlHash($this->datei('%PDF-1.7 ohne Anhang'), null), 'nicht lesbar');
	}

	public function testAnzeigeVeraltet(): void {
		$bericht = new Bericht();
		$bericht->setXmlSha256(hash('sha256', 'a'));
		self::assertFalse($bericht->alsAnzeige(hash('sha256', 'a'))['veraltet']);
		self::assertTrue($bericht->alsAnzeige(hash('sha256', 'b'))['veraltet']);
		self::assertTrue($bericht->alsAnzeige(null)['veraltet'], 'Inhalt nicht lesbar: lieber veraltet');
	}
}
