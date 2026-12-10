<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Rolle>
 */
class RolleMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_rolle', Rolle::class);
	}

	/** @return list<Rolle> */
	public function fuerAblage(int $ablageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->orderBy('id');
		return $this->findEntities($qb);
	}

	/** @return list<Rolle> */
	public function alle(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		return $this->findEntities($qb);
	}

	/**
	 * Rollen eines Nutzers direkt oder über seine Gruppen.
	 *
	 * @param list<string> $gruppen
	 * @return list<Rolle>
	 */
	public function fuerNutzer(string $uid, array $gruppen): array {
		$qb = $this->db->getQueryBuilder();
		$bedingung = $qb->expr()->andX(
			$qb->expr()->eq('typ', $qb->createNamedParameter('user')),
			$qb->expr()->eq('wer', $qb->createNamedParameter($uid)),
		);
		if ($gruppen !== []) {
			$bedingung = $qb->expr()->orX($bedingung, $qb->expr()->andX(
				$qb->expr()->eq('typ', $qb->createNamedParameter('group')),
				$qb->expr()->in('wer', $qb->createNamedParameter($gruppen, IQueryBuilder::PARAM_STR_ARRAY)),
			));
		}
		$qb->select('*')->from($this->getTableName())->where($bedingung);
		return $this->findEntities($qb);
	}

	public function loescheWer(string $typ, string $wer): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('typ', $qb->createNamedParameter($typ)))
			->andWhere($qb->expr()->eq('wer', $qb->createNamedParameter($wer)));
		$qb->executeStatement();
	}
}
