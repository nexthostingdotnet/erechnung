<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Lizenz\Schluessel;
use OCA\ERechnung\Lizenz\Speicher;

/**
 * Darf diese Nextcloud den externen Prüfdienst nutzen? Einzige Stelle für diese Frage.
 *
 * Recht (RECHTSTEXTE-APPS.md, Restrisiko 2; Beschluss J1 vom 19.12.2026): Der kostenlose Test hat kein Kundenkonto.
 * Den externen Prüfdienst gibt es im Test nur, wenn der Lizenzserver ihn freigibt (Funktion „pruefdienst_test“,
 * Schalter NH_LIZENZ_TEST_PRUEFDIENST, Standard aus) UND ein echter Admin dem AV-Vertrag in der App zugestimmt hat
 * (Einschalten, Häkchen + Passwort). Ohne Freigabe wird im Test nur lokal geprüft (Schnellcheck). Die Freigabe erkennt
 * die App am Lizenzserver, nicht an ihrer eigenen Version. Mit Plus bleibt alles wie bisher.
 *
 * Test heißt hier: Zustand oder Art „test“, Stufe „test“ oder ein Testschlüssel (NHT1-…). Jedes Merkmal allein
 * genügt. Im Test höchstens TEST_JE_TAG Prüfungen am Tag; die Grenze setzen Lizenzserver und Prüfdienst durch.
 *
 * @psalm-api
 */
class Zugang {
	public const FEHLER_TEST = 'test_ohne_pruefdienst';
	/** Kennzeichen des Lizenzservers: Prüfdienst im Test freigegeben (J1). */
	public const FUNKTION_TEST = 'pruefdienst_test';
	/** Prüfungen je Tag im Test; muss zu lizenz-server/src/config/lizenz.php (dienste.pruefdienst.test) passen. */
	public const TEST_JE_TAG = 20;

	public function __construct(
		private Lizenz $lizenz,
		private Speicher $speicher,
	) {
	}

	public function erlaubt(): bool {
		return $this->lizenz->hat('pruefdienst') && !$this->gesperrt();
	}

	/** Im Test ohne Freigabe des Lizenzservers: kein externer Prüfdienst, nur lokale Prüfung. */
	public function gesperrt(): bool {
		return $this->imTest() && !$this->testFreigabe();
	}

	/** Test mit Freigabe des Lizenzservers (J1): Prüfdienst nach AVV-Zustimmung, TEST_JE_TAG am Tag. */
	public function testFreigabe(): bool {
		return $this->imTest() && $this->lizenz->hat(self::FUNKTION_TEST);
	}

	public function imTest(): bool {
		if ($this->lizenz->art() === 'test' || $this->lizenz->stufe() === 'test') {
			return true;
		}
		$k = $this->speicher->schluessel();
		return $k !== null && self::testSchluessel($k);
	}

	/** Testschlüssel (Art T, NHT1-…)? Auch für Schlüssel in anderer Schreibweise. */
	public static function testSchluessel(#[\SensitiveParameter] string $schluessel): bool {
		$n = Schluessel::normalisieren($schluessel);
		return $n !== null ? Schluessel::art($n) === 'T' : str_starts_with(strtoupper(ltrim($schluessel)), 'NHT');
	}
}
