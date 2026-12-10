<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Lieferant je Ablage. schluessel = USt-ID, sonst Steuernummer, sonst normalisierter Name.
 *
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method string getSchluessel()
 * @method void setSchluessel(string $v)
 * @method string getName()
 * @method void setName(string $v)
 * @method string|null getUstId()
 * @method void setUstId(?string $v)
 * @method string|null getSteuernr()
 * @method void setSteuernr(?string $v)
 * @method string getOrdnername()
 * @method void setOrdnername(string $v)
 * @method string|null getKreditorKonto()
 * @method void setKreditorKonto(?string $v)
 * @method string|null getLetzteIban()
 * @method void setLetzteIban(?string $v)
 */
class Lieferant extends Eintrag implements \JsonSerializable {
	protected int $ablageId = 0;
	protected string $schluessel = '';
	protected string $name = '';
	protected ?string $ustId = null;
	protected ?string $steuernr = null;
	protected string $ordnername = '';
	protected ?string $kreditorKonto = null;
	protected ?string $letzteIban = null;

	public function __construct() {
		$this->addType('ablageId', 'integer');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return ['id' => $this->getId(), 'name' => $this->name, 'ust_id' => $this->ustId, 'steuernr' => $this->steuernr, 'ordnername' => $this->ordnername];
	}
}
