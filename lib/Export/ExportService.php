<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Export;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Export;
use OCA\ERechnung\Db\ExportMapper;
use OCA\ERechnung\Eingang\Ablagepfad;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Service\VerlaufAnker;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Export einer Ablage: CSV (Übersicht) oder Paket (ZIP mit unveränderten Originaldateien + CSV).
 * Das Paket ist der Rückfall aus PLAN-B 5.7 („Belege für DATEV (ohne Belegdaten)“): ohne DATEV-XSD kein document.xml.
 */
class ExportService {
	public const MAX_BELEGE = 5000;

	public function __construct(
		private BelegMapper $belege,
		private ExportMapper $exporte,
		private Ordner $ordner,
		private VerlaufService $verlauf,
		private ITimeFactory $zeit,
		private VerlaufAnker $anker,
	) {
	}

	/**
	 * Höchstens MAX_BELEGE + 1 Belege: Der Aufrufer lehnt mehr als MAX_BELEGE ab, statt still zu kürzen.
	 *
	 * @param list<string> $status
	 * @return list<Beleg>
	 */
	public function auswahl(Ablage $a, ?string $von, ?string $bis, array $status, bool $nurNeue): array {
		$erlaubt = array_values(array_intersect($status, ['neu', 'geprueft', 'freigegeben', 'bezahlt', 'abgelehnt']));
		if ($erlaubt === []) {
			$erlaubt = ['freigegeben', 'bezahlt'];
		}
		return array_slice($this->belege->fuerExport($a->getId(), $von, $bis, $erlaubt, $nurNeue), 0, self::MAX_BELEGE + 1);
	}

	/**
	 * Pfade der Dateien relativ zur Ablage (für CSV und ZIP).
	 *
	 * @param list<Beleg> $belege
	 * @return array<int, string>
	 */
	public function pfade(Ablage $a, array $belege): array {
		$aus = [];
		try {
			$basis = $this->ordner->ablage($a)->getPath();
		} catch (\Throwable) {
			$basis = '';
		}
		foreach ($belege as $b) {
			$d = $this->ordner->datei($a, $b->getFileId());
			if ($d !== null) {
				$p = $d->getPath();
				$aus[$b->getId()] = $basis !== '' && str_starts_with($p, $basis . '/') ? substr($p, strlen($basis) + 1) : $d->getName();
			}
		}
		return $aus;
	}

	/**
	 * Dateien für das ZIP: Name im ZIP => Datei.
	 *
	 * @param list<Beleg> $belege
	 * @param array<int, string> $pfade
	 * @return list<array{name: string, datei: \OCP\Files\File}>
	 */
	public function dateien(Ablage $a, array $belege, array $pfade): array {
		$aus = [];
		$namen = [];
		foreach ($belege as $b) {
			$d = $this->ordner->datei($a, $b->getFileId());
			if ($d === null) {
				continue;
			}
			$name = 'belege/' . implode('/', array_map([Ablagepfad::class, 'bereinige'], explode('/', $pfade[$b->getId()] ?? $d->getName())));
			while (isset($namen[$name])) {
				$name = (string)preg_replace('/(\.[^.\/]+)?$/', '_' . $b->getId() . '$1', $name, 1);
			}
			$namen[$name] = true;
			$aus[] = ['name' => $name, 'datei' => $d];
		}
		return $aus;
	}

	/**
	 * Export ins Protokoll und in den Verlauf. exportiert_am nur mit $standSetzen (Buchhaltung oder Admin): Sonst
	 * nähme ein Export der Rolle „leser“ der Buchhaltung die Belege aus „nur neue“.
	 *
	 * @param list<Beleg> $belege
	 */
	public function protokolliere(Ablage $a, string $uid, string $art, ?string $von, ?string $bis, array $belege, bool $standSetzen): void {
		$jetzt = $this->zeit->getTime();
		$e = new Export();
		$e->setAblageId($a->getId());
		$e->setUid($uid);
		$e->setArt($art);
		$e->setVon($von);
		$e->setBis($bis);
		$e->setAnzahl(count($belege));
		$e->setErstellt($jetzt);
		$this->exporte->insert($e);
		foreach ($standSetzen ? $belege : [] as $b) {
			if ($b->getExportiertAm() === null) {
				$b->setExportiertAm($jetzt);
				$this->belege->update($b);
			}
		}
		$this->verlauf->schreibe($a->getId(), null, $uid, 'export', null, $art, count($belege) . ' ' . ($von ?? '') . '–' . ($bis ?? ''));
	}

	/** Anzahl und letzter Kettenwert des Verlaufs für pruefkette.txt im Paket (Sicherheit-2 Nr. 18). */
	public function pruefkette(Ablage $a): string {
		return $this->anker->standText($a);
	}
}
