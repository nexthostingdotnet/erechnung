<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Export\Csv;
use OCA\ERechnung\Export\ExportService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\ITempManager;
use Psr\Log\LoggerInterface;

/**
 * Alle Daten der App endgültig entfernen – NUR über „occ erechnung:entfernen --bestaetigen“, nie in einem
 * Reparaturschritt: Nextcloud führt die Uninstall-Schritte schon beim Deaktivieren aus (auch wenn es die App bei
 * einem Upgrade selbst abschaltet).
 *
 * Ablauf: je Ablage zuerst erechnung-abschluss-JJJJ-MM-TT.zip (Belege als CSV, Belege/Verlauf/Sperren/Berichte/
 * Lieferanten/Exporte/Rollen als JSON, dazu die Anker-Datei des Verlaufs) in den Ablage-Ordner schreiben, danach
 * Tabellen, Migrationseinträge, Anker-Dateien (App-Daten) und App-Einstellungen (ohne lizenz*) löschen. Die Rechnungsdateien bleiben, sind danach aber nicht mehr gesperrt.
 * Gelingt das Abschluss-ZIP einer Ablage nicht, bleibt alles stehen (lieber Reste als Datenverlust). Ist der Ordner der
 * Ablage nicht erreichbar (Konto des Besitzers gelöscht), landet das ZIP in den App-Daten statt die Entfernung zu blockieren.
 */
class Entfernen {
	public const TABELLEN = ['erechnung_mail', 'erechnung_postfach', 'erechnung_export', 'erechnung_sperre', 'erechnung_verlauf', 'erechnung_bericht', 'erechnung_beleg', 'erechnung_lieferant', 'erechnung_rolle', 'erechnung_ablage'];

	public function __construct(
		private IDBConnection $db,
		private IAppConfig $config,
		private AblageMapper $ablagen,
		private BelegMapper $belege,
		private Ordner $ordner,
		private ExportService $export,
		private ITempManager $temp,
		private ITimeFactory $zeit,
		private LoggerInterface $log,
		private IAppData $appData,
	) {
	}

	/**
	 * @param callable(string, bool): void $melde Text und ob es ein Fehler ist
	 * @return bool true, wenn alles entfernt wurde
	 */
	public function alles(callable $melde): bool {
		$alleOk = true;
		if ($this->db->tableExists('erechnung_ablage')) {
			foreach ($this->ablagen->alle() as $a) {
				try {
					$name = $this->abschluss($a);
					$melde('Abschluss ' . $a->getName() . ': ' . $name, false);
				} catch (\Throwable $e) {
					$alleOk = false;
					$melde('Abschluss für Ablage ' . $a->getId() . ' fehlgeschlagen: ' . $e->getMessage(), true);
					$this->log->error('E-Rechnung: Abschluss-ZIP fehlgeschlagen', ['exception' => $e]);
				}
			}
		}
		if (!$alleOk) {
			$melde('Nichts gelöscht, weil nicht jede Ablage gesichert werden konnte.', true);
			return false;
		}
		foreach (self::TABELLEN as $t) {
			if ($this->db->tableExists($t)) {
				$this->db->dropTable($t);
			}
		}
		// Ohne das hielte Nextcloud die Migrationen für erledigt und legte bei erneuter Installation keine Tabellen an
		$q = $this->db->getQueryBuilder();
		$q->delete('migrations')->where($q->expr()->eq('app', $q->createNamedParameter(Application::APP_ID)))->executeStatement();
		foreach ($this->config->getKeys(Application::APP_ID) as $k) {
			// Lizenzdaten verwaltet das Lizenzpaket selbst. installed_version geht mit: Beim erneuten Aktivieren gilt die
			// App dann als neu und Nextcloud legt die Tabellen wieder an.
			if (!str_starts_with($k, 'lizenz')) {
				$this->config->deleteKey(Application::APP_ID, $k);
			}
		}
		// Sicherheit-6 Nr. 148: Die Anker-Dateien des Verlaufs (App-Daten) gehören zu den gelöschten Tabellen; ihr Inhalt
		// steht im Abschluss-ZIP der jeweiligen Ablage.
		try {
			$this->appData->getFolder(VerlaufAnker::ORDNER)->delete();
		} catch (NotFoundException) {
		} catch (\Throwable $e) {
			$melde('Anker-Dateien des Verlaufs nicht gelöscht: ' . $e->getMessage(), true);
			$this->log->warning('E-Rechnung: Anker-Dateien nicht gelöscht', ['exception' => $e]);
		}
		$melde('Tabellen und Einstellungen entfernt.', false);
		return true;
	}

	/** Anker-Datei des Verlaufs einer Ablage (für das Abschluss-ZIP); null, wenn es keine gibt. */
	private function ankerInhalt(Ablage $a): ?string {
		try {
			$o = $this->appData->getFolder(VerlaufAnker::ORDNER);
			$name = VerlaufAnker::dateiname($a->getId());
			return $o->fileExists($name) ? $o->getFile($name)->getContent() : null;
		} catch (\Throwable) {
			return null;
		}
	}

	private function abschluss(Ablage $a): string {
		try {
			$ziel = $this->ordner->ablage($a);
		} catch (\Throwable) {
			// Konto des Besitzers gelöscht oder Ordner weg: Abschluss trotzdem schreiben, dann in die App-Daten
			$ziel = null;
		}
		$tmp = $this->temp->getTemporaryFile('.zip');
		if ($tmp === false) {
			throw new \RuntimeException('temp');
		}
		$zip = new \ZipArchive();
		if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
			throw new \RuntimeException('zip');
		}
		$belege = $this->belege->fuerExport($a->getId(), null, null, ['neu', 'geprueft', 'freigegeben', 'bezahlt', 'abgelehnt', 'dublette', 'verworfen'], false);
		$zip->addFromString('belege.csv', Csv::erzeuge($belege, $ziel === null ? [] : $this->export->pfade($a, $belege)));
		$belegIds = [];
		foreach (['erechnung_beleg' => 'belege', 'erechnung_verlauf' => 'verlauf', 'erechnung_sperre' => 'sperren', 'erechnung_lieferant' => 'lieferanten', 'erechnung_export' => 'exporte', 'erechnung_rolle' => 'rollen'] as $tabelle => $datei) {
			$zeilen = $this->zeilen($tabelle, 'ablage_id', [$a->getId()]);
			if ($tabelle === 'erechnung_beleg') {
				$belegIds = array_map(static fn (array $z): int => (int)$z['id'], $zeilen);
			}
			$zip->addFromString($datei . '.json', (string)json_encode($zeilen, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
		}
		$berichte = [];
		foreach (array_chunk($belegIds, 500) as $teil) {
			$berichte = array_merge($berichte, $this->zeilen('erechnung_bericht', 'beleg_id', $teil));
		}
		$zip->addFromString('berichte.json', (string)json_encode($berichte, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
		$anker = $this->ankerInhalt($a);
		if ($anker !== null) {
			$zip->addFromString('verlauf-anker.txt', $anker);
		}
		$zip->addFromString('LIESMICH.txt', 'Abschluss der App „E-Rechnungseingang“ für die Ablage „' . $a->getName() . "“.\r\nErstellt mit occ erechnung:entfernen am " . gmdate('Y-m-d H:i', $this->zeit->getTime()) . " UTC.\r\nDie Rechnungsdateien liegen weiter in der Ablage und sind nicht mehr gesperrt.\r\n");
		if (!$zip->close()) {
			throw new \RuntimeException('zip');
		}
		if ($ziel === null) {
			return $this->inAppDaten($a, $tmp);
		}
		$name = $this->ordner->freierName($ziel, 'erechnung-abschluss-' . gmdate('Y-m-d', $this->zeit->getTime()) . '.zip');
		$f = fopen($tmp, 'r');
		if ($f === false) {
			throw new \RuntimeException('temp');
		}
		try {
			$ziel->newFile($name, $f);
		} finally {
			// newFile() schließt den Strom selbst (Klicktest: „fclose(): not a valid stream resource“)
			/** @psalm-suppress RedundantCondition Psalm kennt das Schließen in newFile() nicht */
			if (is_resource($f)) {
				fclose($f);
			}
			@unlink($tmp);
		}
		return $name;
	}

	/** Abschluss einer Ablage ohne erreichbaren Ordner: in appdata_<instanz>/erechnung/abschluss (bleibt nach dem Entfernen). */
	private function inAppDaten(Ablage $a, string $tmp): string {
		$inhalt = file_get_contents($tmp);
		@unlink($tmp);
		if ($inhalt === false) {
			throw new \RuntimeException('temp');
		}
		try {
			$o = $this->appData->getFolder('abschluss');
		} catch (NotFoundException) {
			$o = $this->appData->newFolder('abschluss');
		}
		$name = 'ablage-' . $a->getId() . '-abschluss-' . gmdate('Y-m-d-His', $this->zeit->getTime()) . '.zip';
		$o->newFile($name, $inhalt);
		return 'appdata_<instanz>/' . Application::APP_ID . '/abschluss/' . $name . ' (Ordner der Ablage nicht erreichbar)';
	}

	/**
	 * @param list<int> $werte
	 * @return list<array<string, mixed>>
	 */
	private function zeilen(string $tabelle, string $spalte, array $werte): array {
		if ($werte === [] || !$this->db->tableExists($tabelle)) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($tabelle)->where($qb->expr()->in($spalte, $qb->createNamedParameter($werte, IQueryBuilder::PARAM_INT_ARRAY)))->orderBy('id');
		$r = $qb->executeQuery();
		$aus = [];
		while (($z = $r->fetch()) !== false) {
			// Postfach-Zugangsdaten nie ins ZIP (Sicherheit-6 Nr. 148: die Spalte heißt passwort_enc)
			unset($z['passwort_enc'], $z['passwort']);
			$aus[] = $z;
		}
		$r->closeCursor();
		return $aus;
	}
}
