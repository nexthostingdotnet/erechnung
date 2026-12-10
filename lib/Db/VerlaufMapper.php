<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Verlauf: nur anfügen. Die Kette läuft je Ablage.
 *
 * @template-extends Mapper<Verlauf>
 */
class VerlaufMapper extends Mapper {
	public const START = '0000000000000000000000000000000000000000000000000000000000000000';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_verlauf', Verlauf::class);
	}

	public function letzteKette(int $ablageId): string {
		$qb = $this->db->getQueryBuilder();
		$qb->select('kette')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults(1);
		$r = $qb->executeQuery();
		/** @var string|false|null $k */
		$k = $r->fetchOne();
		$r->closeCursor();
		return is_string($k) && $k !== '' ? $k : self::START;
	}

	public function hatAktion(int $ablageId, string $aktion): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('aktion', $qb->createNamedParameter($aktion)))
			->setMaxResults(1);
		$r = $qb->executeQuery();
		$ja = $r->fetchOne() !== false;
		$r->closeCursor();
		return $ja;
	}

	/** @return list<Verlauf> */
	public function fuerBeleg(int $belegId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('beleg_id', $qb->createNamedParameter($belegId, IQueryBuilder::PARAM_INT)))
			->orderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * In Blöcken nach id aufsteigend (für die Kettenprüfung).
	 *
	 * @return list<Verlauf>
	 */
	public function block(int $ablageId, int $nachId, int $grenze): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($nachId, IQueryBuilder::PARAM_INT)))
			->orderBy('id')->setMaxResults($grenze);
		return $this->findEntities($qb);
	}
}
