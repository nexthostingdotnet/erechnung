<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Sperre;

use OCA\ERechnung\Sperre\SperrPruefer;
use OCA\ERechnung\Sperre\StorageHuelle;
use OCP\Files\Cache\ICache;
use OCP\Files\ForbiddenException;
use OCP\Files\Storage\IStorage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../stubs/wrapper_laufzeit.php';

/**
 * Speicherhülle der Sperre. Gesperrt ist Datei 7 in /Rechnungen/2026; der Ordner hat die fileid 42.
 * Sperren werden nur über die fileid nachgeschlagen, Ordner über gesperrtUnter(fileid des Ordners).
 */
class StorageHuelleTest extends TestCase {
	private SperrPruefer&MockObject $pruefer;
	private IStorage&MockObject $innen;

	protected function setUp(): void {
		$this->pruefer = $this->createMock(SperrPruefer::class);
		$this->pruefer->method('gibtSperren')->willReturn(true);
		$this->pruefer->method('gesperrt')->willReturnCallback(static fn (int $id): bool => $id === 7);
		$this->pruefer->method('gesperrtUnter')->willReturnCallback(static fn (int $id): bool => $id === 42 || $id === 1);
		$this->pruefer->method('meldung')->willReturn('gesperrt');
		$this->innen = $this->speicher(['' => 1, 'Rechnungen/2026' => 42, 'Rechnungen/2026/r1.xml' => 7, 'Frei' => 50, 'Frei/x.txt' => 51]);
	}

	/** @param array<string, int> $ids Pfad => fileid */
	private function speicher(array $ids): IStorage&MockObject {
		$cache = $this->createMock(ICache::class);
		$cache->method('getId')->willReturnCallback(static fn (string $p): int => $ids[trim($p, '/')] ?? -1);
		$s = $this->createMock(IStorage::class);
		$s->method('getCache')->willReturn($cache);
		$s->method('is_dir')->willReturnCallback(static fn (string $p): bool => isset($ids[trim($p, '/')]) && !str_contains($p, '.'));
		$s->method('file_exists')->willReturnCallback(static fn (string $p): bool => isset($ids[trim($p, '/')]));
		return $s;
	}

	private function huelle(): StorageHuelle {
		return new StorageHuelle(['storage' => $this->innen, 'pruefer' => $this->pruefer]);
	}

	private function verweigert(callable $f): void {
		try {
			$f();
			self::fail('nicht verweigert');
		} catch (ForbiddenException $e) {
			self::assertSame('gesperrt', $e->getMessage());
		}
	}

	/** H3: Ordner mit gesperrter Datei aus einem anderen Speicher hierher verschieben (z. B. in eine Freigabe). */
	public function testVerschiebenEinesOrdnersMitGesperrterDateiAusAnderemSpeicher(): void {
		$quelle = $this->speicher(['Rechnungen/2026' => 42, 'Rechnungen/2026/r1.xml' => 7]);
		$this->innen->expects(self::never())->method('moveFromStorage');
		$this->verweigert(fn () => $this->huelle()->moveFromStorage($quelle, 'Rechnungen/2026', 'Ziel/2026'));
	}

	/** M1: In einem Jail (Freigabe, Team-Ordner) hat der Ordner einen anderen Pfad, aber dieselbe fileid. */
	public function testJailPfadWirdUeberDieFileidGeprueft(): void {
		$jail = $this->speicher(['2026' => 42, '2026/r1.xml' => 7]);
		$this->innen->expects(self::never())->method('moveFromStorage');
		$this->verweigert(fn () => $this->huelle()->moveFromStorage($jail, '2026', 'Eigen/2026'));
		$innen = $this->innen;
		$this->innen = $jail;
		$jail->expects(self::never())->method('rename');
		$jail->expects(self::never())->method('rmdir');
		$this->verweigert(fn () => $this->huelle()->rename('2026', '2026-neu'));
		$this->verweigert(fn () => $this->huelle()->rmdir('2026'));
		$this->innen = $innen;
	}

	public function testGesperrteDateiAusAnderemSpeicher(): void {
		$quelle = $this->speicher(['woanders/r1.xml' => 7]);
		$this->verweigert(fn () => $this->huelle()->moveFromStorage($quelle, 'woanders/r1.xml', 'r1.xml'));
	}

	public function testOrdnerUmbenennenLoeschenVerweigert(): void {
		$this->innen->expects(self::never())->method('rename');
		$this->innen->expects(self::never())->method('rmdir');
		$this->innen->expects(self::never())->method('unlink');
		$h = $this->huelle();
		$this->verweigert(fn () => $h->rename('Rechnungen/2026', 'Rechnungen/2027'));
		$this->verweigert(fn () => $h->rmdir('Rechnungen/2026'));
		$this->verweigert(fn () => $h->unlink('Rechnungen/2026'));
		$this->verweigert(fn () => $h->unlink('Rechnungen/2026/r1.xml'));
	}

	public function testZielMitGesperrterDateiNichtUeberschreiben(): void {
		$quelle = $this->speicher(['neu' => 60]);
		$this->verweigert(fn () => $this->huelle()->moveFromStorage($quelle, 'neu', 'Rechnungen/2026'));
	}

	public function testOhneSperreDarunterGehtAllesDurch(): void {
		$quelle = $this->speicher(['Frei' => 50, 'Frei/x.txt' => 51]);
		$this->innen->expects(self::once())->method('moveFromStorage')->willReturn(true);
		$this->innen->expects(self::once())->method('rename')->willReturn(true);
		$this->innen->expects(self::once())->method('rmdir')->willReturn(true);
		$h = $this->huelle();
		self::assertTrue($h->moveFromStorage($quelle, 'Frei', 'Neu'));
		self::assertTrue($h->rename('Frei', 'Frei2'));
		self::assertTrue($h->rmdir('Frei'));
	}

	public function testOhneSperrenKeineAbfragen(): void {
		$p = $this->createMock(SperrPruefer::class);
		$p->method('gibtSperren')->willReturn(false);
		$p->expects(self::never())->method('gesperrtUnter');
		$quelle = $this->speicher(['Rechnungen/2026' => 42]);
		$this->innen->method('moveFromStorage')->willReturn(true);
		self::assertTrue((new StorageHuelle(['storage' => $this->innen, 'pruefer' => $p]))->moveFromStorage($quelle, 'Rechnungen/2026', 'x'));
	}

	public function testRechteGesperrterDatei(): void {
		$this->innen->method('getPermissions')->willReturn(31);
		$this->innen->method('isUpdatable')->willReturn(true);
		$this->innen->method('isDeletable')->willReturn(true);
		$h = $this->huelle();
		self::assertSame(31 & ~(2 | 8), $h->getPermissions('Rechnungen/2026/r1.xml'));
		self::assertFalse($h->isUpdatable('Rechnungen/2026/r1.xml'));
		self::assertFalse($h->isDeletable('Rechnungen/2026/r1.xml'));
		self::assertTrue($h->isDeletable('Frei/x.txt'));
	}
}
