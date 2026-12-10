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
 * Recht (RECHTSTEXTE-APPS.md, Restrisiko 2): Der kostenlose Test hat kein Kundenkonto und keinen Vertrag, also auch
 * keinen Vertrag zur Auftragsverarbeitung. Im Test gibt es den externen Prüfdienst deshalb nicht, geprüft wird nur
 * lokal (Schnellcheck). Mit Plus bleibt alles wie bisher; der AV-Vertrag läuft über die Bestellung im Shop.
 *
 * Test heißt hier: Zustand oder Art „test“, Stufe „test“ oder ein Testschlüssel (NHT1-…). Jedes Merkmal allein
 * genügt, damit eine falsch gemeldete Funktionsliste des Lizenzservers den Prüfdienst im Test nicht öffnet. Der
 * Prüfdienst lehnt Testschlüssel zusätzlich selbst ab (403 test_ohne_pruefdienst).
 *
 * @psalm-api
 */
class Zugang {
	public const FEHLER_TEST = 'test_ohne_pruefdienst';

	public function __construct(
		private Lizenz $lizenz,
		private Speicher $speicher,
	) {
	}

	public function erlaubt(): bool {
		return $this->lizenz->hat('pruefdienst') && !$this->imTest();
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
