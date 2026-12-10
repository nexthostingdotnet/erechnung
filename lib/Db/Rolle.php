<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * Rolle eines Nutzers oder einer Gruppe in einer Ablage: bearbeiter, freigeber, buchhaltung, leser.
 *
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method string getTyp()
 * @method void setTyp(string $v)
 * @method string getWer()
 * @method void setWer(string $v)
 * @method string getRolle()
 * @method void setRolle(string $v)
 */
class Rolle extends Eintrag implements \JsonSerializable {
	public const ROLLEN = ['bearbeiter', 'freigeber', 'buchhaltung', 'leser'];
	/** Rollen, die einen Platz der Lizenz belegen (Leser zählen nicht). */
	public const ARBEITEND = ['bearbeiter', 'freigeber', 'buchhaltung'];

	protected int $ablageId = 0;
	protected string $typ = 'user';
	protected string $wer = '';
	protected string $rolle = 'leser';

	public function __construct() {
		$this->addType('ablageId', 'integer');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return ['typ' => $this->typ, 'wer' => $this->wer, 'rolle' => $this->rolle];
	}
}
