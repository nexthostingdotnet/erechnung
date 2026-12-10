<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Export;

use OCA\ERechnung\Db\Beleg;

/**
 * CSV für Tabellenprogramme: UTF-8 mit BOM, Semikolon, feste Spalten. Zellen, die (auch nach Leerraum) mit = + - @
 * oder mit Tab beginnen, bekommen ein ' davor (Schutz gegen Formel-Einschleusung). Ausnahme: reine Zahlen in den
 * Betragsspalten (auch negative) bleiben Zahlen.
 */
class Csv {
	/** Netto, Steuer, Brutto, Zahlbetrag */
	private const BETRAG_SPALTEN = [8, 9, 10, 11];
	public const SPALTEN = ['Eingang', 'Lieferant', 'USt-ID', 'Nummer', 'Belegtyp', 'Datum', 'Fällig', 'Währung', 'Netto', 'Steuer', 'Brutto', 'Zahlbetrag', 'IBAN', 'Bestellnummer', 'Status', 'Geprüft von', 'Geprüft am', 'Freigegeben von', 'Freigegeben am', 'Bezahlt am', 'Prüfergebnis', 'Datei', 'SHA-256'];

	/**
	 * @param list<Beleg> $belege
	 * @param array<int, string> $pfade beleg id => Pfad in der Ablage
	 */
	public static function erzeuge(array $belege, array $pfade): string {
		$aus = "\xEF\xBB\xBF" . self::zeile(self::SPALTEN);
		foreach ($belege as $b) {
			$aus .= self::zeile([
				gmdate('Y-m-d H:i', $b->getEingegangenAm()),
				$b->getLieferantName(),
				$b->getLieferantUstId(),
				$b->getRechnungsnr(),
				$b->getBelegtyp(),
				$b->getRechnungsdatum(),
				$b->getFaelligAm(),
				$b->getWaehrung(),
				self::zahl(Beleg::geld($b->getNetto())),
				self::zahl(Beleg::geld($b->getSteuer())),
				self::zahl(Beleg::geld($b->getBrutto())),
				self::zahl(Beleg::geld($b->getZahlbetrag())),
				$b->getIban(),
				$b->getBestellnr(),
				$b->getStatus(),
				$b->getGeprueftVon(),
				$b->getGeprueftAm() === null ? null : gmdate('Y-m-d H:i', $b->getGeprueftAm()),
				$b->getFreigegebenVon(),
				$b->getFreigegebenAm() === null ? null : gmdate('Y-m-d H:i', $b->getFreigegebenAm()),
				$b->getBezahltAm(),
				$b->getPruefErgebnis(),
				$pfade[$b->getId()] ?? null,
				$b->getSha256Datei(),
			], self::BETRAG_SPALTEN);
		}
		return $aus;
	}

	/** Dezimalkomma für deutsche Tabellenprogramme. */
	private static function zahl(?string $v): ?string {
		return $v === null ? null : str_replace('.', ',', $v);
	}

	/**
	 * @param list<?string> $felder
	 * @param list<int> $zahlen Spalten mit Beträgen: eine reine Zahl (auch negativ) bleibt dort eine Zahl
	 */
	public static function zeile(array $felder, array $zahlen = []): string {
		$teile = [];
		foreach ($felder as $i => $f) {
			// Erst Zeilenumbrüche ersetzen, dann prüfen: sonst würde aus "\n=…" ein " =…" ohne Schutz
			$f = str_replace(["\r\n", "\r", "\n"], ' ', (string)$f);
			$istZahl = in_array($i, $zahlen, true) && preg_match('/^-?\d+([.,]\d+)?$/D', $f) === 1;
			if (!$istZahl && self::formelGefahr($f)) {
				$f = "'" . $f;
			}
			$teile[] = (strpbrk($f, ";\"'") !== false || $f !== trim($f)) ? '"' . str_replace('"', '""', $f) . '"' : $f;
		}
		return implode(';', $teile) . "\r\n";
	}

	/** Beginnt die Zelle (auch nach Leerraum) mit = + - @, oder direkt mit Tab oder CR? */
	private static function formelGefahr(string $f): bool {
		if ($f === '') {
			return false;
		}
		if (strpbrk($f[0], "=+-@\t\r") !== false) {
			return true;
		}
		$kern = ltrim($f, " \t\x0B\f\0");
		return $kern !== '' && strpbrk($kern[0], '=+-@') !== false;
	}
}
