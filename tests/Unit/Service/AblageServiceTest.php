<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Rolle;
use OCA\ERechnung\Db\RolleMapper;
use OCA\ERechnung\Service\AblageService;
use OCA\ERechnung\Service\EingabeFehler;
use OCA\ERechnung\Service\Plaetze;
use OCA\ERechnung\Service\Rechte;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\IStorage;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheit-2 Nr. 6: Ein delegierter Admin darf über eine neue Ablage nicht an fremde Dateien kommen.
 * - Ordner nur im eigenen Konto (delegiert) und nur neue oder leere Ordner (für alle).
 * - Delegierte geben sich selbst keine Rolle (direkt oder über eine Gruppe).
 */
class AblageServiceTest extends TestCase {
	private int $naechsteId = 100;
	private int $eingefuegt = 0;
	/** @var list<Rolle> */
	private array $rollen = [];
	/** @var array<string, Folder> uid => Home */
	private array $homes = [];
	private bool $rootGefragt = false;
	/** @var list<string> Pfade, die in einer empfangenen Freigabe liegen */
	private array $geteilt = ['/chef/files/Geteilt'];

	protected function setUp(): void {
		parent::setUp();
		// „Documents“ der Geschäftsführung mit vertraulichen PDFs
		$this->homes['chef'] = $this->ordner('/chef/files', ['Documents' => $this->ordner('/chef/files/Documents', [], [$this->createMock(File::class)]), 'Geteilt' => $this->ordner('/chef/files/Geteilt')]);
		$this->homes['delegiert'] = $this->ordner('/delegiert/files', ['Leer' => $this->ordner('/delegiert/files/Leer')]);
	}

	/**
	 * @param array<string, Folder> $kinder
	 * @param list<File> $dateien
	 */
	private function ordner(string $pfad, array $kinder = [], array $dateien = []): Folder {
		$f = $this->createMock(Folder::class);
		$f->method('getId')->willReturn($this->naechsteId++);
		$f->method('getPath')->willReturn($pfad);
		$f->method('isCreatable')->willReturn(true);
		$speicher = $this->createMock(IStorage::class);
		$speicher->method('instanceOfStorage')->willReturn(in_array($pfad, $this->geteilt, true));
		$f->method('getStorage')->willReturn($speicher);
		$f->method('getDirectoryListing')->willReturnCallback(static function () use (&$kinder, $dateien): array {
			return array_merge(array_values($kinder), $dateien);
		});
		$f->method('nodeExists')->willReturnCallback(static function (string $n) use (&$kinder): bool {
			return isset($kinder[$n]);
		});
		$f->method('get')->willReturnCallback(static function (string $n) use (&$kinder): Folder {
			return $kinder[$n];
		});
		$f->method('newFolder')->willReturnCallback(function (string $n) use (&$kinder, $pfad): Folder {
			$k = $this->ordner($pfad . '/' . $n);
			$k->method('delete')->willReturnCallback(static function () use (&$kinder, $n): void {
				unset($kinder[$n]);
			});
			return $kinder[$n] = $k;
		});
		return $f;
	}

	private function dienst(): AblageService {
		$ablagen = $this->createMock(AblageMapper::class);
		$ablagen->method('mitEingang')->willReturn(null);
		$ablagen->method('insert')->willReturnCallback(function (Ablage $a): Ablage {
			$this->eingefuegt++;
			$a->setId(5);
			return $a;
		});
		$rollen = $this->createMock(RolleMapper::class);
		$rollen->method('alle')->willReturnCallback(fn (): array => $this->rollen);
		$rollen->method('insert')->willReturnCallback(function (Rolle $r): Rolle {
			$this->rollen[] = $r;
			return $r;
		});
		$rollen->method('loescheNach')->willReturnCallback(function (string $feld, int $id): void {
			$this->rollen = array_values(array_filter($this->rollen, static fn (Rolle $r): bool => $r->getAblageId() !== $id));
		});
		$plaetze = $this->createMock(Plaetze::class);
		$plaetze->method('nutzer')->willReturn([]);
		$plaetze->method('passt')->willReturn(true);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturnCallback(function (string $uid): Folder {
			$this->rootGefragt = true;
			return $this->homes[$uid];
		});
		$nutzer = $this->createMock(IUserManager::class);
		$nutzer->method('get')->willReturnCallback(fn (string $uid): ?IUser => in_array($uid, ['chef', 'delegiert', 'lea'], true) ? $this->createMock(IUser::class) : null);
		$gruppen = $this->createMock(IGroupManager::class);
		$gruppen->method('groupExists')->willReturn(true);
		$gruppen->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $uid === 'delegiert' && $gid === 'buchhaltung');
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(1765400000);
		return new AblageService($ablagen, $rollen, $this->createMock(BelegMapper::class), $plaetze, $this->createMock(Rechte::class),
			$this->createMock(VerlaufService::class), $root, $nutzer, $gruppen, $this->createMock(IDBConnection::class), $zeit);
	}

	private function fehler(callable $f): string {
		try {
			$f();
		} catch (EingabeFehler $e) {
			return $e->feld;
		}
		return 'kein Fehler';
	}

	/** Angriff: delegierter Admin legt eine Ablage auf „Documents“ der Geschäftsführung an. */
	public function testDelegierterKommtNichtInFremdesKonto(): void {
		$d = $this->dienst();
		self::assertSame('besitzer_fremd', $this->fehler(fn () => $d->anlegen(['name' => 'X', 'besitzer' => 'chef', 'eingang_pfad' => 'Documents', 'ablage_pfad' => 'Archiv'], 'delegiert', false)));
		self::assertFalse($this->rootGefragt, 'kein Zugriff auf das fremde Konto');
		self::assertSame(0, $this->eingefuegt);
	}

	/** Auch ein echter Admin kann keinen vorhandenen Ordner mit Dateien zum Eingang machen. */
	public function testVorhandenerOrdnerMitDateienAbgelehnt(): void {
		$d = $this->dienst();
		self::assertSame('ordner_nicht_leer', $this->fehler(fn () => $d->anlegen(['name' => 'X', 'besitzer' => 'chef', 'eingang_pfad' => 'Documents', 'ablage_pfad' => 'Archiv'], 'admin', true)));
		self::assertSame('ordner_nicht_leer', $this->fehler(fn () => $d->anlegen(['name' => 'X', 'besitzer' => 'chef', 'eingang_pfad' => 'Neu/Eingang', 'ablage_pfad' => 'Documents'], 'admin', true)));
		self::assertSame(0, $this->eingefuegt);
	}

	public function testNeueOderLeereOrdnerGehen(): void {
		$d = $this->dienst();
		$a = $d->anlegen(['name' => 'Firma', 'besitzer' => 'chef'], 'admin', true);
		self::assertSame('chef', $a->getBesitzerUid());
		$b = $d->anlegen(['name' => 'Meins', 'besitzer' => 'delegiert', 'eingang_pfad' => 'Leer', 'ablage_pfad' => 'Ablage'], 'delegiert', false);
		self::assertSame('delegiert', $b->getBesitzerUid());
		self::assertSame(2, $this->eingefuegt);
	}

	/** Sicherheit-3 Nr. 74: Nach einem Fehler bleiben keine neu angelegten leeren Ordner zurück. */
	public function testFehlerHinterlaesstKeineNeuenOrdner(): void {
		$d = $this->dienst();
		self::assertSame('ordner_nicht_leer', $this->fehler(fn () => $d->anlegen(['name' => 'X', 'besitzer' => 'chef', 'eingang_pfad' => 'Neu/Tief/Eingang', 'ablage_pfad' => 'Documents'], 'admin', true)));
		self::assertFalse($this->homes['chef']->nodeExists('Neu'), 'neu angelegte Ordner wieder entfernt');
		self::assertTrue($this->homes['chef']->nodeExists('Documents'), 'vorhandene Ordner bleiben');
		self::assertSame(0, $this->eingefuegt);
	}

	/** Sicherheit-3 Nr. 74: Eingang oder Ablage in einer Freigabe eines anderen Kontos geht nicht. */
	public function testOrdnerInFreigabeAbgelehnt(): void {
		$d = $this->dienst();
		self::assertSame('pfad_freigabe', $this->fehler(fn () => $d->anlegen(['name' => 'X', 'besitzer' => 'chef', 'eingang_pfad' => 'Geteilt', 'ablage_pfad' => 'Ablage'], 'admin', true)));
		self::assertSame('pfad_freigabe', $this->fehler(fn () => $d->anlegen(['name' => 'X', 'besitzer' => 'chef', 'eingang_pfad' => 'Eingang', 'ablage_pfad' => 'Geteilt'], 'admin', true)));
		self::assertFalse($this->homes['chef']->nodeExists('Eingang'));
		self::assertTrue($this->homes['chef']->nodeExists('Geteilt'));
		self::assertSame(0, $this->eingefuegt);
	}

	private function ablage(): Ablage {
		$a = new Ablage();
		$a->setId(5);
		return $a;
	}

	private static function rolle(string $typ, string $wer, string $rolle): array {
		return ['typ' => $typ, 'wer' => $wer, 'rolle' => $rolle];
	}

	/** Angriff: delegierter Admin gibt sich selbst die Rolle Buchhaltung (direkt oder über seine Gruppe). */
	public function testDelegierterGibtSichKeineRolle(): void {
		$d = $this->dienst();
		self::assertSame('selbst', $this->fehler(fn () => $d->rollenSetzen($this->ablage(), [self::rolle('user', 'delegiert', 'buchhaltung')], null, 'delegiert', false)));
		self::assertSame('selbst', $this->fehler(fn () => $d->rollenSetzen($this->ablage(), [self::rolle('group', 'buchhaltung', 'leser')], null, 'delegiert', false)));
		self::assertSame([], $this->rollen);
	}

	public function testDelegierterVergibtRollenAnAndereUndBehaeltSeine(): void {
		$d = $this->dienst();
		// Ein echter Admin hat ihm vorher die Rolle Leser gegeben
		$d->rollenSetzen($this->ablage(), [self::rolle('user', 'delegiert', 'leser')], null, 'admin', true);
		$d->rollenSetzen($this->ablage(), [self::rolle('user', 'delegiert', 'leser'), self::rolle('user', 'lea', 'freigeber')], null, 'delegiert', false);
		self::assertCount(2, $this->rollen);
		// … aber keine höhere Rolle
		self::assertSame('selbst', $this->fehler(fn () => $d->rollenSetzen($this->ablage(), [self::rolle('user', 'delegiert', 'freigeber')], null, 'delegiert', false)));
	}
}
