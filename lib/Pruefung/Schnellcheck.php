<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\Format\Erkennung;
use OCA\ERechnung\Modell\Betrag;
use OCA\ERechnung\Modell\Rechnung;

/**
 * Lokale Plausibilitätsprüfung (gratis, ohne Netz): Pflichtangaben, Rechenprobe, Fälligkeit, IBAN-Prüfziffer.
 * Mit Plus zusätzlich die gepflegten Codelisten der EN 16931 (Codelisten, Inhaltspaket vom Lizenzserver, lokal geprüft).
 * Ergebnis heißt überall „Auffälligkeiten“, nie „gültig“ – die Normprüfung macht der Prüfdienst.
 * Jede Auffälligkeit ist ein fester Code mit BT-Nummer und Werten; den Text setzt die Oberfläche in der Sprache des Nutzers.
 *
 * @psalm-type Auffaelligkeit = array{code: string, stufe: 'warnung'|'hinweis', feld: ?string, soll?: ?string, ist?: ?string}
 */
final class Schnellcheck {
	/** Toleranz je Rechenschritt: 1 Cent (in Zehntausendsteln) */
	private const TOLERANZ = 100;

	public function __construct(
		private ?Codelisten $codelisten = null,
	) {
	}

	/** @return list<Auffaelligkeit> */
	public function pruefe(Rechnung $r, Erkennung $e): array {
		$a = [];
		$hinweis = static function (string $code, ?string $feld = null) use (&$a): void {
			$a[] = ['code' => $code, 'stufe' => 'hinweis', 'feld' => $feld];
		};
		$warnung = static function (string $code, ?string $feld, ?string $soll = null, ?string $ist = null) use (&$a): void {
			$eintrag = ['code' => $code, 'stufe' => 'warnung', 'feld' => $feld];
			if ($soll !== null || $ist !== null) {
				$eintrag['soll'] = $soll;
				$eintrag['ist'] = $ist;
			}
			$a[] = $eintrag;
		};

		if ($e->eingeschraenkt()) {
			$hinweis('altes_format');
			return $a;
		}
		if ($e->nurBuchungshilfe()) {
			$hinweis('nur_buchungshilfe', 'BT-24');
		}

		// Pflichtangaben
		$pflicht = [
			['nummer', 'BT-1', $r->nummer],
			['datum', 'BT-2', $r->datum],
			['belegtyp', 'BT-3', $r->belegtyp],
			['waehrung', 'BT-5', $r->waehrung],
			['verkaeufer', 'BT-27', $r->verkaeufer['name']],
			['kaeufer', 'BT-44', $r->kaeufer['name']],
		];
		foreach ($pflicht as [$was, $feld, $wert]) {
			if ($wert === null) {
				$warnung('fehlt_' . $was, $feld);
			}
		}
		if ($r->verkaeufer['ust_id'] === null && $r->verkaeufer['steuernr'] === null && ($r->steuervertreter['ust_id'] ?? null) === null) {
			$warnung('fehlt_steuerkennung', 'BT-31');
		}
		if ($r->positionen === [] && !$e->nurBuchungshilfe()) {
			$warnung('fehlt_position', 'BG-25');
		}
		if ($r->datum !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $r->datum) !== 1) {
			$warnung('datum_ungueltig', 'BT-2', null, $r->datum);
		}

		// Beträge lesbar?
		$s = $r->summen;
		foreach (['positionen' => 'BT-106', 'netto' => 'BT-109', 'brutto' => 'BT-112', 'zahlbetrag' => 'BT-115'] as $k => $feld) {
			$w = $r->summen[$k];
			if ($w !== null && Betrag::lies($w) === null) {
				$warnung('betrag_ungueltig', $feld, null, $w);
			}
		}

		// Rechenprobe
		$bt106 = Betrag::lies($s['positionen']);
		$bt107 = Betrag::lies($s['abschlaege']) ?? 0;
		$bt108 = Betrag::lies($s['zuschlaege']) ?? 0;
		$bt109 = Betrag::lies($s['netto']);
		$bt110 = Betrag::lies($s['steuer']) ?? 0;
		$bt112 = Betrag::lies($s['brutto']);
		$bt113 = Betrag::lies($s['vorausbezahlt']) ?? 0;
		$bt114 = Betrag::lies($s['rundung']) ?? 0;
		$bt115 = Betrag::lies($s['zahlbetrag']);

		if ($r->positionen !== [] && !$r->positionenGekuerzt && $bt106 !== null) {
			$summe = 0;
			$lesbar = true;
			foreach ($r->positionen as $p) {
				// EXTENDED: Gruppen- und Informationszeilen zählen nicht zur Summe, nur Detailzeilen
				if ($p['art'] !== null && strtoupper($p['art']) !== 'DETAIL') {
					continue;
				}
				$n = Betrag::lies($p['netto']);
				if ($n === null) {
					$lesbar = false;
					break;
				}
				$summe += $n;
			}
			if ($lesbar && abs($summe - $bt106) > self::TOLERANZ) {
				$warnung('summe_positionen', 'BT-106', Betrag::zweiStellen($summe), Betrag::zweiStellen($bt106));
			}
		}
		if ($bt106 !== null && $bt109 !== null && abs($bt106 - $bt107 + $bt108 - $bt109) > self::TOLERANZ) {
			$warnung('summe_netto', 'BT-109', Betrag::zweiStellen($bt106 - $bt107 + $bt108), Betrag::zweiStellen($bt109));
		}
		if ($bt109 !== null && $bt112 !== null && abs($bt109 + $bt110 - $bt112) > self::TOLERANZ) {
			$warnung('summe_brutto', 'BT-112', Betrag::zweiStellen($bt109 + $bt110), Betrag::zweiStellen($bt112));
		}
		if ($bt112 !== null && $bt115 !== null && abs($bt112 - $bt113 + $bt114 - $bt115) > self::TOLERANZ) {
			$warnung('summe_zahlbetrag', 'BT-115', Betrag::zweiStellen($bt112 - $bt113 + $bt114), Betrag::zweiStellen($bt115));
		}

		// Steueraufstellung
		if ($r->steuern !== []) {
			$summeSteuer = 0;
			$summeBasis = 0;
			$lesbar = true;
			foreach ($r->steuern as $st) {
				$basis = Betrag::lies($st['basis']);
				$betrag = Betrag::lies($st['betrag']);
				$satz = Betrag::lies($st['satz']);
				if ($basis === null || $betrag === null) {
					$lesbar = false;
					continue;
				}
				$summeSteuer += $betrag;
				$summeBasis += $basis;
				if ($satz !== null) {
					// basis × satz / 100, beide in Zehntausendsteln (Gleitkomma nur für dieses eine Produkt, Ergebnis gerundet)
					$genau = Betrag::runde2((int)round((float)$basis * (float)$satz / (100.0 * Betrag::SKALA)));
					if (abs($genau - $betrag) > self::TOLERANZ) {
						$warnung('steuer_zeile', 'BT-117', Betrag::zweiStellen($genau), Betrag::zweiStellen($betrag));
					}
				}
			}
			$tol = self::TOLERANZ * max(1, count($r->steuern));
			if ($lesbar && $s['steuer'] !== null && abs($summeSteuer - $bt110) > $tol) {
				$warnung('summe_steuer', 'BT-110', Betrag::zweiStellen($summeSteuer), Betrag::zweiStellen($bt110));
			}
			if ($lesbar && $bt109 !== null && abs($summeBasis - $bt109) > $tol) {
				$warnung('summe_basis', 'BT-116', Betrag::zweiStellen($summeBasis), Betrag::zweiStellen($bt109));
			}
		}

		// Fälligkeit
		if ($r->faellig !== null && $r->datum !== null
			&& preg_match('/^\d{4}-\d{2}-\d{2}$/D', $r->faellig) === 1 && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $r->datum) === 1
			&& strcmp($r->faellig, $r->datum) < 0) {
			$warnung('faellig_vor_datum', 'BT-9', $r->datum, $r->faellig);
		}

		// IBAN
		foreach ($r->zahlung['konten'] as $k) {
			$iban = $k['iban'];
			if ($iban !== null && Iban::siehtAusWieIban($iban) && !Iban::gueltig($iban)) {
				$warnung('iban_pruefziffer', 'BT-84', null, Iban::anzeigen($iban));
			}
		}

		// Codes gegen die gepflegten Codelisten (nur mit Plus und gültigem Paket)
		$this->codelisten?->pruefe($r, \Closure::fromCallable($warnung));
		return $a;
	}
}
