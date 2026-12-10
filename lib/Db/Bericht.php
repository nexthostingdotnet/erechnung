<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Gespeicherter Prüfbericht (vom Prüfdienst, signiert) zu einer Datei bzw. einem Beleg.
 *
 * @method int|null getBelegId()
 * @method void setBelegId(?int $v)
 * @method int getFileId()
 * @method void setFileId(int $v)
 * @method string getQuelle()
 * @method void setQuelle(string $v)
 * @method string getErgebnis()
 * @method void setErgebnis(string $v)
 * @method string|null getSzenario()
 * @method void setSzenario(?string $v)
 * @method string|null getRegelwerk()
 * @method void setRegelwerk(?string $v)
 * @method string|null getMeldungen()
 * @method void setMeldungen(?string $v)
 * @method string getXmlSha256()
 * @method void setXmlSha256(string $v)
 * @method string|null getSignatur()
 * @method void setSignatur(?string $v)
 * @method string|null getUid()
 * @method void setUid(?string $v)
 * @method int getErstellt()
 * @method void setErstellt(int $v)
 */
class Bericht extends Eintrag {
	protected ?int $belegId = null;
	protected int $fileId = 0;
	protected string $quelle = 'dienst';
	protected string $ergebnis = '';
	protected ?string $szenario = null;
	protected ?string $regelwerk = null;
	protected ?string $meldungen = null;
	protected string $xmlSha256 = '';
	protected ?string $signatur = null;
	protected ?string $uid = null;
	protected int $erstellt = 0;

	public function __construct() {
		$this->addType('belegId', 'integer');
		$this->addType('fileId', 'integer');
		$this->addType('erstellt', 'integer');
	}

	/** @return array<string, mixed> */
	public function alsArray(): array {
		return [
			'id' => $this->getId(),
			'ergebnis' => $this->ergebnis,
			'szenario' => $this->szenario,
			'regelwerk' => $this->regelwerk === null ? null : json_decode($this->regelwerk, true),
			'meldungen' => $this->meldungen === null ? [] : (json_decode($this->meldungen, true) ?: []),
			'xml_sha256' => $this->xmlSha256,
			'erstellt' => $this->erstellt,
		];
	}
}
