<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Format;

/**
 * Ergebnis der Erkennung: Syntax, Profil, Kennung (BT-24) und daraus der Metadaten-Schlüssel der Datei.
 */
final class Erkennung {
	public const UBL = 'ubl';
	public const CII = 'cii';
	public const ZUGFERD1 = 'zugferd1';

	public function __construct(
		/** ubl | cii | zugferd1 */
		public readonly string $syntax,
		/** xrechnung | xrechnung-extension | xrechnung-cvd | peppol | facturx-minimum | facturx-basicwl | facturx-basic | facturx-en16931 | facturx-extended | facturx-xrechnung | nlcius | en16931 | zugferd1 */
		public readonly string $profil,
		/** Version des Profils (z. B. „3.0“, „2.x“), leer wenn unbekannt */
		public readonly string $version,
		public readonly bool $gutschrift,
		public readonly ?string $kennung,
	) {
	}

	/** Wert für das Datei-Metadatum „erechnung-format“, z. B. „xrechnung-cii“. */
	public function format(bool $inPdf = false): string {
		if ($this->syntax === self::ZUGFERD1) {
			return $inPdf ? 'zugferd1-pdf' : 'zugferd1';
		}
		$familie = match (true) {
			str_starts_with($this->profil, 'xrechnung') => 'xrechnung',
			$this->profil === 'peppol' => 'peppol',
			str_starts_with($this->profil, 'facturx') => 'facturx',
			default => 'en16931',
		};
		return $familie . '-' . ($inPdf ? 'pdf' : $this->syntax);
	}

	/** Profile, die in Deutschland keine vollständige Rechnung sind (nur Buchungshilfe). */
	public function nurBuchungshilfe(): bool {
		return $this->profil === 'facturx-minimum' || $this->profil === 'facturx-basicwl';
	}

	/** Altes Format, das nur erkannt, aber nicht vollständig gelesen wird. */
	public function eingeschraenkt(): bool {
		return $this->syntax === self::ZUGFERD1;
	}

	/** @return array{syntax: string, profil: string, version: string, gutschrift: bool, kennung: ?string, format: string} */
	public function alsArray(bool $inPdf = false): array {
		return [
			'syntax' => $this->syntax,
			'profil' => $this->profil,
			'version' => $this->version,
			'gutschrift' => $this->gutschrift,
			'kennung' => $this->kennung,
			'format' => $this->format($inPdf),
		];
	}
}
