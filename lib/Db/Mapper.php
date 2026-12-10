<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Gemeinsame Basis der Mapper: find() ohne Ausnahme, Löschen nach Spalte.
 *
 * @template T of Entity
 * @template-extends QBMapper<T>
 */
abstract class Mapper extends QBMapper {
	/** @return T|null */
	public function finde(int $id): ?Entity {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/** @return T|null */
	protected function einer(IQueryBuilder $qb): ?Entity {
		$qb->setMaxResults(1);
		$liste = $this->findEntities($qb);
		return $liste[0] ?? null;
	}

	/**
	 * Einfügen mit allen Feldern, auch solchen, die ihrem Vorgabewert entsprechen.
	 *
	 * @param T $entity
	 * @return T
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		if ($entity instanceof Eintrag) {
			$entity->alleFelderVormerken();
		}
		return parent::insert($entity);
	}

	public function loescheNach(string $spalte, int $wert): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())->where($qb->expr()->eq($spalte, $qb->createNamedParameter($wert, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
