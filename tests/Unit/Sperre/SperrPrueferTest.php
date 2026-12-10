<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Sperre;

use OCA\ERechnung\Db\Sperre;
use OCA\ERechnung\Db\SperreMapper;
use OCA\ERechnung\Listener\SperreListener;
use OCA\ERechnung\Sperre\SperrPruefer;
use OCA\ERechnung\Tests\Unit\Hilfe\QbAttrappe;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Exceptions\AbortedEventException;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class SperrPrueferTest extends TestCase {
	use QbAttrappe;

	private function pruefer(SperreMapper $m): SperrPruefer {
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('now')->willReturn(new \DateTimeImmutable('2026-12-10'));
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		return new SperrPruefer($m, $zeit, $l);
	}

	private static function sperre(string $bis): Sperre {
		$s = new Sperre();
		$s->setGesperrtBis($bis);
		return $s;
	}

	private static function dbFehler(?int $grund): \OCP\DB\Exception {
		return new class($grund) extends \OCP\DB\Exception {
			public function __construct(
				private ?int $grund,
			) {
				parent::__construct('db');
			}

			#[\Override]
			public function getReason(): ?int {
				return $this->grund;
			}
		};
	}

	/**
	 * Sicherheit-2 Nr. 45: Ein Datenbankfehler (Verbindung weg, Sperrwartezeit, provoziert durch Last) darf die Sperre
	 * nicht aufheben. Früher fiel jede Ausnahme offen aus; dann ließ sich eine gesperrte Rechnung löschen.
	 */
	public function testDatenbankfehlerSperrtStattOffen(): void {
		$m = $this->createMock(SperreMapper::class);
		$m->method('gibtWirksame')->willThrowException(self::dbFehler(\OCP\DB\Exception::REASON_CONNECTION_LOST));
		$m->method('mitDatei')->willThrowException(self::dbFehler(\OCP\DB\Exception::REASON_LOCK_WAIT_TIMEOUT));
		$m->method('wirksameUnter')->willThrowException(new \RuntimeException('kaputt'));
		$p = $this->pruefer($m);
		self::assertTrue($p->gibtSperren());
		self::assertTrue($p->gesperrt(42));
		self::assertTrue($p->gesperrtUnter(7));
	}

	/** Nur eine fehlende Tabelle (Installation, Entfernen) lässt die Sperre aus. */
	public function testFehlendeTabelleSperrtNichts(): void {
		$m = $this->createMock(SperreMapper::class);
		$m->method('gibtWirksame')->willThrowException(self::dbFehler(\OCP\DB\Exception::REASON_DATABASE_OBJECT_NOT_FOUND));
		$m->expects(self::never())->method('mitDatei');
		$p = $this->pruefer($m);
		self::assertFalse($p->gibtSperren());
		self::assertFalse($p->gesperrt(42));
	}

	/** Sperre gilt über die fileid, egal in welchem Speicher die Datei gerade gesehen wird. */
	public function testNurUeberFileid(): void {
		$m = $this->createMock(SperreMapper::class);
		$m->method('gibtWirksame')->willReturn(true);
		$m->expects(self::exactly(2))->method('mitDatei')->willReturnCallback(static fn (int $id): ?Sperre => match ($id) {
			7 => self::sperre('2036-12-31'),
			8 => self::sperre('2020-12-31'),
			default => null,
		});
		$p = $this->pruefer($m);
		self::assertTrue($p->gesperrt(7));
		self::assertTrue($p->gesperrt(7), 'gemerkt');
		self::assertFalse($p->gesperrt(8), 'abgelaufen');
		self::assertFalse($p->gesperrt(-1));
	}

	public function testOhneSperrenKeineEinzelabfragen(): void {
		$m = $this->createMock(SperreMapper::class);
		$m->expects(self::once())->method('gibtWirksame')->willReturn(false);
		$m->expects(self::never())->method('mitDatei');
		$m->expects(self::never())->method('wirksameUnter');
		$p = $this->pruefer($m);
		self::assertFalse($p->gesperrt(7));
		self::assertFalse($p->gesperrtUnter(42));
	}

	/**
	 * M1: Der Ordner wird über seinen eigenen filecache-Eintrag aufgelöst (Speicher und echter Pfad), nicht über den
	 * Pfad, den ein Jail zeigt. Hier: Freigabe zeigt „2026“, im Speicher heißt der Ordner „files/Rechnungen/2026“.
	 */
	public function testOrdnerPruefungUeberFilecacheDesOrdners(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('escapeLikeParameter')->willReturnArgument(0);
		$abfragen = [$this->qb([['storage' => 3, 'path' => 'files/Rechnungen/2026']]), $this->qb([['id' => 1]])];
		$db->method('getQueryBuilder')->willReturnCallback(static function () use (&$abfragen) {
			return array_shift($abfragen);
		});
		self::assertTrue((new SperreMapper($db))->wirksameUnter(42, '2026-12-10'));
		$protokoll = implode("\n", $this->qbProtokoll);
		self::assertStringContainsString("eq(fileid, '42'", $protokoll);
		self::assertStringContainsString("eq(f.storage, '3'", $protokoll);
		self::assertStringContainsString("like(f.path, 'files/Rechnungen/2026/%'", $protokoll);
		self::assertStringNotContainsString('s.storage_id', $protokoll);
	}

	public function testOrdnerUnbekannt(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->qb([]));
		self::assertFalse((new SperreMapper($db))->wirksameUnter(42, '2026-12-10'));
	}

	public function testWurzelDesSpeichersOhneLike(): void {
		$db = $this->createMock(IDBConnection::class);
		$abfragen = [$this->qb([['storage' => 3, 'path' => '']]), $this->qb([['id' => 1]])];
		$db->method('getQueryBuilder')->willReturnCallback(static function () use (&$abfragen) {
			return array_shift($abfragen);
		});
		self::assertTrue((new SperreMapper($db))->wirksameUnter(1, '2026-12-10'));
		self::assertStringNotContainsString('like(', implode("\n", $this->qbProtokoll));
	}

	/** Listener: Ordner mit gesperrter Datei darunter darf weder gelöscht noch umbenannt werden. */
	public function testListenerPrueftOrdner(): void {
		$p = $this->createMock(SperrPruefer::class);
		$p->method('gesperrt')->willReturn(false);
		$p->method('gesperrtUnter')->willReturnCallback(static fn (int $id): bool => $id === 42);
		$p->method('meldung')->willReturn('gesperrt');
		$ordner = $this->createMock(Folder::class);
		$ordner->method('getId')->willReturn(42);
		$l = new SperreListener($p);
		try {
			$l->handle(new BeforeNodeDeletedEvent($ordner));
			self::fail('Löschen nicht verweigert');
		} catch (AbortedEventException) {
		}
		try {
			$l->handle(new BeforeNodeRenamedEvent($ordner, $this->createMock(Folder::class)));
			self::fail('Umbenennen nicht verweigert');
		} catch (AbortedEventException) {
		}
		$frei = $this->createMock(Folder::class);
		$frei->method('getId')->willReturn(50);
		$l->handle(new BeforeNodeDeletedEvent($frei));
		$datei = $this->createMock(File::class);
		$datei->method('getId')->willReturn(51);
		$l->handle(new BeforeNodeDeletedEvent($datei));
		self::assertTrue(true);
	}
}
