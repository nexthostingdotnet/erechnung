<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Sperre>
 */
class SperreMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_sperre', Sperre::class);
	}

	public function mitDatei(int $fileId): ?Sperre {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		return $this->einer($qb);
	}

	/** Gibt es irgendwo eine wirksame Sperre? (Abkürzung für die Speicherhülle: ohne Sperren keine weiteren Abfragen) */
	public function gibtWirksame(string $heute): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->isNull('aufgehoben_am'))
			->andWhere($qb->expr()->gte('gesperrt_bis', $qb->createNamedParameter($heute)))
			->setMaxResults(1);
		$r = $qb->executeQuery();
		$da = $r->fetchOne() !== false;
		$r->closeCursor();
		return $da;
	}

	/**
	 * Liegt unter dem Ordner mit der fileid $ordnerId eine wirksam gesperrte Datei?
	 *
	 * Speicher und Pfad des Ordners kommen aus seinem eigenen filecache-Eintrag, nicht aus dem Pfad, den ein
	 * Speicher-Jail (Freigabe, Team-Ordner) nach außen zeigt. Damit gilt die Prüfung in jedem Speicher gleich.
	 */
	public function wirksameUnter(int $ordnerId, string $heute): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('storage', 'path')->from('filecache')
			->where($qb->expr()->eq('fileid', $qb->createNamedParameter($ordnerId, IQueryBuilder::PARAM_INT)));
		$r = $qb->executeQuery();
		$ordner = $r->fetch();
		$r->closeCursor();
		if (!is_array($ordner)) {
			return false;
		}
		$pfad = (string)$ordner['path'];
		$qb = $this->db->getQueryBuilder();
		$qb->select('s.id')->from($this->getTableName(), 's')
			->innerJoin('s', 'filecache', 'f', $qb->expr()->eq('f.fileid', 's.file_id'))
			->where($qb->expr()->eq('f.storage', $qb->createNamedParameter((int)$ordner['storage'], IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('s.aufgehoben_am'))
			->andWhere($qb->expr()->gte('s.gesperrt_bis', $qb->createNamedParameter($heute)))
			->setMaxResults(1);
		if ($pfad !== '') {
			$qb->andWhere($qb->expr()->like('f.path', $qb->createNamedParameter($this->db->escapeLikeParameter($pfad) . '/%')));
		}
		$r = $qb->executeQuery();
		$da = $r->fetchOne() !== false;
		$r->closeCursor();
		return $da;
	}

	/** @return list<Sperre> */
	public function block(int $nachId, int $grenze): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->gt('id', $qb->createNamedParameter($nachId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('aufgehoben_am'))
			->orderBy('id')->setMaxResults($grenze);
		return $this->findEntities($qb);
	}

	/** @return list<Sperre> */
	public function fuerAblage(int $ablageId, int $grenze = 500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults($grenze);
		return $this->findEntities($qb);
	}
}
