<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Basis aller Einträge der App.
 *
 * Entity::setter() merkt ein Feld nur dann als geändert vor, wenn sich der Wert vom
 * Vorgabewert der Eigenschaft unterscheidet. Ein setTyp('user') bei Vorgabe 'user'
 * landet sonst nicht im INSERT, und NOT-NULL-Spalten ohne Datenbank-Vorgabe schlagen fehl.
 * Mapper::insert() ruft deshalb vorher alleFelderVormerken() auf.
 */
abstract class Eintrag extends Entity {
	/** Alle gesetzten Felder (außer id und null-Werten) für das Einfügen vormerken. */
	public function alleFelderVormerken(): void {
		foreach (array_keys(get_object_vars($this)) as $feld) {
			if ($feld === 'id' || $feld[0] === '_' || $this->$feld === null) {
				continue;
			}
			$this->markFieldUpdated($feld);
		}
	}
}
