<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\Lizenz\Inhalte;
use OCA\ERechnung\Modell\Rechnung;

/**
 * Gepflegte Codelisten der EN 16931 (Inhaltspaket „codelisten“, Plus „pruefdienst“, SCHNITTSTELLE 3.15): Belegart,
 * Währung, Zahlungsart, Steuerkategorie, Befreiungsgrund, Einheit, Land. Mit Plus prüft der lokale Schnellcheck jeden
 * Code gegen die aktuelle Liste; ohne Plus oder ohne gültiges Paket prüft er wie bisher nur, ob Angaben fehlen.
 *
 * @psalm-api
 */
class Codelisten {
	public const PAKET = 'codelisten';
	/** Listen, die jedes Paket haben muss (weitere bekannte dürfen dazukommen) */
	private const PFLICHT = ['belegtyp_rechnung', 'belegtyp_gutschrift', 'waehrung', 'land', 'zahlungsart', 'steuerkategorie', 'befreiung', 'einheit'];
	private const BEKANNT = [...self::PFLICHT, 'steuerzeitpunkt', 'abschlag_grund', 'zuschlag_grund', 'mime', 'eas', 'icd'];

	/** @var array<string, array<string, true>>|false|null false = kein Paket (für diesen Prozess gemerkt) */
	private array|false|null $listen = null;

	public function __construct(
		private ?Inhalte $inhalte = null,
	) {
	}

	/**
	 * Strenge Form des Pakets: {quelle, listen: {name: [code, …]}}, nur bekannte Listen, nur einfache Codes.
	 *
	 * @param array<array-key, mixed> $inhalt
	 */
	public static function inhaltGueltig(array $inhalt): bool {
		if (array_keys($inhalt) !== ['quelle', 'listen'] || !is_string($inhalt['quelle']) || $inhalt['quelle'] === '' || strlen($inhalt['quelle']) > 100
			|| !is_array($inhalt['listen']) || array_is_list($inhalt['listen'])) {
			return false;
		}
		$namen = array_keys($inhalt['listen']);
		if (array_diff(self::PFLICHT, $namen) !== [] || array_diff($namen, self::BEKANNT) !== []) {
			return false;
		}
		foreach ($inhalt['listen'] as $liste) {
			if (!is_array($liste) || !array_is_list($liste) || $liste === [] || count($liste) > 5000) {
				return false;
			}
			/** @var mixed $code */
			foreach ($liste as $code) {
				if (!is_string($code) || preg_match('#^[A-Za-z0-9][A-Za-z0-9.+/_-]{0,99}$#D', $code) !== 1) {
					return false;
				}
			}
		}
		return true;
	}

	/** Gibt es jetzt gültige Listen (Plus an, Paket gültig)? */
	public function aktiv(): bool {
		return $this->laden() !== false;
	}

	/**
	 * Alle Codes der Rechnung gegen die Listen prüfen. Ein unbekannter Code ist eine Warnung „code_unbekannt“ mit
	 * BT-Nummer und dem Code; fehlende Angaben meldet der Schnellcheck selbst.
	 *
	 * @param \Closure(string, ?string, ?string, ?string): void $warnung
	 */
	public function pruefe(Rechnung $r, \Closure $warnung): void {
		$l = $this->laden();
		if ($l === false) {
			return;
		}
		$gemeldet = [];
		$pruefen = static function (?string $wert, array $erlaubt, string $feld) use ($warnung, &$gemeldet): void {
			if ($wert === null || $wert === '' || isset($erlaubt[$wert]) || isset($gemeldet[$feld . "\n" . $wert])) {
				return;
			}
			$gemeldet[$feld . "\n" . $wert] = true;
			$warnung('code_unbekannt', $feld, null, mb_substr($wert, 0, 40));
		};
		$pruefen($r->belegtyp, $l['belegtyp_rechnung'] + $l['belegtyp_gutschrift'], 'BT-3');
		$pruefen($r->waehrung, $l['waehrung'], 'BT-5');
		$pruefen($r->steuerwaehrung, $l['waehrung'], 'BT-6');
		$pruefen($r->zahlung['art_code'], $l['zahlungsart'], 'BT-81');
		$pruefen($r->verkaeufer['anschrift']['land'], $l['land'], 'BT-40');
		$pruefen($r->kaeufer['anschrift']['land'], $l['land'], 'BT-55');
		$pruefen($r->lieferung['anschrift']['land'], $l['land'], 'BT-80');
		foreach ($r->steuern as $s) {
			$pruefen($s['kategorie'], $l['steuerkategorie'], 'BT-118');
			$pruefen($s['befreiungs_code'] !== null ? strtoupper($s['befreiungs_code']) : null, $l['befreiung'], 'BT-121');
		}
		foreach ($r->zuabschlaege as $z) {
			$pruefen($z['steuerkategorie'], $l['steuerkategorie'], $z['zuschlag'] ? 'BT-102' : 'BT-95');
		}
		foreach ($r->positionen as $p) {
			$pruefen($p['steuerkategorie'], $l['steuerkategorie'], 'BT-151');
			$pruefen($p['einheit'], $l['einheit'], 'BT-130');
		}
	}

	/** @return array<string, array<string, true>>|false */
	private function laden(): array|false {
		if ($this->listen === null) {
			$this->listen = false;
			try {
				$inhalt = $this->inhalte?->aktuell(self::PAKET);
			} catch (\Throwable) {
				$inhalt = null;
			}
			if (is_array($inhalt) && self::inhaltGueltig($inhalt)) {
				$aus = [];
				/** @var array<string, list<string>> $listen */
				$listen = $inhalt['listen'];
				foreach ($listen as $name => $codes) {
					$aus[$name] = array_fill_keys($codes, true);
				}
				$this->listen = $aus;
			}
		}
		return $this->listen;
	}
}
