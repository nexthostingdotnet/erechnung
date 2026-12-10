<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

/**
 * IBAN-Prüfziffer nach ISO 13616 (Modulo 97), ohne bcmath.
 */
final class Iban {
	public static function normalisiere(string $iban): string {
		return strtoupper((string)preg_replace('/[\s-]+/', '', $iban));
	}

	/** Zwei Buchstaben, zwei Ziffern, dann 11–30 Zeichen: nur dann wird die Prüfziffer bewertet. */
	public static function siehtAusWieIban(string $iban): bool {
		return preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', self::normalisiere($iban)) === 1;
	}

	public static function gueltig(string $iban): bool {
		$i = self::normalisiere($iban);
		if (!self::siehtAusWieIban($i)) {
			return false;
		}
		$umgestellt = substr($i, 4) . substr($i, 0, 4);
		$rest = 0;
		$n = strlen($umgestellt);
		for ($k = 0; $k < $n; $k++) {
			$c = $umgestellt[$k];
			$ziffern = ctype_digit($c) ? $c : (string)(ord($c) - 55);
			for ($j = 0; $j < strlen($ziffern); $j++) {
				$rest = ($rest * 10 + (int)$ziffern[$j]) % 97;
			}
		}
		return $rest === 1;
	}

	/** In Vierergruppen zur Anzeige. */
	public static function anzeigen(string $iban): string {
		return trim(chunk_split(self::normalisiere($iban), 4, ' '));
	}
}
