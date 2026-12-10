<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Protokoll eines Exports (wer, wann, welcher Zeitraum, wie viele Belege).
 *
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method string getUid()
 * @method void setUid(string $v)
 * @method string getArt()
 * @method void setArt(string $v)
 * @method string|null getVon()
 * @method void setVon(?string $v)
 * @method string|null getBis()
 * @method void setBis(?string $v)
 * @method int getAnzahl()
 * @method void setAnzahl(int $v)
 * @method int|null getFileId()
 * @method void setFileId(?int $v)
 * @method int getErstellt()
 * @method void setErstellt(int $v)
 */
class Export extends Eintrag {
	protected int $ablageId = 0;
	protected string $uid = '';
	protected string $art = 'csv';
	protected ?string $von = null;
	protected ?string $bis = null;
	protected int $anzahl = 0;
	protected ?int $fileId = null;
	protected int $erstellt = 0;

	public function __construct() {
		foreach (['ablageId', 'anzahl', 'fileId', 'erstellt'] as $f) {
			$this->addType($f, 'integer');
		}
	}

	/** @return array{id: int, uid: string, art: string, von: ?string, bis: ?string, anzahl: int, erstellt: int} */
	public function alsArray(): array {
		return ['id' => $this->getId(), 'uid' => $this->uid, 'art' => $this->art, 'von' => $this->von, 'bis' => $this->bis, 'anzahl' => $this->anzahl, 'erstellt' => $this->erstellt];
	}
}
