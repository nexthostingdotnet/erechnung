<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Leser;

use OCA\ERechnung\Format\Erkennung;
use OCA\ERechnung\Modell\Rechnung;
use OCA\ERechnung\Pruefung\Schnellcheck;

/**
 * Ergebnis von RechnungsLeser::lies().
 *
 * @psalm-import-type Auffaelligkeit from Schnellcheck
 */
final class Gelesen {
	/**
	 * @param list<Auffaelligkeit> $auffaellig
	 * @param array<string, mixed>|null $regelstand
	 */
	public function __construct(
		public readonly Erkennung $erkennung,
		/** null bei Formaten, die nur erkannt werden (ZUGFeRD 1.0) */
		public readonly ?Rechnung $rechnung,
		public readonly array $auffaellig,
		public readonly bool $ausPdf,
		public readonly string $xml,
		public readonly \DOMDocument $dokument,
		/** Herkunft und Datum des Regelstands, mit dem geprüft wurde (Regelstand::info) */
		public readonly ?array $regelstand = null,
	) {
	}
}
