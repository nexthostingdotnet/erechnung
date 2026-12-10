<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\IDBConnection;

/**
 * @template-extends Mapper<Ablage>
 */
class AblageMapper extends Mapper {
	/** @var list<Ablage>|null Zwischenspeicher je Anfrage (Ablagen ändern sich selten, der Eingangs-Listener fragt oft) */
	private ?array $alle = null;

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_ablage', Ablage::class);
	}

	/** @return list<Ablage> */
	public function alle(): array {
		if ($this->alle === null) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())->orderBy('name')->addOrderBy('id');
			$this->alle = $this->findEntities($qb);
		}
		return $this->alle;
	}

	public function vergessen(): void {
		$this->alle = null;
	}

	public function mitEingang(int $folderId): ?Ablage {
		foreach ($this->alle() as $a) {
			if ($a->getEingangFileId() === $folderId) {
				return $a;
			}
		}
		return null;
	}
}
