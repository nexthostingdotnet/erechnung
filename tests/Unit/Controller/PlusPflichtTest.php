<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Controller;

use OCA\ERechnung\Controller\AdminController;
use OCA\ERechnung\Controller\BelegController;
use OCA\ERechnung\Controller\ExportController;
use OCA\ERechnung\Controller\PostfachController;
use OCA\ERechnung\Controller\RechnungController;
use OCA\ERechnung\Lizenz\Plus;
use OCA\ERechnung\Lizenz\PlusMiddleware;
use OCA\ERechnung\Lizenz\PlusNoetig;
use OCA\ERechnung\Tests\Unit\Lizenz\LizenzTestCase;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Jede Plus-Route der App: ohne Plus → 403 {"fehler":"plus_noetig"} (Prüfung LIZENZ-1, Befund 8),
 * auch Routen, die nur über die API erreichbar sind. Die Liste ist absichtlich fest: kommt eine Plus-Route dazu
 * oder fällt eine weg, wird testListeVollstaendig rot.
 */
class PlusPflichtTest extends LizenzTestCase {
	/** @return array<string, array{class-string<Controller>, string, string}> */
	public static function plusRouten(): array {
		return [
			'hochladen' => [BelegController::class, 'hochladen', 'eingang'],
			'status' => [BelegController::class, 'status', 'freigabe'],
			'doppel' => [BelegController::class, 'doppel', 'eingang'],
			'felder' => [BelegController::class, 'felder', 'eingang'],
			'beleg pruefen' => [BelegController::class, 'pruefen', 'pruefdienst'],
			'datei pruefen' => [RechnungController::class, 'pruefen', 'pruefdienst'],
			'export paket' => [ExportController::class, 'paket', 'export'],
			'ablage anlegen' => [AdminController::class, 'ablageAnlegen', 'eingang'],
			'ablage aendern' => [AdminController::class, 'ablageAendern', 'eingang'],
			'rollen setzen' => [AdminController::class, 'rollenSetzen', 'eingang'],
			'pruefdienst an' => [AdminController::class, 'pruefdienstAn', 'pruefdienst'],
			'postfach anlegen' => [PostfachController::class, 'anlegen', 'mail'],
			'postfach aendern' => [PostfachController::class, 'aendern', 'mail'],
			'postfach testen' => [PostfachController::class, 'testen', 'mail'],
			'postfach abrufen' => [PostfachController::class, 'abrufen', 'mail'],
			'postfach erneut' => [PostfachController::class, 'erneut', 'mail'],
		];
	}

	/** @param class-string<Controller> $klasse */
	#[DataProvider('plusRouten')]
	public function testOhnePlus403(string $klasse, string $methode, string $funktion): void {
		$m = new \ReflectionMethod($klasse, $methode);
		$this->assertNotEmpty($m->getAttributes(FrontpageRoute::class), "$klasse::$methode ist keine Route");
		$plus = array_map(static fn (\ReflectionAttribute $a): string => $a->newInstance()->funktion, $m->getAttributes(Plus::class));
		$this->assertSame([$funktion], $plus);

		$controller = (new \ReflectionClass($klasse))->newInstanceWithoutConstructor();
		$mw = new PlusMiddleware($this->lizenz(), $this->createMock(IRequest::class));
		try {
			$mw->beforeController($controller, $methode);
			$this->fail("$klasse::$methode ohne Plus durchgelassen");
		} catch (PlusNoetig $e) {
			$antwort = $mw->afterException($controller, $methode, $e);
			$this->assertInstanceOf(JSONResponse::class, $antwort);
			$this->assertSame(403, $antwort->getStatus());
			$this->assertSame(['fehler' => 'plus_noetig', 'funktion' => $funktion], $antwort->getData());
		}
	}

	public function testListeVollstaendig(): void {
		$gefunden = [];
		foreach ([AdminController::class, BelegController::class, ExportController::class, PostfachController::class, RechnungController::class] as $klasse) {
			foreach ((new \ReflectionClass($klasse))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
				if ($m->getAttributes(Plus::class) !== []) {
					$gefunden[] = $klasse . '::' . $m->getName();
				}
			}
		}
		$erwartet = array_map(static fn (array $r): string => $r[0] . '::' . $r[1], array_values(self::plusRouten()));
		sort($gefunden);
		sort($erwartet);
		$this->assertSame($erwartet, $gefunden);
	}
}
