<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCP\Files\Node;
use OCP\Files\Storage\ISharedStorage;

/**
 * Freigaben mit „Download verhindern“ (Share-Attribut permissions.download = false): Die Datei darf angesehen, aber
 * nicht herausgegeben werden. Dieselbe Regel wie in Nextcloud selbst (files_sharing ViewOnly).
 */
class Freigabe {
	public static function downloadErlaubt(Node $n): bool {
		try {
			$s = $n->getStorage();
			if (!$s->instanceOfStorage(ISharedStorage::class)) {
				return true;
			}
			// Hüllen (auch die Sperre) reichen getShare() an die Freigabe durch
			$attribute = $s->getShare()->getAttributes();
		} catch (\Throwable) {
			// Im Zweifel nichts herausgeben
			return false;
		}
		return $attribute?->getAttribute('permissions', 'download') !== false;
	}
}
