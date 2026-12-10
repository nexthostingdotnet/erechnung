<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Eine Rechnungsablage: Eingangsordner + Ablageordner im Konto des Besitzers, Regeln, Rollen (eigene Tabelle).
 *
 * @method string getName()
 * @method void setName(string $v)
 * @method string getBesitzerUid()
 * @method void setBesitzerUid(string $v)
 * @method int getEingangFileId()
 * @method void setEingangFileId(int $v)
 * @method int getAblageFileId()
 * @method void setAblageFileId(int $v)
 * @method string getMuster()
 * @method void setMuster(string $v)
 * @method int getFristJahre()
 * @method void setFristJahre(int $v)
 * @method int getSperreAktiv()
 * @method void setSperreAktiv(int $v)
 * @method int getVierAugen()
 * @method void setVierAugen(int $v)
 * @method int getAutoPruefung()
 * @method void setAutoPruefung(int $v)
 * @method int getErstellt()
 * @method void setErstellt(int $v)
 */
class Ablage extends Eintrag implements \JsonSerializable {
	protected string $name = '';
	protected string $besitzerUid = '';
	protected int $eingangFileId = 0;
	protected int $ablageFileId = 0;
	protected string $muster = '';
	protected int $fristJahre = 8;
	protected int $sperreAktiv = 1;
	protected int $vierAugen = 1;
	protected int $autoPruefung = 1;
	protected int $erstellt = 0;

	public function __construct() {
		$this->addType('eingangFileId', 'integer');
		$this->addType('ablageFileId', 'integer');
		$this->addType('fristJahre', 'integer');
		$this->addType('sperreAktiv', 'integer');
		$this->addType('vierAugen', 'integer');
		$this->addType('autoPruefung', 'integer');
		$this->addType('erstellt', 'integer');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'name' => $this->name,
			'besitzer' => $this->besitzerUid,
			'eingang_file_id' => $this->eingangFileId,
			'ablage_file_id' => $this->ablageFileId,
			'muster' => $this->muster,
			'frist_jahre' => $this->fristJahre,
			'sperre_aktiv' => $this->sperreAktiv === 1,
			'vier_augen' => $this->vierAugen === 1,
			'auto_pruefung' => $this->autoPruefung === 1,
		];
	}
}
