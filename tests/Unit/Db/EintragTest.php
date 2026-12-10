<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Db;

use OCA\ERechnung\Db\Rolle;
use PHPUnit\Framework\TestCase;

/**
 * Felder mit Vorgabewert müssen beim Einfügen mitgehen (Klicktest: Rolle „user“ fehlte im INSERT).
 */
class EintragTest extends TestCase {
	public function testVorgabewerteWerdenVorgemerkt(): void {
		$r = new Rolle();
		$r->setAblageId(1);
		$r->setTyp('user');
		$r->setWer('anna');
		$r->setRolle('leser');
		// Entity::setter() merkt typ und rolle nicht vor, weil sie der Vorgabe entsprechen
		$this->assertArrayNotHasKey('typ', $r->getUpdatedFields());

		$r->alleFelderVormerken();
		$felder = $r->getUpdatedFields();
		foreach (['ablageId', 'typ', 'wer', 'rolle'] as $f) {
			$this->assertArrayHasKey($f, $felder, $f);
		}
		$this->assertArrayNotHasKey('id', $felder);
	}
}
