<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Eingang;

use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\Lieferant;
use OCA\ERechnung\Db\LieferantMapper;
use OCP\DB\Exception as DbFehler;

/**
 * Lieferant zuordnen oder anlegen. Schlüssel: USt-ID, sonst Steuernummer, sonst normalisierter Name.
 */
class LieferantService {
	private const RECHTSFORMEN = ['gmbh & co kg', 'gmbh & co. kg', 'gmbh', 'ug haftungsbeschraenkt', 'ug', 'ag', 'kg', 'ohg', 'gbr', 'e k', 'ek', 'ev', 'e v', 'mbh', 'ltd', 'limited', 'inc', 'llc', 'sarl', 'sas', 'srl', 'bv', 'nv', 'sa', 'ab', 'as', 'oy', 'aps', 'spa', 'sp z o o'];

	public function __construct(
		private LieferantMapper $mapper,
	) {
	}

	public static function schluessel(?string $ustId, ?string $steuernr, ?string $name): ?string {
		$u = $ustId === null ? '' : strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $ustId));
		if ($u !== '') {
			return 'ust:' . $u;
		}
		$s = $steuernr === null ? '' : (string)preg_replace('/[^0-9A-Za-z]/', '', $steuernr);
		if ($s !== '') {
			return 'st:' . strtoupper($s);
		}
		$n = self::normalName($name ?? '');
		return $n === '' ? null : 'name:' . $n;
	}

	public static function normalName(string $name): string {
		$n = mb_strtolower($name, 'UTF-8');
		$n = strtr($n, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
		$n = (string)preg_replace('/[^\p{L}\p{N}& ]+/u', ' ', $n);
		$n = trim((string)preg_replace('/\s+/', ' ', $n));
		foreach (self::RECHTSFORMEN as $rf) {
			if (str_ends_with($n, ' ' . $rf)) {
				$n = trim(substr($n, 0, -strlen($rf) - 1));
				break;
			}
		}
		return mb_substr($n, 0, 180, 'UTF-8');
	}

	public function zuordnen(int $ablageId, ?string $ustId, ?string $steuernr, ?string $name): ?Lieferant {
		$k = self::schluessel($ustId, $steuernr, $name);
		if ($k === null) {
			return null;
		}
		$l = $this->mapper->mitSchluessel($ablageId, $k);
		if ($l !== null) {
			return $l;
		}
		$l = new Lieferant();
		$l->setAblageId($ablageId);
		$l->setSchluessel($k);
		$l->setName(mb_substr($name ?? $ustId ?? $steuernr ?? '?', 0, 300, 'UTF-8'));
		$l->setUstId($ustId === null ? null : mb_substr($ustId, 0, 60));
		$l->setSteuernr($steuernr === null ? null : mb_substr($steuernr, 0, 60));
		$l->setOrdnername(Ablagepfad::ordnername($name ?? $ustId ?? 'Unbekannt'));
		try {
			return $this->mapper->insert($l);
		} catch (DbFehler $e) {
			// gleichzeitig angelegt
			if ($e->getReason() === DbFehler::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return $this->mapper->mitSchluessel($ablageId, $k);
			}
			throw $e;
		}
	}

	/**
	 * True, wenn die IBAN von der zuletzt bestätigten abweicht (Warnzeichen für Rechnungsbetrug). Merkt sich nichts.
	 *
	 * Sicherheit-6 Nr. 135: Früher merkte schon der Eingang die IBAN. Eine Fälschung mit Täter-IBAN löste die Warnung
	 * aus und wurde abgelehnt; die zweite Fälschung kam dann ohne Warnung, und die nächste echte Rechnung bekam sie.
	 */
	public function ibanNeu(Lieferant $l, ?string $iban, ?string $name = null): bool {
		if ($iban === null || $iban === '') {
			return false;
		}
		$vorher = $l->getLetzteIban();
		if ($vorher !== null) {
			return $vorher !== $iban;
		}
		// Fälschung mit anderer oder fehlender USt-ID: gilt als neuer Lieferant. Trägt ein bekannter Lieferant denselben
		// Namen und wurde an eine andere IBAN bezahlt, trotzdem warnen.
		$n = self::normalName($name ?? $l->getName());
		if ($n === '') {
			return false;
		}
		$abweichend = false;
		foreach ($this->mapper->mitIban($l->getAblageId()) as $anderer) {
			if ($anderer->getId() !== $l->getId() && self::normalName($anderer->getName()) === $n) {
				if ($anderer->getLetzteIban() === $iban) {
					return false;
				}
				$abweichend = true;
			}
		}
		return $abweichend;
	}

	/** IBAN eines freigegebenen oder bezahlten Belegs als bekannt merken (StatusService). */
	public function ibanBestaetigen(Beleg $b): void {
		$iban = $b->getIban();
		$id = $b->getLieferantId();
		if ($iban === null || $iban === '' || $id === null) {
			return;
		}
		$l = $this->mapper->finde($id);
		if ($l === null || $l->getAblageId() !== $b->getAblageId() || $l->getLetzteIban() === $iban) {
			return;
		}
		$l->setLetzteIban($iban);
		$this->mapper->update($l);
	}
}
