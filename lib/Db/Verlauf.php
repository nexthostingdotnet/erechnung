<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Verlaufseintrag (nur anfügen, nie ändern). kette = Prüfwert über vorherigen Kettenwert + Felder dieser Zeile
 * (HMAC, siehe VerlaufService).
 *
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method int|null getBelegId()
 * @method void setBelegId(?int $v)
 * @method string|null getUid()
 * @method void setUid(?string $v)
 * @method string getAktion()
 * @method void setAktion(string $v)
 * @method string|null getAlt()
 * @method void setAlt(?string $v)
 * @method string|null getNeu()
 * @method void setNeu(?string $v)
 * @method string|null getNotiz()
 * @method void setNotiz(?string $v)
 * @method int getZeit()
 * @method void setZeit(int $v)
 * @method string getKette()
 * @method void setKette(string $v)
 */
class Verlauf extends Eintrag {
	protected int $ablageId = 0;
	protected ?int $belegId = null;
	protected ?string $uid = null;
	protected string $aktion = '';
	protected ?string $alt = null;
	protected ?string $neu = null;
	protected ?string $notiz = null;
	protected int $zeit = 0;
	protected string $kette = '';

	public function __construct() {
		$this->addType('ablageId', 'integer');
		$this->addType('belegId', 'integer');
		$this->addType('zeit', 'integer');
	}

	/**
	 * Eingabe der Kettenprüfsumme v2 (HMAC): jedes Feld längenkodiert, null unterscheidbar von '' – eindeutig.
	 * Ohne id, damit sie vor dem Einfügen berechnet werden kann.
	 */
	public function kettenTextV2(string $vorher): string {
		$aus = 'nh-erechnung-verlauf-v2';
		foreach ([$vorher, (string)$this->ablageId, $this->belegId === null ? null : (string)$this->belegId, $this->uid, $this->aktion, $this->alt, $this->neu, $this->notiz, (string)$this->zeit] as $feld) {
			$aus .= $feld === null ? '|-' : '|' . strlen($feld) . ':' . $feld;
		}
		return $aus;
	}

	/** @return array<string, mixed> */
	public function alsArray(): array {
		return ['id' => $this->getId(), 'uid' => $this->uid, 'aktion' => $this->aktion, 'alt' => $this->alt, 'neu' => $this->neu, 'notiz' => $this->notiz, 'zeit' => $this->zeit];
	}
}
