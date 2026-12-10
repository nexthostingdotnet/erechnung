<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Mail>
 *
 * @psalm-api
 */
class MailMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_mail', Mail::class);
	}

	/** Schon erfasste Mail (gleiche Message-ID bzw. Ersatzschlüssel) in diesem Postfach. */
	public function mitHash(int $postfachId, string $msgidHash): ?Mail {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('postfach_id', $qb->createNamedParameter($postfachId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('msgid_hash', $qb->createNamedParameter($msgidHash)));
		return $this->einer($qb);
	}

	/**
	 * Einträge eines Postfachs mit diesem Status (z. B. übersprungene Mails, Sicherheit-4 Nr. 100b).
	 *
	 * @return list<Mail>
	 */
	public function mitStatus(int $postfachId, string $status, int $grenze = 1000): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('postfach_id', $qb->createNamedParameter($postfachId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)))
			->orderBy('uid')
			->setMaxResults($grenze);
		return $this->findEntities($qb);
	}

	/** Einträge eines Postfachs löschen, aus denen kein Beleg entstanden ist (alles außer „verarbeitet“). */
	public function loescheOhneBeleg(int $postfachId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('postfach_id', $qb->createNamedParameter($postfachId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->neq('status', $qb->createNamedParameter('verarbeitet')));
		$qb->executeStatement();
	}

	/**
	 * Merker eines Postfachs mit diesen Stati löschen (nach einem Wechsel der UIDVALIDITY).
	 *
	 * @param list<string> $stati
	 * @return int Anzahl gelöschter Merker
	 */
	public function loescheMerker(int $postfachId, array $stati): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('postfach_id', $qb->createNamedParameter($postfachId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('status', $qb->createNamedParameter($stati, IQueryBuilder::PARAM_STR_ARRAY)));
		return $qb->executeStatement();
	}
}
