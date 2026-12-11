<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCP\IUserManager;

/**
 * Anzeigename zu einer Nutzer-ID. Gespeichert wird immer die ID (stabil, auch wenn jemand umbenannt wird); die
 * Oberfläche zeigt den Anzeigenamen, den der Server liefert. Gelöschte Nutzer: die ID.
 */
class Anzeigenamen {
	/** @var array<string, string> */
	private array $merk = [];

	public function __construct(
		private IUserManager $nutzer,
	) {
	}

	public function fuer(?string $uid): ?string {
		if ($uid === null || $uid === '') {
			return null;
		}
		if (!isset($this->merk[$uid])) {
			$name = $this->nutzer->get($uid)?->getDisplayName();
			$this->merk[$uid] = $name === null || trim($name) === '' ? $uid : $name;
		}
		return $this->merk[$uid];
	}
}
