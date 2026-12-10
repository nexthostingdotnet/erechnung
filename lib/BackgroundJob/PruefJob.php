<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Pruefung\BerichtService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Alle 5 Minuten: vorgemerkte Normprüfungen (Plus „pruefdienst“ + Admin-Schalter, geprüft in BerichtService).
 * Fehlversuche mit wachsendem Abstand (10, 20, 40 … Minuten), nach 6 Versuchen „unbekannt“.
 *
 * @psalm-api
 */
class PruefJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private BelegMapper $belege,
		private AblageMapper $ablagen,
		private Ordner $ordner,
		private BerichtService $berichte,
	) {
		parent::__construct($time);
		$this->setInterval(300);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		if (!$this->berichte->erlaubt()) {
			return;
		}
		$jetzt = $this->time->getTime();
		foreach ($this->belege->wartenAufPruefung(20) as $b) {
			$v = $b->getPruefVersuche();
			$zuletzt = $b->getPruefZeit();
			if ($v > 0 && $zuletzt !== null && $jetzt - $zuletzt < 600 * (2 ** ($v - 1))) {
				continue;
			}
			$a = $this->ablagen->finde($b->getAblageId());
			$datei = $a === null ? null : $this->ordner->datei($a, $b->getFileId());
			if ($datei === null) {
				$b->setPruefErgebnis('unbekannt');
				$this->belege->update($b);
				continue;
			}
			$r = $this->berichte->pruefeDatei($datei, $b, null);
			if (in_array($r['fehler'] ?? '', ['nicht_erreichbar', 'ausgelastet', 'lizenzserver'], true)) {
				// Dienst gerade weg: Rest dieses Laufs überspringen
				return;
			}
		}
	}
}
