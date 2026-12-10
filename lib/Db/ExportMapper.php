<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Export>
 */
class ExportMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_export', Export::class);
	}

	/** @return list<Export> */
	public function fuerAblage(int $ablageId, int $grenze = 50): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults($grenze);
		return $this->findEntities($qb);
	}
}
