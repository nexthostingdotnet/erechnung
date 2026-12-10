<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Modell;

/**
 * Geldbeträge ohne Gleitkomma: als ganze Zahl in Zehntausendsteln (4 Nachkommastellen). Rechnungsbeträge haben höchstens
 * 2 Nachkommastellen, Einzelpreise auch mehr – die 5. Stelle wird kaufmännisch gerundet.
 */
final class Betrag {
	public const SKALA = 10000;

	/** "1234.5" → 12345000; null bei leerem oder ungültigem Text. */
	public static function lies(?string $text): ?int {
		if ($text === null) {
			return null;
		}
		$t = trim($text);
		if (preg_match('/^([+-])?(\d{1,15})(?:\.(\d{0,12}))?$/D', $t, $m) !== 1) {
			return null;
		}
		$vorz = ($m[1] ?? '') === '-' ? -1 : 1;
		$ganz = (int)$m[2];
		$nach = $m[3] ?? '';
		$vier = (int)str_pad(substr($nach, 0, 4), 4, '0');
		if (strlen($nach) > 4 && (int)$nach[4] >= 5) {
			$vier++;
		}
		return $vorz * ($ganz * self::SKALA + $vier);
	}

	/** 12345000 → "1234.50" (mindestens 2 Nachkommastellen, überflüssige Nullen dahinter weg). */
	public static function text(?int $wert): ?string {
		if ($wert === null) {
			return null;
		}
		$vorz = $wert < 0 ? '-' : '';
		$a = abs($wert);
		$nach = str_pad((string)($a % self::SKALA), 4, '0', STR_PAD_LEFT);
		$nach = rtrim($nach, '0');
		if (strlen($nach) < 2) {
			$nach = str_pad($nach, 2, '0');
		}
		return $vorz . intdiv($a, self::SKALA) . '.' . $nach;
	}

	/** Kaufmännisch auf 2 Nachkommastellen runden (in Zehntausendsteln). */
	public static function runde2(int $wert): int {
		$vorz = $wert < 0 ? -1 : 1;
		$a = abs($wert);
		$rest = $a % 100;
		$a -= $rest;
		if ($rest >= 50) {
			$a += 100;
		}
		return $vorz * $a;
	}

	/** Zehntausendstel → Cent-genauer Text für Datenbank und CSV ("1234.50"). */
	public static function zweiStellen(?int $wert): ?string {
		if ($wert === null) {
			return null;
		}
		$w = self::runde2($wert);
		$vorz = $w < 0 ? '-' : '';
		$a = abs($w);
		return $vorz . intdiv($a, self::SKALA) . '.' . str_pad((string)intdiv($a % self::SKALA, 100), 2, '0', STR_PAD_LEFT);
	}
}
