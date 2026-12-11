<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\BackgroundJob;

use OCA\ERechnung\BackgroundJob\EingangNachlaufJob;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Notification\Melder;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Storage\IStorage;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Sicherheit-6 Nr. 124: Eine Datei, an der die Verarbeitung jedes Mal stirbt, nahm der Nachlauf alle 15 Minuten
 * wieder (ein Kern dauerhaft belegt, alle folgenden Dateien blieben liegen). Jetzt: nach zwei Abbrüchen nach
 * „Nicht erkannt“ und eine Meldung an die Admins.
 */
class EingangNachlaufJobTest extends TestCase {
	/** @var array<string, string> */
	private array $werte = [];
	/** @var list<int> */
	private array $verarbeitet = [];
	/** @var list<int> */
	private array $abgebrochen = [];
	/** @var list<array{string, array<string, mixed>}> */
	private array $meldungen = [];
	/** Datei-ID, an der die Verarbeitung „stirbt“ (hier: wirft) */
	private int $gift = 0;
	/** @var list<File> */
	private array $dateien = [];

	private function datei(int $id, IStorage $speicher): File {
		$d = $this->createMock(File::class);
		$d->method('getId')->willReturn($id);
		$d->method('getStorage')->willReturn($speicher);
		return $d;
	}

	private function job(): EingangNachlaufJob {
		$speicher = $this->createMock(IStorage::class);
		$speicher->method('getId')->willReturn('home::chef');
		$speicher->method('instanceOfStorage')->willReturn(false);
		$this->dateien = [$this->datei(11, $speicher), $this->datei(12, $speicher)];
		$eingang = $this->createMock(Folder::class);
		$eingang->method('getStorage')->willReturn($speicher);
		$eingang->method('getDirectoryListing')->willReturnCallback(fn (): array => $this->dateien);
		$ordner = $this->createMock(Ordner::class);
		$ordner->method('eingang')->willReturn($eingang);

		$a = new Ablage();
		$a->setId(4);
		$ablagen = $this->createMock(AblageMapper::class);
		$ablagen->method('alle')->willReturn([$a]);

		$v = $this->createMock(Verarbeitung::class);
		$v->method('verarbeite')->willReturnCallback(function (Ablage $a, File $d) {
			if ($d->getId() === $this->gift) {
				throw new \RuntimeException('Speicher erschöpft');
			}
			$this->verarbeitet[] = $d->getId();
			return null;
		});
		$v->method('abgebrochen')->willReturnCallback(function (Ablage $a, File $d): void {
			$this->abgebrochen[] = $d->getId();
			$this->dateien = array_values(array_filter($this->dateien, static fn (File $x): bool => $x !== $d));
		});

		$lizenz = $this->createMock(Lizenz::class);
		$lizenz->method('hat')->willReturn(true);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $k, string $d = ''): string => $this->werte[$k] ?? $d);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $k, string $v): bool {
			$this->werte[$k] = $v;
			return true;
		});
		$config->method('deleteKey')->willReturnCallback(function (string $app, string $k): void {
			unset($this->werte[$k]);
		});

		$melder = $this->createMock(Melder::class);
		$melder->method('anAdmins')->willReturnCallback(function (string $b, array $d): void {
			$this->meldungen[] = [$b, $d];
		});

		return new EingangNachlaufJob($this->createMock(ITimeFactory::class), $ablagen, $ordner, $v, $lizenz, new NullLogger(), $config, $melder);
	}

	private static function lauf(EingangNachlaufJob $j): void {
		(new \ReflectionMethod($j, 'run'))->invoke($j, null);
	}

	public function testGiftdateiNachZweiAbbruechenNachNichtErkannt(): void {
		$this->gift = 11;
		$j = $this->job();
		self::lauf($j);
		self::assertSame([], $this->abgebrochen);
		self::assertSame([], $this->meldungen, 'ein Abbruch: noch keine Meldung');
		self::lauf($j);
		self::assertSame([], $this->abgebrochen, 'zweiter Versuch');
		self::lauf($j);
		self::assertSame([11], $this->abgebrochen, 'nach zwei Abbrüchen verschoben, ohne neuen Versuch');
		self::assertSame([['datei_abgebrochen', ['ablage' => 4, 'datei' => 11]]], $this->meldungen);
		self::assertSame([12, 12, 12], $this->verarbeitet, 'die übrigen Dateien kommen in jedem Lauf dran');
		self::assertSame([], $this->werte, 'keine Merker übrig');
	}

	public function testErfolgLoeschtDenMerker(): void {
		$j = $this->job();
		self::lauf($j);
		self::lauf($j);
		self::assertSame([11, 12, 11, 12], $this->verarbeitet);
		self::assertSame([], $this->werte);
		self::assertSame([], $this->abgebrochen);
	}

	public function testMerkerVerschwundenerDateienWerdenWeggeraeumt(): void {
		$this->werte[EingangNachlaufJob::MERKER . '4'] = '{"99":1}';
		self::lauf($this->job());
		self::assertSame([], $this->werte);
	}
}
