<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Modell;

/**
 * Inhalt einer E-Rechnung nach den Begriffen der EN 16931 (BT-/BG-Nummern in den Kommentaren). Syntaxunabhängig: UBL und
 * CII werden in dieses Modell gelesen; Anzeige, Schnellcheck, Eingang, Doppel-Erkennung und Export nutzen nur dieses.
 * Beträge sind normalisierte Dezimaltexte („1234.50“), Daten ISO („2026-12-09“). Alles ist Text aus fremder Quelle und wird
 * in der Oberfläche nur als Text ausgegeben.
 *
 * @psalm-type Anschrift = array{strasse: ?string, zusatz: ?string, plz: ?string, ort: ?string, region: ?string, land: ?string}
 * @psalm-type Kontakt = array{name: ?string, telefon: ?string, email: ?string}
 * @psalm-type Partei = array{name: ?string, handelsname: ?string, kennung: ?string, register: ?string, ust_id: ?string, steuernr: ?string, e_adresse: ?string, anschrift: Anschrift, kontakt: Kontakt}
 * @psalm-type Konto = array{iban: ?string, name: ?string, bic: ?string}
 * @psalm-type Zahlung = array{art_code: ?string, art_text: ?string, verwendungszweck: ?string, konten: list<Konto>, karte: ?string, mandat: ?string, glaeubiger_id: ?string, belastetes_konto: ?string, bedingungen: ?string}
 * @psalm-type ZuAbschlag = array{zuschlag: bool, betrag: ?string, basis: ?string, prozent: ?string, grund: ?string, grund_code: ?string, steuerkategorie: ?string, steuersatz: ?string}
 * @psalm-type Steuer = array{kategorie: ?string, satz: ?string, basis: ?string, betrag: ?string, befreiungsgrund: ?string, befreiungs_code: ?string}
 * @psalm-type Summen = array{positionen: ?string, abschlaege: ?string, zuschlaege: ?string, netto: ?string, steuer: ?string, steuer_steuerwaehrung: ?string, brutto: ?string, vorausbezahlt: ?string, rundung: ?string, zahlbetrag: ?string}
 * @psalm-type Position = array{id: ?string, notiz: ?string, menge: ?string, einheit: ?string, netto: ?string, preis: ?string, preisbasis: ?string, name: ?string, beschreibung: ?string, artikelnr: ?string, kaeufer_artikelnr: ?string, steuerkategorie: ?string, steuersatz: ?string, von: ?string, bis: ?string, bestellposition: ?string, art: ?string, eltern: ?string}
 * @psalm-type Anhang = array{nr: int, id: ?string, beschreibung: ?string, url: ?string, dateiname: ?string, mime: ?string, groesse: int}
 * @psalm-type RechnungArray = array{belegtyp: ?string, nummer: ?string, datum: ?string, faellig: ?string, waehrung: ?string, steuerwaehrung: ?string, kaeufer_referenz: ?string, bestellnr: ?string, auftragsnr: ?string, vertragsnr: ?string, projekt: ?string, vorherige_rechnung: ?string, vorherige_datum: ?string, prozess: ?string, kennung: ?string, bemerkungen: list<string>, leistungsdatum: ?string, zeitraum_von: ?string, zeitraum_bis: ?string, verkaeufer: Partei, kaeufer: Partei, zahlungsempfaenger: ?Partei, steuervertreter: ?Partei, lieferung: array{name: ?string, ort_kennung: ?string, anschrift: Anschrift}, zahlung: Zahlung, zuabschlaege: list<ZuAbschlag>, steuern: list<Steuer>, summen: Summen, positionen: list<Position>, positionen_gekuerzt: bool, anhaenge: list<Anhang>}
 */
final class Rechnung {
	public const MAX_POSITIONEN = 10000;

	public ?string $belegtyp = null;          // BT-3
	public ?string $nummer = null;            // BT-1
	public ?string $datum = null;             // BT-2
	public ?string $faellig = null;           // BT-9
	public ?string $waehrung = null;          // BT-5
	public ?string $steuerwaehrung = null;    // BT-6
	public ?string $kaeuferReferenz = null;   // BT-10 (Leitweg-ID)
	public ?string $bestellnr = null;         // BT-13
	public ?string $auftragsnr = null;        // BT-14
	public ?string $vertragsnr = null;        // BT-12
	public ?string $projekt = null;           // BT-11
	public ?string $vorherigeRechnung = null; // BT-25
	public ?string $vorherigeDatum = null;    // BT-26
	public ?string $prozess = null;           // BT-23
	public ?string $kennung = null;           // BT-24
	/** @var list<string> BT-22 */
	public array $bemerkungen = [];
	public ?string $leistungsdatum = null;    // BT-72
	public ?string $zeitraumVon = null;       // BT-73
	public ?string $zeitraumBis = null;       // BT-74
	/** @var Partei BG-4 */
	public array $verkaeufer;
	/** @var Partei BG-7 */
	public array $kaeufer;
	/** @var Partei|null BG-10 */
	public ?array $zahlungsempfaenger = null;
	/** @var Partei|null BG-11 */
	public ?array $steuervertreter = null;
	/** @var array{name: ?string, ort_kennung: ?string, anschrift: Anschrift} BG-13 */
	public array $lieferung;
	/** @var Zahlung BG-16 */
	public array $zahlung;
	/** @var list<ZuAbschlag> BG-20/21 */
	public array $zuabschlaege = [];
	/** @var list<Steuer> BG-23 */
	public array $steuern = [];
	/** @var Summen BG-22 */
	public array $summen;
	/** Zahlungen an Dritte (XRechnung Extension, BG-DEX-09) in Zehntausendsteln, nur für die Rechenprobe */
	public int $drittzahlungen = 0;
	/** @var list<Position> BG-25 */
	public array $positionen = [];
	public bool $positionenGekuerzt = false;
	/** @var list<Anhang> BG-24 */
	public array $anhaenge = [];

	public function __construct() {
		$this->verkaeufer = self::leerePartei();
		$this->kaeufer = self::leerePartei();
		$this->lieferung = ['name' => null, 'ort_kennung' => null, 'anschrift' => self::leereAnschrift()];
		$this->zahlung = ['art_code' => null, 'art_text' => null, 'verwendungszweck' => null, 'konten' => [], 'karte' => null, 'mandat' => null, 'glaeubiger_id' => null, 'belastetes_konto' => null, 'bedingungen' => null];
		$this->summen = ['positionen' => null, 'abschlaege' => null, 'zuschlaege' => null, 'netto' => null, 'steuer' => null, 'steuer_steuerwaehrung' => null, 'brutto' => null, 'vorausbezahlt' => null, 'rundung' => null, 'zahlbetrag' => null];
	}

	/** @return Partei */
	public static function leerePartei(): array {
		return ['name' => null, 'handelsname' => null, 'kennung' => null, 'register' => null, 'ust_id' => null, 'steuernr' => null, 'e_adresse' => null, 'anschrift' => self::leereAnschrift(), 'kontakt' => ['name' => null, 'telefon' => null, 'email' => null]];
	}

	/** @return Anschrift */
	public static function leereAnschrift(): array {
		return ['strasse' => null, 'zusatz' => null, 'plz' => null, 'ort' => null, 'region' => null, 'land' => null];
	}

	/** Erste IBAN der Zahlungsanweisung (für Eingang und Export). */
	public function ersteIban(): ?string {
		foreach ($this->zahlung['konten'] as $k) {
			if ($k['iban'] !== null) {
				return $k['iban'];
			}
		}
		return null;
	}

	/** @return RechnungArray */
	public function alsArray(): array {
		return [
			'belegtyp' => $this->belegtyp,
			'nummer' => $this->nummer,
			'datum' => $this->datum,
			'faellig' => $this->faellig,
			'waehrung' => $this->waehrung,
			'steuerwaehrung' => $this->steuerwaehrung,
			'kaeufer_referenz' => $this->kaeuferReferenz,
			'bestellnr' => $this->bestellnr,
			'auftragsnr' => $this->auftragsnr,
			'vertragsnr' => $this->vertragsnr,
			'projekt' => $this->projekt,
			'vorherige_rechnung' => $this->vorherigeRechnung,
			'vorherige_datum' => $this->vorherigeDatum,
			'prozess' => $this->prozess,
			'kennung' => $this->kennung,
			'bemerkungen' => $this->bemerkungen,
			'leistungsdatum' => $this->leistungsdatum,
			'zeitraum_von' => $this->zeitraumVon,
			'zeitraum_bis' => $this->zeitraumBis,
			'verkaeufer' => $this->verkaeufer,
			'kaeufer' => $this->kaeufer,
			'zahlungsempfaenger' => $this->zahlungsempfaenger,
			'steuervertreter' => $this->steuervertreter,
			'lieferung' => $this->lieferung,
			'zahlung' => $this->zahlung,
			'zuabschlaege' => $this->zuabschlaege,
			'steuern' => $this->steuern,
			'summen' => $this->summen,
			'positionen' => $this->positionen,
			'positionen_gekuerzt' => $this->positionenGekuerzt,
			'anhaenge' => $this->anhaenge,
		];
	}
}
