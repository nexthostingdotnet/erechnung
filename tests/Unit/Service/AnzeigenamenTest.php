<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\Service\Anzeigenamen;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class AnzeigenamenTest extends TestCase {
	public function testAnzeigenameStattId(): void {
		$u = $this->createMock(IUser::class);
		$u->method('getDisplayName')->willReturn('Erika Mustermann');
		$m = $this->createMock(IUserManager::class);
		$m->expects(self::once())->method('get')->with('erika')->willReturn($u);
		$n = new Anzeigenamen($m);
		self::assertSame('Erika Mustermann', $n->fuer('erika'));
		self::assertSame('Erika Mustermann', $n->fuer('erika'));
	}

	public function testGeloeschterNutzerBleibtId(): void {
		$m = $this->createMock(IUserManager::class);
		$m->method('get')->willReturn(null);
		self::assertSame('alt', (new Anzeigenamen($m))->fuer('alt'));
	}

	public function testLeerOderNull(): void {
		$n = new Anzeigenamen($this->createMock(IUserManager::class));
		self::assertNull($n->fuer(null));
		self::assertNull($n->fuer(''));
	}

	public function testLeererAnzeigenameBleibtId(): void {
		$u = $this->createMock(IUser::class);
		$u->method('getDisplayName')->willReturn('');
		$m = $this->createMock(IUserManager::class);
		$m->method('get')->willReturn($u);
		self::assertSame('x', (new Anzeigenamen($m))->fuer('x'));
	}
}
