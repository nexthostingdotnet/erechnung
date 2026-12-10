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
use OCP\Files\IRootFolder;
use OCP\Group\ISubAdmin;
use OCP\IDBConnection;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheit-4, Rest von Nr. 72: Wer eine Gruppe verwaltet (Gruppenadministrator), nimmt ein Zweitkonto in die Gruppe
 * auf. Hat die Gruppe eine Rolle in einer Ablage, liest das Zweitkonto die Belege. Gruppen mit Gruppenadministratoren
 * geben deshalb keine Rolle und lassen sich nicht vergeben.
 *
 * Sicherheit-5 Nr. 123: Ein Gruppenadministrator darf in Nextcloud das Passwort der Mitglieder seiner Gruppe neu
 * setzen und sich dann als sie anmelden. Mitglieder einer Gruppe, die ein anderer verwaltet, haben deshalb keine Rolle
 * (weder direkt noch über eine andere Gruppe) und lassen sich nicht eintragen. Admins sind ausgenommen.
 */
class GruppenadminTest extends TestCase {
	/** @var array<string, list<string>> gid => Mitglieder */
	private array $mitglieder = [
		'buchhaltung' => ['lea', 'mitglied', 'chefin'],
		'verwaltet' => ['mitglied', 'zweitkonto', 'teiladmin', 'chefin'],
	];

	private function benutzer(string $uid): IUser {
		$u = $this->createMock(IUser::class);
		$u->method('getUID')->willReturn($uid);
		return $u;
	}

	private function gruppen(): IGroupManager {
		$gm = $this->createMock(IGroupManager::class);
		$gm->method('groupExists')->willReturn(true);
		$gm->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'chefin');
		$gm->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if (!isset($this->mitglieder[$gid])) {
				return null;
			}
			$g = $this->createMock(IGroup::class);
			$g->method('getGID')->willReturn($gid);
			$g->method('getUsers')->willReturnCallback(fn (): array => array_map(fn (string $uid): IUser => $this->benutzer($uid), $this->mitglieder[$gid]));
			return $g;
		});
		$gm->method('getUserGroupIds')->willReturnCallback(fn (IUser $u): array => array_keys(array_filter($this->mitglieder, static fn (array $m): bool => in_array($u->getUID(), $m, true))));
		return $gm;
	}

	private function nutzer(): IUserManager {
		$nutzer = $this->createMock(IUserManager::class);
		$nutzer->method('get')->willReturnCallback(fn (string $uid): IUser => $this->benutzer($uid));
		return $nutzer;
	}

	private function rechte(): Rechte {
		$rollen = $this->createMock(RolleMapper::class);
		$rollen->method('fuerNutzer')->willReturnCallback(static function (string $uid, array $gruppen): array {
			// Rolle „leser“ an beide Gruppen
			return array_map(static function (string $gid): Rolle {
				$r = new Rolle();
				$r->setAblageId(3);
				$r->setTyp('group');
				$r->setWer($gid);
				$r->setRolle('leser');
				return $r;
			}, array_values(array_intersect($gruppen, ['buchhaltung', 'verwaltet'])));
		});
		$sub = $this->createMock(ISubAdmin::class);
		$sub->method('getGroupsSubAdmins')->willReturnCallback(fn (IGroup $g): array => $g->getGID() === 'verwaltet' ? [$this->benutzer('teiladmin')] : []);
		return new Rechte($rollen, $this->createMock(AblageMapper::class), $this->gruppen(), $this->nutzer(), $sub);
	}

	private function dienst(Rechte $rechte): AblageService {
		return new AblageService($this->createMock(AblageMapper::class), $this->createMock(RolleMapper::class), $this->createMock(BelegMapper::class),
			$this->createMock(Plaetze::class), $rechte, $this->createMock(VerlaufService::class), $this->createMock(IRootFolder::class),
			$this->nutzer(), $this->gruppen(), $this->createMock(IDBConnection::class), $this->createMock(ITimeFactory::class));
	}

	private static function ablage(): Ablage {
		$a = new Ablage();
		$a->setId(3);
		return $a;
	}

	public function testZweitkontoInVerwalteterGruppeLiestNichts(): void {
		$r = $this->rechte();
		self::assertFalse($r->darf('zweitkonto', self::ablage(), 'lesen'), 'nur über die verwaltete Gruppe');
		self::assertTrue($r->darf('lea', self::ablage(), 'lesen'), 'über die normale Gruppe');
		self::assertTrue($r->gruppeVerwaltet('verwaltet'));
		self::assertFalse($r->gruppeVerwaltet('buchhaltung'));
		$rolle = new Rolle();
		$rolle->setTyp('group');
		$rolle->setWer('verwaltet');
		self::assertSame([], $r->aufloesen($rolle), 'keine Benachrichtigungen, kein Platz');
	}

	public function testVerwalteteGruppeNichtVergebbar(): void {
		try {
			$this->dienst($this->rechte())->rollenSetzen(self::ablage(), [['typ' => 'group', 'wer' => 'verwaltet', 'rolle' => 'leser']], null, 'admin', true);
			self::fail('kein Fehler');
		} catch (EingabeFehler $e) {
			self::assertSame('gruppe_verwaltet', $e->feld);
		}
	}

	/**
	 * Sicherheit-5 Nr. 123, Angriff: „mitglied“ hat über „buchhaltung“ die Rolle leser und steht auch in „verwaltet“.
	 * Der Gruppenadministrator setzt sein Passwort neu und meldet sich als „mitglied“ an. Die Rolle trägt nicht mehr.
	 */
	public function testMitgliedEinerVerwaltetenGruppeHatKeineRolle(): void {
		$r = $this->rechte();
		self::assertTrue($r->nutzerVerwaltet('mitglied'));
		self::assertFalse($r->darf('mitglied', self::ablage(), 'lesen'));
		self::assertSame([], $r->rollen('mitglied'));
		$buchhaltung = new Rolle();
		$buchhaltung->setTyp('group');
		$buchhaltung->setWer('buchhaltung');
		self::assertSame(['lea', 'chefin'], $r->aufloesen($buchhaltung), 'nicht über die normale Gruppe');
		$direkt = new Rolle();
		$direkt->setTyp('user');
		$direkt->setWer('mitglied');
		self::assertSame([], $r->aufloesen($direkt), 'nicht direkt');
	}

	/** Wer seine Gruppe selbst verwaltet, setzt nur das eigene Passwort; Admins kann ein Gruppenadministrator nichts. */
	public function testSelbstverwalterUndAdminsAusgenommen(): void {
		$r = $this->rechte();
		self::assertFalse($r->nutzerVerwaltet('teiladmin'), 'einziger Gruppenadministrator ist er selbst');
		self::assertFalse($r->nutzerVerwaltet('chefin'), 'Admin');
		self::assertTrue($r->darf('chefin', self::ablage(), 'export'), 'Admin behält die Rolle über buchhaltung');
		self::assertFalse($r->nutzerVerwaltet('lea'));
	}

	public function testVerwalteteNutzerNichtEintragbar(): void {
		try {
			$this->dienst($this->rechte())->rollenSetzen(self::ablage(), [['typ' => 'user', 'wer' => 'mitglied', 'rolle' => 'freigeber']], null, 'admin', true);
			self::fail('kein Fehler');
		} catch (EingabeFehler $e) {
			self::assertSame('nutzer_verwaltet', $e->feld);
		}
	}
}
