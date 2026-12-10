<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Ein Beleg im Eingang (eine Datei = ein Beleg). Kernfelder aus der Rechnung für Liste, Suche, Doppel-Erkennung, Export.
 *
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method int getFileId()
 * @method void setFileId(int $v)
 * @method string getArt()
 * @method void setArt(string $v)
 * @method string|null getFormat()
 * @method void setFormat(?string $v)
 * @method string|null getProfil()
 * @method void setProfil(?string $v)
 * @method string getQuelle()
 * @method void setQuelle(string $v)
 * @method int|null getMailId()
 * @method void setMailId(?int $v)
 * @method string getSha256Datei()
 * @method void setSha256Datei(string $v)
 * @method string|null getSha256Xml()
 * @method void setSha256Xml(?string $v)
 * @method int|null getLieferantId()
 * @method void setLieferantId(?int $v)
 * @method string|null getLieferantName()
 * @method void setLieferantName(?string $v)
 * @method string|null getLieferantUstId()
 * @method void setLieferantUstId(?string $v)
 * @method string|null getRechnungsnr()
 * @method void setRechnungsnr(?string $v)
 * @method string|null getRechnungsnrNorm()
 * @method void setRechnungsnrNorm(?string $v)
 * @method string|null getBelegtyp()
 * @method void setBelegtyp(?string $v)
 * @method string|null getRechnungsdatum()
 * @method void setRechnungsdatum(?string $v)
 * @method string|null getFaelligAm()
 * @method void setFaelligAm(?string $v)
 * @method string|null getWaehrung()
 * @method void setWaehrung(?string $v)
 * @method string|null getNetto()
 * @method void setNetto(?string $v)
 * @method string|null getSteuer()
 * @method void setSteuer(?string $v)
 * @method string|null getBrutto()
 * @method void setBrutto(?string $v)
 * @method string|null getZahlbetrag()
 * @method void setZahlbetrag(?string $v)
 * @method string|null getKaeuferReferenz()
 * @method void setKaeuferReferenz(?string $v)
 * @method string|null getBestellnr()
 * @method void setBestellnr(?string $v)
 * @method string|null getIban()
 * @method void setIban(?string $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method int|null getDubletteVon()
 * @method void setDubletteVon(?int $v)
 * @method string|null getDubletteArt()
 * @method void setDubletteArt(?string $v)
 * @method int getIbanNeu()
 * @method void setIbanNeu(int $v)
 * @method string getPruefErgebnis()
 * @method void setPruefErgebnis(string $v)
 * @method int|null getPruefZeit()
 * @method void setPruefZeit(?int $v)
 * @method int getPruefVersuche()
 * @method void setPruefVersuche(int $v)
 * @method string|null getSchnellcheck()
 * @method void setSchnellcheck(?string $v)
 * @method string|null getGeprueftVon()
 * @method void setGeprueftVon(?string $v)
 * @method int|null getGeprueftAm()
 * @method void setGeprueftAm(?int $v)
 * @method string|null getFreigegebenVon()
 * @method void setFreigegebenVon(?string $v)
 * @method int|null getFreigegebenAm()
 * @method void setFreigegebenAm(?int $v)
 * @method string|null getBezahltAm()
 * @method void setBezahltAm(?string $v)
 * @method string|null getBezahltNotiz()
 * @method void setBezahltNotiz(?string $v)
 * @method string|null getAbgelehntGrund()
 * @method void setAbgelehntGrund(?string $v)
 * @method int getEingegangenAm()
 * @method void setEingegangenAm(int $v)
 * @method int|null getExportiertAm()
 * @method void setExportiertAm(?int $v)
 * @method int getErstellt()
 * @method void setErstellt(int $v)
 * @method int getGeaendert()
 * @method void setGeaendert(int $v)
 */
class Beleg extends Eintrag {
	public const STATUS = ['neu', 'geprueft', 'freigegeben', 'bezahlt', 'abgelehnt', 'dublette', 'verworfen'];

	protected int $ablageId = 0;
	protected int $fileId = 0;
	protected string $art = 'erechnung';
	protected ?string $format = null;
	protected ?string $profil = null;
	protected string $quelle = 'ordner';
	protected ?int $mailId = null;
	protected string $sha256Datei = '';
	protected ?string $sha256Xml = null;
	protected ?int $lieferantId = null;
	protected ?string $lieferantName = null;
	protected ?string $lieferantUstId = null;
	protected ?string $rechnungsnr = null;
	protected ?string $rechnungsnrNorm = null;
	protected ?string $belegtyp = null;
	protected ?string $rechnungsdatum = null;
	protected ?string $faelligAm = null;
	protected ?string $waehrung = null;
	protected ?string $netto = null;
	protected ?string $steuer = null;
	protected ?string $brutto = null;
	protected ?string $zahlbetrag = null;
	protected ?string $kaeuferReferenz = null;
	protected ?string $bestellnr = null;
	protected ?string $iban = null;
	protected string $status = 'neu';
	protected ?int $dubletteVon = null;
	protected ?string $dubletteArt = null;
	protected int $ibanNeu = 0;
	protected string $pruefErgebnis = 'keine';
	protected ?int $pruefZeit = null;
	protected int $pruefVersuche = 0;
	protected ?string $schnellcheck = null;
	protected ?string $geprueftVon = null;
	protected ?int $geprueftAm = null;
	protected ?string $freigegebenVon = null;
	protected ?int $freigegebenAm = null;
	protected ?string $bezahltAm = null;
	protected ?string $bezahltNotiz = null;
	protected ?string $abgelehntGrund = null;
	protected int $eingegangenAm = 0;
	protected ?int $exportiertAm = null;
	protected int $erstellt = 0;
	protected int $geaendert = 0;

	public function __construct() {
		foreach (['ablageId', 'fileId', 'mailId', 'lieferantId', 'dubletteVon', 'ibanNeu', 'pruefZeit', 'pruefVersuche', 'geprueftAm', 'freigegebenAm', 'eingegangenAm', 'exportiertAm', 'erstellt', 'geaendert'] as $f) {
			$this->addType($f, 'integer');
		}
	}

	/** Betrag aus der Datenbank (decimal) einheitlich mit 2 Nachkommastellen. */
	public static function geld(?string $v): ?string {
		if ($v === null || $v === '') {
			return null;
		}
		return number_format((float)$v, 2, '.', '');
	}

	/** @return array<string, mixed> */
	public function alsListe(): array {
		return [
			'id' => $this->getId(),
			'ablage_id' => $this->ablageId,
			'file_id' => $this->fileId,
			'art' => $this->art,
			'format' => $this->format,
			'profil' => $this->profil,
			'quelle' => $this->quelle,
			'lieferant_id' => $this->lieferantId,
			'lieferant' => $this->lieferantName,
			'nummer' => $this->rechnungsnr,
			'belegtyp' => $this->belegtyp,
			'datum' => $this->rechnungsdatum,
			'faellig' => $this->faelligAm,
			'waehrung' => $this->waehrung,
			'netto' => self::geld($this->netto),
			'brutto' => self::geld($this->brutto),
			'zahlbetrag' => self::geld($this->zahlbetrag),
			'status' => $this->status,
			'pruef_ergebnis' => $this->pruefErgebnis,
			'dublette_von' => $this->dubletteVon,
			'dublette_art' => $this->dubletteArt,
			'iban_neu' => $this->ibanNeu === 1,
			'eingegangen_am' => $this->eingegangenAm,
			'exportiert_am' => $this->exportiertAm,
		];
	}

	/** @return array<string, mixed> */
	public function alsDetail(): array {
		return $this->alsListe() + [
			'ust_id' => $this->lieferantUstId,
			'steuer' => self::geld($this->steuer),
			'kaeufer_referenz' => $this->kaeuferReferenz,
			'bestellnr' => $this->bestellnr,
			'iban' => $this->iban,
			'pruef_zeit' => $this->pruefZeit,
			'schnellcheck' => $this->schnellcheck === null ? [] : (json_decode($this->schnellcheck, true) ?: []),
			'geprueft_von' => $this->geprueftVon,
			'geprueft_am' => $this->geprueftAm,
			'freigegeben_von' => $this->freigegebenVon,
			'freigegeben_am' => $this->freigegebenAm,
			'bezahlt_am' => $this->bezahltAm,
			'bezahlt_notiz' => $this->bezahltNotiz,
			'abgelehnt_grund' => $this->abgelehntGrund,
			'sha256' => $this->sha256Datei,
		];
	}
}
