<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Eingang;

/**
 * Ablagemuster → relativer Pfad. Platzhalter: {lieferant} {jahr} {monat} {datum} {nummer} {eingang_jahr} {eingang_monat}.
 * Jeder Teil wird bereinigt (keine / \ : * ? " < > |, keine führenden Punkte, höchstens 120 Zeichen).
 */
class Ablagepfad {
	public const STANDARD = '{lieferant}/{jahr}-{monat}/{datum}_{nummer}.{endung}';
	public const PLATZHALTER = ['lieferant', 'jahr', 'monat', 'datum', 'nummer', 'eingang_jahr', 'eingang_monat', 'endung'];

	/** Ist das Muster brauchbar (nur bekannte Platzhalter, kein .., nicht leer)? */
	public static function gueltig(string $muster): bool {
		if (trim($muster) === '' || strlen($muster) > 500 || str_contains($muster, '..') || str_starts_with($muster, '/')) {
			return false;
		}
		if (preg_match_all('/\{([a-z_]+)\}/', $muster, $m) === false) {
			return false;
		}
		foreach ($m[1] as $p) {
			if (!in_array($p, self::PLATZHALTER, true)) {
				return false;
			}
		}
		return str_contains($muster, '{endung}') || preg_match('/\.[a-z0-9]{2,5}$/iD', $muster) !== 1;
	}

	/**
	 * @param array{lieferant: ?string, datum: ?string, nummer: ?string, eingang: int, endung: string} $w
	 * @return list<string> bereinigte Pfadteile (letzter = Dateiname)
	 */
	public static function teile(string $muster, array $w): array {
		$datum = $w['datum'] !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w['datum']) === 1 ? $w['datum'] : date('Y-m-d', $w['eingang']);
		$werte = [
			'lieferant' => $w['lieferant'] ?? 'Unbekannt',
			'jahr' => substr($datum, 0, 4),
			'monat' => substr($datum, 5, 2),
			'datum' => $datum,
			'nummer' => $w['nummer'] ?? 'ohne-Nummer',
			'eingang_jahr' => date('Y', $w['eingang']),
			'eingang_monat' => date('m', $w['eingang']),
			'endung' => strtolower($w['endung']),
		];
		$muster = str_contains($muster, '{endung}') ? $muster : $muster . '.{endung}';
		$teile = [];
		foreach (explode('/', $muster) as $roh) {
			$text = (string)preg_replace_callback('/\{([a-z_]+)\}/', static fn (array $m): string => self::bereinige($werte[$m[1]] ?? ''), $roh);
			$text = self::bereinige($text);
			if ($text !== '') {
				$teile[] = $text;
			}
		}
		return $teile === [] ? ['Unbekannt.' . $werte['endung']] : $teile;
	}

	public static function bereinige(string $s): string {
		$s = (string)preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '-', $s);
		$s = trim((string)preg_replace('/\s+/u', ' ', $s));
		$s = ltrim($s, '.');
		if (mb_strlen($s, 'UTF-8') > 120) {
			$s = rtrim(mb_substr($s, 0, 120, 'UTF-8'));
		}
		return $s;
	}

	/** Name für den Lieferantenordner: ohne Rechtsform-Kürzel am Ende nicht verändern, nur bereinigen. */
	public static function ordnername(string $name): string {
		$n = self::bereinige($name);
		return $n === '' ? 'Unbekannt' : $n;
	}
}
