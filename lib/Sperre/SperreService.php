<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Sperre;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\Sperre;
use OCA\ERechnung\Db\SperreMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbFehler;
use OCP\Files\File;

/**
 * Sperren setzen (Plus „sperre“), aufheben (Admin, Pflichtgrund) und Integrität prüfen.
 * Frist: 31.12. des Jahres (Eingangsjahr + frist_jahre). Nach Ablauf endet die Sperre von selbst, gelöscht wird nichts.
 */
class SperreService {
	public function __construct(
		private SperreMapper $mapper,
		private AblageMapper $ablagen,
		private SperrPruefer $pruefer,
		private Ordner $ordner,
		private VerlaufService $verlauf,
		private Lizenz $lizenz,
		private ITimeFactory $zeit,
		private Melder $melder,
	) {
	}

	public static function fristEnde(int $eingang, int $jahre): string {
		return ((int)gmdate('Y', $eingang) + max(0, min(30, $jahre))) . '-12-31';
	}

	public function setzeFuerBeleg(Ablage $a, Beleg $b, File $datei, ?string $uid): void {
		if ($a->getSperreAktiv() !== 1 || !$this->lizenz->hat('sperre') || $this->mapper->mitDatei($datei->getId()) !== null) {
			return;
		}
		$s = new Sperre();
		$s->setFileId($datei->getId());
		$s->setStorageId($datei->getStorage()->getCache()->getNumericStorageId());
		$s->setAblageId($a->getId());
		$s->setGesperrtBis(self::fristEnde($b->getEingegangenAm(), $a->getFristJahre()));
		$s->setSha256($this->hash($datei));
		$s->setGroesse((int)$datei->getSize());
		$s->setGesetztVon($uid);
		$s->setGesetztAm($this->zeit->getTime());
		$s->setGeprueftAm($this->zeit->getTime());
		$s->setPruefStand('ok');
		try {
			$s = $this->mapper->insert($s);
		} catch (DbFehler $e) {
			if ($e->getReason() === DbFehler::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return;
			}
			throw $e;
		}
		$this->pruefer->vergessen();
		$this->verlauf->schreibe($a->getId(), $b->getId(), $uid, 'sperre', null, $s->getGesperrtBis());
	}

	/** @throws \InvalidArgumentException bei fehlendem Grund */
	public function aufheben(Sperre $s, string $uid, string $grund): Sperre {
		$grund = trim($grund);
		if ($grund === '') {
			throw new \InvalidArgumentException('grund_fehlt');
		}
		$s->setAufgehobenVon($uid);
		$s->setAufgehobenAm($this->zeit->getTime());
		$s->setAufgehobenGrund(mb_substr($grund, 0, 500));
		$s = $this->mapper->update($s);
		$this->pruefer->vergessen();
		$this->verlauf->schreibe($s->getAblageId(), null, $uid, 'sperre_aufgehoben', null, (string)$s->getFileId(), $grund);
		$this->melder->anAdmins('sperre_aufgehoben', ['datei' => $s->getFileId(), 'uid' => $uid]);
		return $s;
	}

	/**
	 * Integrität prüfen (Job, in Blöcken). Liefert die Zahl der geprüften Sperren und der Abweichungen.
	 *
	 * @return array{geprueft: int, abweichend: int, letzte_id: int}
	 */
	public function integritaet(int $nachId = 0, int $grenze = 500): array {
		$n = 0;
		$falsch = 0;
		$letzte = $nachId;
		$heute = $this->pruefer->heute();
		foreach ($this->mapper->block($nachId, $grenze) as $s) {
			$letzte = $s->getId();
			if (!$s->wirkt($heute)) {
				continue;
			}
			$n++;
			$a = $this->ablagen->finde($s->getAblageId());
			$datei = $a === null ? null : $this->ordner->datei($a, $s->getFileId());
			$stand = 'ok';
			if ($datei === null) {
				$stand = 'fehlt';
			} elseif ((int)$datei->getSize() !== $s->getGroesse() || !hash_equals($s->getSha256(), $this->hash($datei))) {
				$stand = 'veraendert';
			}
			$alt = $s->getPruefStand();
			$s->setPruefStand($stand);
			$s->setGeprueftAm($this->zeit->getTime());
			$this->mapper->update($s);
			if ($stand !== 'ok') {
				$falsch++;
				if ($alt !== $stand) {
					$this->verlauf->schreibe($s->getAblageId(), null, null, 'integritaet', $alt, $stand, 'Datei ' . $s->getFileId());
					$this->melder->anAdmins('integritaet', ['datei' => $s->getFileId(), 'stand' => $stand]);
				}
			}
		}
		return ['geprueft' => $n, 'abweichend' => $falsch, 'letzte_id' => $letzte];
	}

	private function hash(File $datei): string {
		$h = hash_init('sha256');
		$f = $datei->fopen('r');
		if ($f === false) {
			return '';
		}
		hash_update_stream($h, $f);
		fclose($f);
		return hash_final($h);
	}
}
