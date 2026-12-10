<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Sperre einer Datei gegen Ändern und Löschen bis zum Ende der Aufbewahrungsfrist.
 *
 * @method int getFileId()
 * @method void setFileId(int $v)
 * @method int getStorageId()
 * @method void setStorageId(int $v)
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method string getGesperrtBis()
 * @method void setGesperrtBis(string $v)
 * @method string getSha256()
 * @method void setSha256(string $v)
 * @method int getGroesse()
 * @method void setGroesse(int $v)
 * @method string|null getGesetztVon()
 * @method void setGesetztVon(?string $v)
 * @method int getGesetztAm()
 * @method void setGesetztAm(int $v)
 * @method int|null getGeprueftAm()
 * @method void setGeprueftAm(?int $v)
 * @method string getPruefStand()
 * @method void setPruefStand(string $v)
 * @method string|null getAufgehobenVon()
 * @method void setAufgehobenVon(?string $v)
 * @method int|null getAufgehobenAm()
 * @method void setAufgehobenAm(?int $v)
 * @method string|null getAufgehobenGrund()
 * @method void setAufgehobenGrund(?string $v)
 */
class Sperre extends Eintrag {
	protected int $fileId = 0;
	protected int $storageId = 0;
	protected int $ablageId = 0;
	protected string $gesperrtBis = '';
	protected string $sha256 = '';
	protected int $groesse = 0;
	protected ?string $gesetztVon = null;
	protected int $gesetztAm = 0;
	protected ?int $geprueftAm = null;
	protected string $pruefStand = 'ok';
	protected ?string $aufgehobenVon = null;
	protected ?int $aufgehobenAm = null;
	protected ?string $aufgehobenGrund = null;

	public function __construct() {
		foreach (['fileId', 'storageId', 'ablageId', 'groesse', 'gesetztAm', 'geprueftAm', 'aufgehobenAm'] as $f) {
			$this->addType($f, 'integer');
		}
	}

	/** Gilt die Sperre am Tag $heute (JJJJ-MM-TT)? */
	public function wirkt(string $heute): bool {
		return $this->aufgehobenAm === null && strcmp($this->gesperrtBis, $heute) >= 0;
	}

	/** @return array<string, mixed> */
	public function alsArray(): array {
		return [
			'id' => $this->getId(),
			'file_id' => $this->fileId,
			'ablage_id' => $this->ablageId,
			'gesperrt_bis' => $this->gesperrtBis,
			'sha256' => $this->sha256,
			'groesse' => $this->groesse,
			'gesetzt_am' => $this->gesetztAm,
			'geprueft_am' => $this->geprueftAm,
			'pruef_stand' => $this->pruefStand,
			'aufgehoben_von' => $this->aufgehobenVon,
			'aufgehoben_am' => $this->aufgehobenAm,
			'aufgehoben_grund' => $this->aufgehobenGrund,
		];
	}
}
