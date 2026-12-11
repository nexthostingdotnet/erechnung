<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Eingang;

/**
 * Ablagemuster → relativer Pfad. Platzhalter: {supplier} {year} {month} {date} {number} {received_year}
 * {received_month} {extension}. Die früheren deutschen Platzhalter ({lieferant} {jahr} {monat} {datum} {nummer}
 * {eingang_jahr} {eingang_monat} {endung}) werden beim Lesen weiter angenommen: gespeicherte Muster funktionieren
 * unverändert, es gibt keine Migration (normalisiere() macht daraus beim Auswerten und beim Anzeigen die englische Fassung).
 * Jeder Teil wird bereinigt (keine / \ : * ? " < > |, keine führenden Punkte, höchstens 120 Zeichen).
 */
class Ablagepfad {
	public const STANDARD = '{supplier}/{year}-{month}/{date}_{number}.{extension}';
	public const PLATZHALTER = ['supplier', 'year', 'month', 'date', 'number', 'received_year', 'received_month', 'extension'];
	/** Frühere deutsche Platzhalter → heutige (nur Lesen). */
	public const ALT = [
		'lieferant' => 'supplier',
		'jahr' => 'year',
		'monat' => 'month',
		'datum' => 'date',
		'nummer' => 'number',
		'eingang_jahr' => 'received_year',
		'eingang_monat' => 'received_month',
		'endung' => 'extension',
	];

	/** Deutsche Platzhalter durch die englischen ersetzen; alles andere bleibt, wie es ist. */
	public static function normalisiere(string $muster): string {
		return (string)preg_replace_callback('/\{([a-z_]+)\}/', static fn (array $m): string => '{' . (self::ALT[$m[1]] ?? $m[1]) . '}', $muster);
	}

	/** Ist das Muster brauchbar (nur bekannte Platzhalter, kein .., nicht leer)? */
	public static function gueltig(string $muster): bool {
		$muster = self::normalisiere($muster);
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
		return str_contains($muster, '{extension}') || preg_match('/\.[a-z0-9]{2,5}$/iD', $muster) !== 1;
	}

	/**
	 * @param array{lieferant: ?string, datum: ?string, nummer: ?string, eingang: int, endung: string} $w
	 * @return list<string> bereinigte Pfadteile (letzter = Dateiname)
	 */
	public static function teile(string $muster, array $w): array {
		$muster = self::normalisiere($muster);
		$datum = $w['datum'] !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w['datum']) === 1 ? $w['datum'] : date('Y-m-d', $w['eingang']);
		$werte = [
			'supplier' => $w['lieferant'] ?? 'Unbekannt',
			'year' => substr($datum, 0, 4),
			'month' => substr($datum, 5, 2),
			'date' => $datum,
			'number' => $w['nummer'] ?? 'ohne-Nummer',
			'received_year' => date('Y', $w['eingang']),
			'received_month' => date('m', $w['eingang']),
			'extension' => strtolower($w['endung']),
		];
		$muster = str_contains($muster, '{extension}') ? $muster : $muster . '.{extension}';
		$teile = [];
		foreach (explode('/', $muster) as $roh) {
			$text = (string)preg_replace_callback('/\{([a-z_]+)\}/', static fn (array $m): string => self::bereinige($werte[$m[1]] ?? ''), $roh);
			$text = self::bereinige($text);
			if ($text !== '') {
				$teile[] = $text;
			}
		}
		return $teile === [] ? ['Unbekannt.' . $werte['extension']] : $teile;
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
