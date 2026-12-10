<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Controller;

use OCA\ERechnung\Controller\AdminController;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Admin-Aktionen, die Zugriffsrechte oder Ablageordner ändern, verlangen eine Passwortbestätigung. */
class PasswortPflichtTest extends TestCase {
	/** @return list<array{string}> */
	public static function methoden(): array {
		return [['ablageAnlegen'], ['ablageAendern'], ['rollenSetzen'], ['ablageLoeschen'], ['aufheben'], ['pruefdienstAn']];
	}

	#[DataProvider('methoden')]
	public function testPasswortBestaetigung(string $methode): void {
		$m = new \ReflectionMethod(AdminController::class, $methode);
		self::assertNotEmpty($m->getAttributes(PasswordConfirmationRequired::class), "AdminController::$methode ohne Passwortbestätigung");
	}

	/** Das Frontend muss diese Routen mit sendenMitPasswort aufrufen, sonst scheitern sie mit 403. */
	public function testAssistentFragtPasswort(): void {
		$vue = (string)file_get_contents(__DIR__ . '/../../../src/verwaltung/AblageAssistent.vue');
		self::assertSame(0, preg_match('/await senden</', $vue), 'AblageAssistent ruft Admin-Routen ohne Passwort auf');
		self::assertSame(3, preg_match_all('/await sendenMitPasswort</', $vue));
	}
}
