<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Verlauf;
use OCA\ERechnung\Db\VerlaufMapper;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\VerlaufAnker;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IConfig;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Sicherheit-3, Rest von Nr. 18: Das Kettenende wird automatisch außerhalb der Datenbank aufgehoben (App-Daten). Wer
 * danach nur die Datenbank ändert, fällt bei der nächsten Prüfung auf.
 *
 * Sicherheit-5 Nr. 114a: Zeilen sind signiert, eine fehlende oder unlesbare Datei ist ein Fehler, sobald die Kette
 * „anker_angelegt“ enthält.
 */
class VerlaufAnkerTest extends TestCase {
	/** @var list<Verlauf> */
	private array $zeilen = [];
	private ?string $inhalt = null;
	private bool $gelesenUeberStrom = false;
	private bool $appDataKaputt = false;
	/** @var list<array{string, array<string, mixed>}> */
	private array $meldungen = [];
	private VerlaufService $verlauf;
	private VerlaufAnker $anker;
	private Ablage $ablage;

	protected function setUp(): void {
		parent::setUp();
		$m = $this->createMock(VerlaufMapper::class);
		$m->method('letzteKette')->willReturnCallback(fn (): string => $this->zeilen === [] ? VerlaufMapper::START : end($this->zeilen)->getKette());
		$m->method('insert')->willReturnCallback(function (Verlauf $v): Verlauf {
			$v->setId(count($this->zeilen) === 0 ? 1 : end($this->zeilen)->getId() + 1);
			$this->zeilen[] = $v;
			return $v;
		});
		$m->method('block')->willReturnCallback(fn (int $ablage, int $nach): array => array_values(array_filter($this->zeilen, static fn (Verlauf $v): bool => $v->getId() > $nach)));
		$m->method('hatAktion')->willReturnCallback(fn (int $ablage, string $aktion): bool => array_filter($this->zeilen, static fn (Verlauf $v): bool => $v->getAktion() === $aktion) !== []);
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(1765400000);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('geheim');
		$this->verlauf = new VerlaufService($m, $zeit, $this->createMock(ILockingProvider::class), $config);

		$datei = $this->createMock(ISimpleFile::class);
		$datei->method('getContent')->willReturnCallback(fn (): string => (string)$this->inhalt);
		$datei->method('getSize')->willReturnCallback(fn (): int => strlen((string)$this->inhalt));
		$datei->method('read')->willReturnCallback(function () {
			$h = fopen('php://temp/maxmemory:0', 'w+b');
			fwrite($h, (string)$this->inhalt);
			rewind($h);
			$this->gelesenUeberStrom = true;
			return $h;
		});
		$datei->method('putContent')->willReturnCallback(function (string $s): void {
			$this->inhalt = $s;
		});
		$ordner = $this->createMock(ISimpleFolder::class);
		$ordner->method('fileExists')->willReturnCallback(fn (string $n): bool => $n === VerlaufAnker::dateiname(3) && $this->inhalt !== null);
		$ordner->method('getFile')->willReturn($datei);
		$ordner->method('newFile')->willReturnCallback(function (string $n) use ($datei): ISimpleFile {
			$this->inhalt = '';
			return $datei;
		});
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturnCallback(function () use ($ordner): ISimpleFolder {
			if ($this->appDataKaputt) {
				throw new \RuntimeException('Speicher nicht erreichbar');
			}
			return $ordner;
		});
		$appData->method('newFolder')->willReturn($ordner);
		$this->ablage = new Ablage();
		$this->ablage->setId(3);
		$this->ablage->setName('Firma');
		$ablagen = $this->createMock(AblageMapper::class);
		$ablagen->method('alle')->willReturn([$this->ablage]);
		$melder = $this->createMock(Melder::class);
		$melder->method('anAdmins')->willReturnCallback(function (string $b, array $d): void {
			$this->meldungen[] = [$b, $d];
		});
		$this->anker = new VerlaufAnker($this->verlauf, $ablagen, $appData, $melder, $zeit, $this->createMock(LoggerInterface::class), $config);
	}

	private function eintraege(int $n): void {
		for ($i = 0; $i < $n; $i++) {
			$this->verlauf->schreibe(3, null, 'lea', $i === 0 && $this->zeilen === [] ? 'ablage_angelegt' : 'status', null, 'x' . $i);
		}
	}

	/** @return array<int, string> */
	private function staende(): array {
		return $this->anker->lesen($this->ablage)['staende'];
	}

	public function testStandWirdAufgehobenUndGelesen(): void {
		$this->eintraege(3);
		self::assertSame(0, $this->anker->alle());
		self::assertNotNull($this->inhalt);
		self::assertSame(VerlaufAnker::AKTION_ANGELEGT, $this->zeilen[3]->getAktion(), 'erst in die Kette, dann die Datei');
		self::assertSame([4 => $this->zeilen[3]->getKette()], $this->staende());
		$this->eintraege(2);
		self::assertSame(0, $this->anker->alle());
		self::assertCount(2, $this->staende());
		self::assertSame(1, count(array_filter($this->zeilen, static fn (Verlauf $v): bool => $v->getAktion() === VerlaufAnker::AKTION_ANGELEGT)), 'nur einmal');
		self::assertSame([], $this->meldungen);
	}

	/** Angriff: Einträge am Ende per Datenbank gelöscht. */
	public function testAbschneidenFaelltAuf(): void {
		$this->eintraege(4);
		$this->anker->alle();
		array_pop($this->zeilen);
		self::assertSame(1, $this->anker->alle());
		self::assertSame('verlauf_kette', $this->meldungen[0][0] ?? null);
		self::assertSame('anker', $this->anker->pruefe($this->ablage)['grund']);
		self::assertStringNotContainsString('Prüfung: in Ordnung', $this->anker->standText($this->ablage));
	}

	/** Angriff: ganzen Verlauf der Ablage gelöscht. */
	public function testGanzGeloeschtFaelltAuf(): void {
		$this->eintraege(2);
		$this->anker->alle();
		$this->zeilen = [];
		self::assertSame(1, $this->anker->alle());
		self::assertSame('leer', $this->anker->pruefe($this->ablage)['grund']);
	}

	/** Angriff: Kette mit eigenen Werten neu aufgebaut (hier sogar mit dem richtigen Schlüssel). */
	public function testAustauschFaelltAuf(): void {
		$this->eintraege(3);
		$this->anker->alle();
		$this->zeilen = [];
		$this->verlauf->schreibe(3, null, 'lea', 'ablage_angelegt', null, 'x0');
		$this->verlauf->schreibe(3, null, 'lea', 'status', null, 'anders');
		$this->verlauf->schreibe(3, null, 'lea', 'status', null, 'x2');
		$this->verlauf->schreibe(3, null, null, VerlaufAnker::AKTION_ANGELEGT, null, null, 'nachgemacht');
		$vorher = (string)$this->inhalt;
		self::assertSame(1, $this->anker->alle());
		self::assertSame($vorher, (string)$this->inhalt, 'bei Abweichung wird nichts angehängt');
	}

	/**
	 * Sicherheit-5 Nr. 114a, Angriff: Kette am Ende gekürzt und die Anker-Datei entfernt. Früher hieß das „in Ordnung“
	 * und der nächste Wochenlauf verankerte die gekürzte Kette neu.
	 */
	public function testFehlendeDateiIstFehlerUndWirdNichtNeuVerankert(): void {
		$this->eintraege(4);
		$this->anker->alle();
		$this->eintraege(2);
		$this->anker->alle();
		array_pop($this->zeilen);
		$this->inhalt = null;
		self::assertSame('anker_fehlt', $this->anker->pruefe($this->ablage)['grund']);
		self::assertSame(1, $this->anker->alle());
		self::assertSame(['verlauf_kette', ['ablage' => 3, 'grund' => 'anker_fehlt']], $this->meldungen[0]);
		self::assertNull($this->inhalt, 'keine neue Datei mit der gekürzten Kette');
		self::assertStringContainsString('fehlt', $this->anker->standText($this->ablage));
	}

	/** Sicherheit-5 Nr. 114a: Sind die App-Daten nicht lesbar, gilt das nicht als „in Ordnung“. */
	public function testUnlesbareDateiIstFehler(): void {
		$this->eintraege(2);
		$this->anker->alle();
		$this->appDataKaputt = true;
		self::assertSame('anker_fehlt', $this->anker->pruefe($this->ablage)['grund']);
		self::assertSame(1, $this->anker->alle());
	}

	/** Vor dem ersten Aufheben (neue Ablage) ist eine fehlende Datei kein Fehler. */
	public function testNeueAblageOhneDateiIstInOrdnung(): void {
		$this->eintraege(2);
		self::assertNull($this->anker->pruefe($this->ablage)['grund']);
	}

	/**
	 * Sicherheit-5 Nr. 114a, Angriff: Wer die Datei schreiben kann, hängt einen erfundenen Stand an (oder kopiert die
	 * Zeilen einer anderen Ablage). Ohne den Schlüssel aus dem secret passt die Signatur nicht: „anker_datei“.
	 */
	public function testGefaelschteZeileFaelltAuf(): void {
		$this->eintraege(2);
		$this->anker->alle();
		$k = (string)$this->verlauf->pruefe(3)['ende'];
		$echt = (string)$this->inhalt;
		$this->inhalt = $echt . '2026-12-10T00:00:00Z 3 ' . $k . ' s1:' . str_repeat('A', 43) . "\n";
		self::assertSame('anker_datei', $this->anker->pruefe($this->ablage)['grund']);
		self::assertSame(1, $this->anker->alle());
		$fremd = '2026-12-10T00:00:00Z 3 ' . $k . ' ' . $this->anker->signatur(4, '2026-12-10T00:00:00Z', 3, $k);
		$this->inhalt = $echt . $fremd . "\n";
		self::assertSame('anker_datei', $this->anker->pruefe($this->ablage)['grund'], 'Zeile einer anderen Ablage');
		$this->inhalt = $echt;
		self::assertNull($this->anker->pruefe($this->ablage)['grund']);
	}

	/** Unsignierte Zeilen (altes Format) und Unsinn zählen nicht und fallen beim Fortschreiben weg. */
	public function testUnsinnszeilenWerdenIgnoriert(): void {
		$this->eintraege(1);
		$this->anker->alle();
		$k = VerlaufService::V2 . str_repeat('A', 43);
		$this->inhalt = "# Kopf\nx 5 $k\nx 6 kaputt\n\n" . (string)$this->inhalt;
		self::assertNull($this->anker->pruefe($this->ablage)['grund']);
		self::assertCount(1, $this->staende());
		$this->anker->alle();
		self::assertStringNotContainsString('kaputt', (string)$this->inhalt);
	}

	/** Verlorene Datei: Nur ein Admin per occ legt sie neu an, das steht im Verlauf. Bei gebrochener Kette nicht. */
	public function testNeuVerankernNachVerlust(): void {
		$this->eintraege(3);
		$this->anker->alle();
		$this->inhalt = null;
		self::assertSame('anker_fehlt', $this->anker->pruefe($this->ablage)['grund']);
		$r = $this->anker->neuVerankern($this->ablage, 'Datenverzeichnis aus Sicherung ohne App-Daten');
		self::assertNull($r['grund']);
		self::assertSame(VerlaufAnker::AKTION_NEU, end($this->zeilen)->getAktion());
		self::assertNull($this->anker->pruefe($this->ablage)['grund']);
		$this->zeilen[1]->setNeu('verändert');
		self::assertSame('kette', $this->anker->neuVerankern($this->ablage, 'Versuch über gebrochene Kette')['grund']);
	}

	/**
	 * Sicherheit-4 Nr. 100a: Die Datei liegt in den App-Daten (für Nutzer nicht erreichbar). Wäre sie trotzdem riesig,
	 * wird nur ihr Ende gelesen und beim Fortschreiben auf MAX_ZEILEN gekürzt.
	 */
	public function testRiesigeDateiWirdNurAmEndeGelesen(): void {
		$this->eintraege(2);
		$this->anker->alle();
		$echt = (string)$this->inhalt;
		// 48 MB Müll vor den echten Zeilen
		$this->inhalt = str_repeat("Müll ohne Sinn\n", 3 * 1048576) . $echt;
		$start = memory_get_usage();
		memory_reset_peak_usage();
		self::assertSame(0, $this->anker->alle());
		self::assertLessThan(4 * 1048576, memory_get_peak_usage() - $start, 'Speicher');
		self::assertTrue($this->gelesenUeberStrom);
		self::assertLessThan(VerlaufAnker::MAX_LESEN, strlen((string)$this->inhalt), 'beim Fortschreiben gekürzt');
		self::assertStringNotContainsString('Müll', (string)$this->inhalt);
		self::assertSame(3, substr_count((string)$this->inhalt, "\n"), 'Kopfzeile und die beiden echten Stände');
	}

	public function testHoechstensMaxZeilen(): void {
		$this->eintraege(1);
		$this->anker->alle();
		$r = $this->verlauf->pruefe(3);
		$z = '2026-01-01T00:00:00Z ' . $r['geprueft'] . ' ' . $r['ende'];
		$this->inhalt = str_repeat($z . ' ' . $this->anker->signatur(3, '2026-01-01T00:00:00Z', $r['geprueft'], $r['ende']) . "\n", VerlaufAnker::MAX_ZEILEN + 50);
		$this->anker->alle();
		self::assertSame(VerlaufAnker::MAX_ZEILEN + 1, substr_count((string)$this->inhalt, "\n"), 'Kopfzeile und MAX_ZEILEN Stände');
	}
}
