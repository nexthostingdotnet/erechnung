<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Listener;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Db\RolleMapper;
use OCA\ERechnung\Listener\NutzerGeloescht;
use OCP\IUser;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheit-2 Nr. 41: Wird der Besitzer einer Ablage gelöscht, ruhen deren Postfächer und das IMAP-Passwort
 * ist weg. Postfächer fremder Ablagen bleiben unberührt.
 */
class NutzerGeloeschtTest extends TestCase {
	public function testBesitzerGeloeschtPostfaecherRuhenOhnePasswort(): void {
		$eigene = new Ablage();
		$eigene->setId(1);
		$eigene->setBesitzerUid('buchhaltung');
		$fremde = new Ablage();
		$fremde->setId(2);
		$fremde->setBesitzerUid('andere');
		$pf1 = new Postfach();
		$pf1->setId(11);
		$pf1->setAblageId(1);
		$pf1->setPasswortEnc('enc:geheim');
		$pf2 = new Postfach();
		$pf2->setId(12);
		$pf2->setAblageId(2);
		$pf2->setPasswortEnc('enc:anders');

		$ablagen = $this->createMock(AblageMapper::class);
		$ablagen->method('alle')->willReturn([$eigene, $fremde]);
		$postfaecher = $this->createMock(PostfachMapper::class);
		$postfaecher->method('fuerAblage')->willReturnCallback(static fn (int $id): array => $id === 1 ? [$pf1] : [$pf2]);
		$geaendert = [];
		$postfaecher->method('update')->willReturnCallback(static function (Postfach $p) use (&$geaendert): Postfach {
			$geaendert[] = $p->getId();
			return $p;
		});
		$rollen = $this->createMock(RolleMapper::class);
		$rollen->expects(self::once())->method('loescheWer')->with('user', 'buchhaltung');

		$nutzer = $this->createMock(IUser::class);
		$nutzer->method('getUID')->willReturn('buchhaltung');
		(new NutzerGeloescht($rollen, $ablagen, $postfaecher))->handle(new UserDeletedEvent($nutzer));

		self::assertSame([11], $geaendert);
		self::assertSame(0, $pf1->getAktiv());
		self::assertNull($pf1->getPasswortEnc());
		self::assertSame('besitzer_fehlt', $pf1->getLetzterFehler());
		self::assertSame(1, $pf2->getAktiv());
		self::assertSame('enc:anders', $pf2->getPasswortEnc());
	}
}
