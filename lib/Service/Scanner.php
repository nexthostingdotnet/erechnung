<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\IMimeTypeLoader;
use OCP\Files\IRootFolder;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Altbestand: XML- und PDF-Dateien in Blöcken nach file id durchgehen und die Metadaten neu erzeugen lassen
 * (MetadatenListener setzt dabei „erechnung-format“). Fortschritt in scan_stand.
 */
class Scanner {
	public function __construct(
		private IDBConnection $db,
		private IMimeTypeLoader $mime,
		private IRootFolder $root,
		private IFilesMetadataManager $metadaten,
		private Einstellungen $einstellungen,
		private LoggerInterface $log,
	) {
	}

	/** @return array{fertig: bool, stand: int, bearbeitet: int} */
	public function schritt(int $grenze, ?string $nurNutzer = null): array {
		$stand = $this->einstellungen->scanStand();
		$typen = [];
		foreach (['application/xml', 'text/xml', 'application/pdf'] as $m) {
			if ($this->mime->exists($m)) {
				$typen[] = $this->mime->getId($m);
			}
		}
		if ($typen === []) {
			return ['fertig' => true, 'stand' => $stand, 'bearbeitet' => 0];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('fileid')->from('filecache')
			->where($qb->expr()->in('mimetype', $qb->createNamedParameter($typen, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->gt('fileid', $qb->createNamedParameter($stand, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->like('path', $qb->createNamedParameter('files/%')))
			->orderBy('fileid')->setMaxResults($grenze);
		$r = $qb->executeQuery();
		$ids = [];
		while (($z = $r->fetch()) !== false) {
			$ids[] = (int)$z['fileid'];
		}
		$r->closeCursor();
		$n = 0;
		foreach ($ids as $id) {
			$stand = $id;
			try {
				$node = $nurNutzer === null ? $this->root->getFirstNodeById($id) : $this->root->getUserFolder($nurNutzer)->getFirstNodeById($id);
				if ($node instanceof File) {
					$this->metadaten->refreshMetadata($node, IFilesMetadataManager::PROCESS_LIVE | IFilesMetadataManager::PROCESS_BACKGROUND);
					$n++;
				}
			} catch (\Throwable $e) {
				$this->log->debug('E-Rechnung: Scan Datei {id} übersprungen', ['id' => $id, 'grund' => $e::class]);
			}
		}
		$fertig = count($ids) < $grenze;
		$this->einstellungen->scanStandSetzen($fertig ? 0 : $stand);
		return ['fertig' => $fertig, 'stand' => $stand, 'bearbeitet' => $n];
	}
}
