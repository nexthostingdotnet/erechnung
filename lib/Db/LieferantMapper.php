<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Lieferant>
 */
class LieferantMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_lieferant', Lieferant::class);
	}

	public function mitSchluessel(int $ablageId, string $schluessel): ?Lieferant {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('schluessel', $qb->createNamedParameter($schluessel)));
		return $this->einer($qb);
	}

	/**
	 * Lieferanten einer Ablage mit bestätigter IBAN.
	 *
	 * @return list<Lieferant>
	 */
	public function mitIban(int $ablageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('letzte_iban'));
		return $this->findEntities($qb);
	}
}
