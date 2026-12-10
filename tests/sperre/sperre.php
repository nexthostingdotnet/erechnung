<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

// Hilfe für tests/sperre/webdav.sh: Sperre direkt in der Datenbank einer Test-Nextcloud setzen oder entfernen
// (ohne Plus kann die App selbst keine Sperren setzen; bestehende Sperren wirken aber immer).
//   sudo -u nc php sperre.php <nextcloud-pfad> sperren <fileid> | entsperren <fileid> | storage <fileid>

if (PHP_SAPI !== 'cli' || $argc !== 4) {
	fwrite(STDERR, "Aufruf: sperre.php <nextcloud-pfad> sperren|entsperren|storage <fileid>\n");
	exit(2);
}
require $argv[1] . '/lib/base.php';

$db = \OCP\Server::get(\OCP\IDBConnection::class);
$fileId = (int)$argv[3];

$qb = $db->getQueryBuilder();
$qb->select('storage', 'path')->from('filecache')->where($qb->expr()->eq('fileid', $qb->createNamedParameter($fileId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)));
$r = $qb->executeQuery();
$z = $r->fetch();
$r->closeCursor();
if ($z === false) {
	fwrite(STDERR, "fileid $fileId fehlt\n");
	exit(1);
}

switch ($argv[2]) {
	case 'sperren':
		$qb = $db->getQueryBuilder();
		$qb->insert('erechnung_sperre')->values([
			'file_id' => $qb->createNamedParameter($fileId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
			'storage_id' => $qb->createNamedParameter((int)$z['storage'], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
			'ablage_id' => $qb->createNamedParameter(0, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
			'gesperrt_bis' => $qb->createNamedParameter(((int)gmdate('Y') + 10) . '-12-31'),
			'sha256' => $qb->createNamedParameter(str_repeat('0', 64)),
			'groesse' => $qb->createNamedParameter(0, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
			'gesetzt_von' => $qb->createNamedParameter('webdav-test'),
			'gesetzt_am' => $qb->createNamedParameter(time(), \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
			'pruef_stand' => $qb->createNamedParameter('ok'),
		])->executeStatement();
		echo "gesperrt: $fileId (storage {$z['storage']}, {$z['path']})\n";
		break;
	case 'entsperren':
		$qb = $db->getQueryBuilder();
		$qb->delete('erechnung_sperre')->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeStatement();
		echo "entsperrt: $fileId\n";
		break;
	case 'storage':
		echo $z['storage'] . ' ' . $z['path'] . "\n";
		break;
	default:
		fwrite(STDERR, "unbekannt: {$argv[2]}\n");
		exit(2);
}
