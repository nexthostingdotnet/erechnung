<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Abgerufene Mail (nur Kopfdaten; Inhalt liegt – wenn eingeschaltet – als .eml in der Ablage).
 *
 * @method int getPostfachId()
 * @method void setPostfachId(int $v)
 * @method string getMsgidHash()
 * @method void setMsgidHash(string $v)
 * @method int getUid()
 * @method void setUid(int $v)
 * @method string|null getAbsender()
 * @method void setAbsender(?string $v)
 * @method string|null getBetreff()
 * @method void setBetreff(?string $v)
 * @method int|null getDatum()
 * @method void setDatum(?int $v)
 * @method int|null getEmlFileId()
 * @method void setEmlFileId(?int $v)
 * @method int getAnhaenge()
 * @method void setAnhaenge(int $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method int getErstellt()
 * @method void setErstellt(int $v)
 */
class Mail extends Eintrag {
	protected int $postfachId = 0;
	protected string $msgidHash = '';
	protected int $uid = 0;
	protected ?string $absender = null;
	protected ?string $betreff = null;
	protected ?int $datum = null;
	protected ?int $emlFileId = null;
	protected int $anhaenge = 0;
	protected string $status = 'neu';
	protected int $erstellt = 0;

	public function __construct() {
		foreach (['postfachId', 'uid', 'datum', 'emlFileId', 'anhaenge', 'erstellt'] as $f) {
			$this->addType($f, 'integer');
		}
	}
}
