<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Bericht>
 */
class BerichtMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_bericht', Bericht::class);
	}

	public function letzterFuerDatei(int $fileId): ?Bericht {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC');
		return $this->einer($qb);
	}

	public function letzterFuerBeleg(int $belegId): ?Bericht {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('beleg_id', $qb->createNamedParameter($belegId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC');
		return $this->einer($qb);
	}
}
