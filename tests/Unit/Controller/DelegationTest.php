<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Controller;

use OCA\ERechnung\Controller\AdminController;
use OCA\ERechnung\Controller\PostfachController;
use OCA\ERechnung\Settings\AdminSettings;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\SubAdminRequired;
use OCP\Settings\IDelegatedSettings;
use PHPUnit\Framework\TestCase;

/**
 * „Verwaltungsrechte delegieren“: Delegierte Admins dürfen die Verwaltungsrouten nutzen.
 * Gefährliche Aktionen bleiben echten Admins vorbehalten (ohne #[AuthorizedAdminSetting] lässt
 * die SecurityMiddleware von Nextcloud nur Mitglieder der Gruppe admin durch).
 */
class DelegationTest extends TestCase {
	/** Nur echte Admins: Ablage löschen, Rollen vergeben (Sicherheit-3 Nr. 72), Sperre aufheben, Prüfdienst einschalten (Datenweitergabe an den Dienst). */
	private const NUR_ECHTE_ADMINS = [
		AdminController::class . '::ablageLoeschen',
		AdminController::class . '::rollenSetzen',
		AdminController::class . '::aufheben',
		AdminController::class . '::pruefdienstAn',
	];

	/** @return list<\ReflectionMethod> */
	private static function routen(): array {
		$routen = [];
		foreach ([AdminController::class, PostfachController::class] as $klasse) {
			foreach ((new \ReflectionClass($klasse))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
				if ($m->getAttributes(FrontpageRoute::class) !== []) {
					$routen[] = $m;
				}
			}
		}
		return $routen;
	}

	public function testAdminSettingsSindDelegierbar(): void {
		self::assertTrue(is_subclass_of(AdminSettings::class, IDelegatedSettings::class));
	}

	public function testVerwaltungsroutenDelegierbarGefaehrlicheNicht(): void {
		$routen = self::routen();
		self::assertGreaterThanOrEqual(19, count($routen));
		$gefunden = [];
		foreach ($routen as $m) {
			$name = $m->class . '::' . $m->getName();
			$attr = $m->getAttributes(AuthorizedAdminSetting::class);
			self::assertSame([], $m->getAttributes(NoAdminRequired::class), "$name darf nicht für alle Nutzer offen sein");
			self::assertSame([], $m->getAttributes(SubAdminRequired::class), "$name darf nicht für Gruppen-Admins offen sein");
			if (in_array($name, self::NUR_ECHTE_ADMINS, true)) {
				self::assertSame([], $attr, "$name muss echten Admins vorbehalten bleiben");
				$gefunden[] = $name;
				continue;
			}
			self::assertCount(1, $attr, "$name ist nicht delegierbar");
			self::assertSame(AdminSettings::class, $attr[0]->newInstance()->getSettings(), "$name delegiert an die falsche Einstellungsseite");
		}
		sort($gefunden);
		$erwartet = self::NUR_ECHTE_ADMINS;
		sort($erwartet);
		self::assertSame($erwartet, $gefunden);
	}

	/** Die gefährlichen Aktionen verlangen zusätzlich die Passwortbestätigung. */
	public function testGefaehrlicheMitPasswort(): void {
		foreach (self::NUR_ECHTE_ADMINS as $name) {
			[$klasse, $methode] = explode('::', $name);
			self::assertNotSame([], (new \ReflectionMethod($klasse, $methode))->getAttributes(PasswordConfirmationRequired::class), $name);
		}
	}

	/** Die Oberfläche blendet die gefährlichen Knöpfe für delegierte Admins aus; der Stand liefert dafür echter_admin. */
	public function testOberflaecheKenntEchteAdmins(): void {
		$controller = (string)file_get_contents(__DIR__ . '/../../../lib/Controller/AdminController.php');
		self::assertStringContainsString("'echter_admin' => \$this->gruppen->isAdmin(", $controller);
		$src = __DIR__ . '/../../../src/verwaltung/';
		self::assertStringContainsString('<NcButton v-if="stand.echter_admin"', (string)file_get_contents($src . 'AblagenAbschnitt.vue'));
		self::assertStringContainsString('v-else-if="echterAdmin"', (string)file_get_contents($src . 'SperrenAbschnitt.vue'));
		self::assertStringContainsString('!echterAdmin', (string)file_get_contents($src . 'PruefdienstAbschnitt.vue'));
	}
}
