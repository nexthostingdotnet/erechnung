<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

/**
 * IMAP-Postfach einer Ablage. Das Passwort liegt nur verschlüsselt (ICrypto) in passwort_enc und wird nie ausgegeben.
 *
 * @method int getAblageId()
 * @method void setAblageId(int $v)
 * @method string getName()
 * @method void setName(string $v)
 * @method string getHost()
 * @method void setHost(string $v)
 * @method int getPort()
 * @method void setPort(int $v)
 * @method string getTls()
 * @method void setTls(string $v)
 * @method string getBenutzer()
 * @method void setBenutzer(string $v)
 * @method string|null getPasswortEnc()
 * @method void setPasswortEnc(?string $v)
 * @method string getOrdner()
 * @method void setOrdner(string $v)
 * @method string getNachAbruf()
 * @method void setNachAbruf(string $v)
 * @method string|null getZielOrdner()
 * @method void setZielOrdner(?string $v)
 * @method int getEmlAblegen()
 * @method void setEmlAblegen(int $v)
 * @method int|null getUidvalidity()
 * @method void setUidvalidity(?int $v)
 * @method int getLetzteUid()
 * @method void setLetzteUid(int $v)
 * @method int|null getLetzterAbruf()
 * @method void setLetzterAbruf(?int $v)
 * @method string|null getLetzterFehler()
 * @method void setLetzterFehler(?string $v)
 * @method int getFehlerZaehler()
 * @method void setFehlerZaehler(int $v)
 * @method int getAktiv()
 * @method void setAktiv(int $v)
 */
class Postfach extends Eintrag implements \JsonSerializable {
	protected int $ablageId = 0;
	protected string $name = '';
	protected string $host = '';
	protected int $port = 993;
	protected string $tls = 'ssl';
	protected string $benutzer = '';
	protected ?string $passwortEnc = null;
	protected string $ordner = 'INBOX';
	/** 'verschieben' (in ziel_ordner) oder 'gelesen' (\Seen + Schlagwort $ERechnung) */
	protected string $nachAbruf = 'gelesen';
	protected ?string $zielOrdner = null;
	protected int $emlAblegen = 1;
	protected ?int $uidvalidity = null;
	protected int $letzteUid = 0;
	protected ?int $letzterAbruf = null;
	protected ?string $letzterFehler = null;
	protected int $fehlerZaehler = 0;
	protected int $aktiv = 1;

	public function __construct() {
		foreach (['ablageId', 'port', 'emlAblegen', 'uidvalidity', 'letzteUid', 'letzterAbruf', 'fehlerZaehler', 'aktiv'] as $f) {
			$this->addType($f, 'integer');
		}
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'ablage_id' => $this->ablageId,
			'name' => $this->name,
			'host' => $this->host,
			'port' => $this->port,
			'tls' => $this->tls,
			'benutzer' => $this->benutzer,
			'passwort_gesetzt' => $this->passwortEnc !== null && $this->passwortEnc !== '',
			'ordner' => $this->ordner,
			'nach_abruf' => $this->nachAbruf,
			'ziel_ordner' => $this->zielOrdner,
			'eml_ablegen' => $this->emlAblegen === 1,
			'letzter_abruf' => $this->letzterAbruf,
			'letzter_fehler' => $this->letzterFehler,
			'fehler_zaehler' => $this->fehlerZaehler,
			'aktiv' => $this->aktiv === 1,
		];
	}
}
