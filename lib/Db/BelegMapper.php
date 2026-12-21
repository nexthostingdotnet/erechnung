<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Db;

use OCA\ERechnung\Modell\Betrag;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends Mapper<Beleg>
 */
class BelegMapper extends Mapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'erechnung_beleg', Beleg::class);
	}

	public function mitDatei(int $fileId): ?Beleg {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		return $this->einer($qb);
	}

	/**
	 * Gleiche XML (inhaltlich identisch) oder gleiche Datei in derselben Ablage, ohne den Beleg selbst.
	 */
	public function gleicherInhalt(int $ablageId, string $spalte, string $sha, int $ohneId): ?Beleg {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq($spalte === 'xml' ? 'sha256_xml' : 'sha256_datei', $qb->createNamedParameter($sha)))
			->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($ohneId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->notIn('status', $qb->createNamedParameter(['dublette', 'verworfen'], IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id');
		return $this->einer($qb);
	}

	/** Gleicher Lieferant + gleiche Rechnungsnummer (normalisiert). */
	public function gleicheNummer(int $ablageId, int $lieferantId, string $nrNorm, int $ohneId): ?Beleg {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('lieferant_id', $qb->createNamedParameter($lieferantId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('rechnungsnr_norm', $qb->createNamedParameter($nrNorm)))
			->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($ohneId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->notIn('status', $qb->createNamedParameter(['dublette', 'verworfen'], IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id');
		return $this->einer($qb);
	}

	/** Möglicherweise doppelt: gleicher Lieferant, gleicher Bruttobetrag, Datum ±3 Tage. */
	public function aehnlich(int $ablageId, int $lieferantId, string $brutto, string $von, string $bis, int $ohneId): ?Beleg {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('lieferant_id', $qb->createNamedParameter($lieferantId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('brutto', $qb->createNamedParameter($brutto)))
			->andWhere($qb->expr()->gte('rechnungsdatum', $qb->createNamedParameter($von)))
			->andWhere($qb->expr()->lte('rechnungsdatum', $qb->createNamedParameter($bis)))
			->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($ohneId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->notIn('status', $qb->createNamedParameter(['dublette', 'verworfen'], IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id');
		return $this->einer($qb);
	}

	/**
	 * @param list<int> $ablagen
	 * @param array{status?: ?string, pruefung?: ?string, lieferant?: ?int, von?: ?string, bis?: ?string, suche?: ?string, faellig_bis?: ?string} $filter
	 * @return list<Beleg>
	 */
	public function liste(array $ablagen, array $filter, int $grenze = 200, int $versatz = 0): array {
		if ($ablagen === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('ablage_id', $qb->createNamedParameter($ablagen, IQueryBuilder::PARAM_INT_ARRAY)));
		$status = $filter['status'] ?? null;
		$lieferant = $filter['lieferant'] ?? null;
		$von = $filter['von'] ?? null;
		$bis = $filter['bis'] ?? null;
		if ($status !== null) {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
		if (($filter['pruefung'] ?? null) === 'fehler') {
			$qb->andWhere($qb->expr()->in('pruef_ergebnis', $qb->createNamedParameter(['fehler', 'dienst_fehler', 'unbekannt'], IQueryBuilder::PARAM_STR_ARRAY)));
		}
		if ($lieferant !== null) {
			$qb->andWhere($qb->expr()->eq('lieferant_id', $qb->createNamedParameter($lieferant, IQueryBuilder::PARAM_INT)));
		}
		if ($von !== null) {
			$qb->andWhere($qb->expr()->gte('rechnungsdatum', $qb->createNamedParameter($von)));
		}
		if ($bis !== null) {
			$qb->andWhere($qb->expr()->lte('rechnungsdatum', $qb->createNamedParameter($bis)));
		}
		$faelligBis = $filter['faellig_bis'] ?? null;
		if ($faelligBis !== null) {
			$qb->andWhere($qb->expr()->in('status', $qb->createNamedParameter(['neu', 'geprueft', 'freigegeben'], IQueryBuilder::PARAM_STR_ARRAY)))
				->andWhere($qb->expr()->isNotNull('faellig_am'))
				->andWhere($qb->expr()->lte('faellig_am', $qb->createNamedParameter($faelligBis)));
		}
		$suche = trim($filter['suche'] ?? '');
		if ($suche !== '') {
			$muster = '%' . $this->db->escapeLikeParameter(mb_strtolower($suche)) . '%';
			$oder = [
				$qb->expr()->iLike('lieferant_name', $qb->createNamedParameter($muster)),
				$qb->expr()->iLike('rechnungsnr', $qb->createNamedParameter($muster)),
			];
			// Betrag („238“, „1.234,56“): genau dieser Brutto- oder Zahlbetrag
			$betrag = Betrag::ausEingabe($suche);
			if ($betrag !== null) {
				$oder[] = $qb->expr()->eq('brutto', $qb->createNamedParameter(Betrag::zweiStellen($betrag)));
				$oder[] = $qb->expr()->eq('zahlbetrag', $qb->createNamedParameter(Betrag::zweiStellen($betrag)));
			}
			$qb->andWhere($qb->expr()->orX(...$oder));
		}
		$qb->orderBy('eingegangen_am', 'DESC')->addOrderBy('id', 'DESC')
			->setMaxResults(max(1, min(500, $grenze)))->setFirstResult(max(0, $versatz));
		return $this->findEntities($qb);
	}

	/**
	 * @param list<int> $ablagen
	 * @return array<string, int>
	 */
	public function zaehleStatus(array $ablagen): array {
		if ($ablagen === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('status')->selectAlias($qb->func()->count('id'), 'n')->from($this->getTableName())
			->where($qb->expr()->in('ablage_id', $qb->createNamedParameter($ablagen, IQueryBuilder::PARAM_INT_ARRAY)))
			->groupBy('status');
		$r = $qb->executeQuery();
		$aus = [];
		while (($z = $r->fetch()) !== false) {
			$aus[(string)$z['status']] = (int)$z['n'];
		}
		$r->closeCursor();
		return $aus;
	}

	/**
	 * Belege für den Export: Rechnungsdatum im Zeitraum, nur freigegebene/bezahlte (oder alle bis auf Dubletten).
	 *
	 * @param list<string> $status
	 * @return list<Beleg>
	 */
	public function fuerExport(int $ablageId, ?string $von, ?string $bis, array $status, bool $nurNeue): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_STR_ARRAY)));
		if ($von !== null) {
			$qb->andWhere($qb->expr()->gte('rechnungsdatum', $qb->createNamedParameter($von)));
		}
		if ($bis !== null) {
			$qb->andWhere($qb->expr()->lte('rechnungsdatum', $qb->createNamedParameter($bis)));
		}
		if ($nurNeue) {
			$qb->andWhere($qb->expr()->isNull('exportiert_am'));
		}
		$qb->orderBy('rechnungsdatum')->addOrderBy('id')->setMaxResults(20000);
		return $this->findEntities($qb);
	}

	/**
	 * Belege, die noch auf die Prüfung warten.
	 *
	 * @return list<Beleg>
	 */
	public function wartenAufPruefung(int $grenze): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('pruef_ergebnis', $qb->createNamedParameter(['wartet', 'dienst_fehler'], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->lt('pruef_versuche', $qb->createNamedParameter(6, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('art', $qb->createNamedParameter('erechnung')))
			->orderBy('id')->setMaxResults($grenze);
		return $this->findEntities($qb);
	}

	public function anzahl(int $ablageId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'n'))->from($this->getTableName())
			->where($qb->expr()->eq('ablage_id', $qb->createNamedParameter($ablageId, IQueryBuilder::PARAM_INT)));
		$r = $qb->executeQuery();
		$n = (int)$r->fetchOne();
		$r->closeCursor();
		return $n;
	}
}
