<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Eingang\LieferantService;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Event\BelegGeaendert;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\IDBConnection;

/**
 * Einzige Stelle für Statuswechsel: prüft Rolle, erlaubten Übergang und Vier-Augen-Regel und schreibt Beleg und
 * Verlauf in einer Transaktion.
 *
 * neu → geprueft → freigegeben → bezahlt; neu/geprueft/freigegeben → abgelehnt; dublette → neu (trotzdem ablegen) oder
 * verworfen; Rücksetzen nur eine Stufe zurück mit Grund.
 */
class StatusService {
	/** aktion => [erlaubte Ausgangsstatus, Zielstatus, Rechte-Aktion] */
	private const UEBERGAENGE = [
		'pruefen' => [['neu'], 'geprueft', 'pruefen'],
		'freigeben' => [['geprueft'], 'freigegeben', 'freigeben'],
		'bezahlt' => [['freigegeben'], 'bezahlt', 'bezahlt'],
		'ablehnen' => [['neu', 'geprueft', 'freigegeben'], 'abgelehnt', 'ablehnen'],
		'behalten' => [['dublette'], 'neu', 'doppel'],
		'verwerfen' => [['dublette'], 'verworfen', 'doppel'],
	];

	/** Rücksetzen: von => nach */
	private const ZURUECK = [
		'geprueft' => 'neu',
		'freigegeben' => 'geprueft',
		'bezahlt' => 'freigegeben',
		'abgelehnt' => 'neu',
	];

	/**
	 * Aktionen, die den Inhalt bestätigen: nur, wenn die Datei noch genau die ist, die eingegangen ist (Sicherheit-6
	 * Nr. 134). Ablehnen, Verwerfen und Zurücksetzen gehen immer, damit eine veränderte Rechnung abgelehnt werden kann.
	 */
	public const INHALT_BESTAETIGEN = ['pruefen', 'freigeben', 'bezahlt', 'behalten'];

	public function __construct(
		private BelegMapper $belege,
		private VerlaufService $verlauf,
		private Rechte $rechte,
		private IDBConnection $db,
		private ITimeFactory $zeit,
		private IEventDispatcher $events,
		private Ordner $ordner,
		private LieferantService $lieferanten,
	) {
	}

	/**
	 * Was darf der Nutzer an diesem Beleg jetzt tun? (Für die Oberfläche; entschieden wird in wechsle().)
	 *
	 * @return array<string, array{erlaubt: bool, grund: ?string}>
	 */
	public function moeglich(string $uid, Ablage $a, Beleg $b): array {
		$aus = [];
		foreach (array_keys(self::UEBERGAENGE) as $aktion) {
			$aus[$aktion] = $this->pruefeAktion($uid, $a, $b, $aktion);
		}
		$aus['zurueck'] = $this->pruefeZurueck($uid, $a, $b);
		return $aus;
	}

	/**
	 * @param array{grund?: ?string, bezahlt_am?: ?string, notiz?: ?string} $daten
	 * @throws StatusFehler
	 */
	public function wechsle(string $uid, Ablage $a, Beleg $b, string $aktion, array $daten = []): Beleg {
		$p = $aktion === 'zurueck' ? $this->pruefeZurueck($uid, $a, $b) : $this->pruefeAktion($uid, $a, $b, $aktion);
		if (!$p['erlaubt']) {
			throw new StatusFehler($p['grund'] ?? 'nicht_erlaubt');
		}
		$grund = trim($daten['grund'] ?? '');
		if (in_array($aktion, ['ablehnen', 'zurueck', 'verwerfen'], true) && $grund === '') {
			throw new StatusFehler('grund_fehlt');
		}
		// Sicherheit-6 Nr. 134: Status und Prüfbericht hängen an der Datei-ID. Wer den Inhalt unter derselben ID
		// überschreibt (andere IBAN), darf ihn nicht mit dem Status der alten Fassung durchreichen.
		if (in_array($aktion, self::INHALT_BESTAETIGEN, true) && !self::unveraendert($this->ordner->datei($a, $b->getFileId()), $b->getSha256Datei())) {
			throw new StatusFehler('datei_veraendert');
		}
		$alt = $b->getStatus();
		$jetzt = $this->zeit->getTime();
		$neu = $aktion === 'zurueck' ? self::ZURUECK[$alt] : self::UEBERGAENGE[$aktion][1];
		$notiz = $grund !== '' ? mb_substr($grund, 0, 500) : null;

		switch ($aktion) {
			case 'pruefen':
				$b->setGeprueftVon($uid);
				$b->setGeprueftAm($jetzt);
				break;
			case 'freigeben':
				$b->setFreigegebenVon($uid);
				$b->setFreigegebenAm($jetzt);
				break;
			case 'bezahlt':
				$tag = $daten['bezahlt_am'] ?? '';
				if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $tag) !== 1 || !checkdate((int)substr($tag, 5, 2), (int)substr($tag, 8, 2), (int)substr($tag, 0, 4))) {
					throw new StatusFehler('datum_ungueltig');
				}
				// „bezahlt am“ liegt nicht in der Zukunft (ein Tag Luft für andere Zeitzonen)
				if ($tag > gmdate('Y-m-d', $jetzt + 86400)) {
					throw new StatusFehler('datum_ungueltig');
				}
				$b->setBezahltAm($tag);
				$bezahltNotiz = mb_substr(trim($daten['notiz'] ?? ''), 0, 500);
				$b->setBezahltNotiz($bezahltNotiz === '' ? null : $bezahltNotiz);
				$notiz = $tag . ($bezahltNotiz === '' ? '' : ' ' . $bezahltNotiz);
				break;
			case 'ablehnen':
				$b->setAbgelehntGrund($notiz);
				break;
			case 'behalten':
				$b->setDubletteVon(null);
				$b->setDubletteArt(null);
				break;
			case 'zurueck':
				if ($alt === 'geprueft') {
					$b->setGeprueftVon(null);
					$b->setGeprueftAm(null);
				} elseif ($alt === 'freigegeben') {
					$b->setFreigegebenVon(null);
					$b->setFreigegebenAm(null);
				} elseif ($alt === 'bezahlt') {
					$b->setBezahltAm(null);
					$b->setBezahltNotiz(null);
				} elseif ($alt === 'abgelehnt') {
					$b->setAbgelehntGrund(null);
					// zurück auf „neu“: Prüfung und Freigabe von vor der Ablehnung gelten nicht mehr (Anzeige, CSV)
					$b->setGeprueftVon(null);
					$b->setGeprueftAm(null);
					$b->setFreigegebenVon(null);
					$b->setFreigegebenAm(null);
				}
				break;
		}
		$b->setStatus($neu);
		$b->setGeaendert($jetzt);

		// Sperre der Prüfkette bis nach dem Commit halten
		$b = $this->verlauf->gesperrt($a->getId(), function () use ($a, $b, $uid, $aktion, $alt, $neu, $notiz): Beleg {
			// Zwei gleichzeitige Klicks (z. B. Ablehnen und Freigeben): Der zweite gilt nicht mehr
			if ($this->belege->finde($b->getId())?->getStatus() !== $alt) {
				throw new StatusFehler('status');
			}
			$this->db->beginTransaction();
			try {
				$b = $this->belege->update($b);
				$this->verlauf->schreibe($a->getId(), $b->getId(), $uid, 'status_' . $aktion, $alt, $neu, $notiz);
				if ($aktion === 'freigeben' || $aktion === 'bezahlt') {
					// Sicherheit-6 Nr. 135: erst jetzt gilt die IBAN dieses Lieferanten als bekannt
					$this->lieferanten->ibanBestaetigen($b);
				}
				$this->db->commit();
			} catch (\Throwable $e) {
				$this->db->rollBack();
				throw $e;
			}
			return $b;
		});
		$this->events->dispatchTyped(new BelegGeaendert($a, $b, $uid, $aktion, $alt, $neu));
		return $b;
	}

	/** Inhalt der Datei noch genau der beim Eingang (SHA-256, gelesen als Strom). Fehlt die Datei: false. */
	public static function unveraendert(?File $d, string $sha256): bool {
		if ($d === null || $sha256 === '') {
			return false;
		}
		try {
			$h = $d->fopen('r');
		} catch (\Throwable) {
			return false;
		}
		if (!is_resource($h)) {
			return false;
		}
		try {
			$ctx = hash_init('sha256');
			hash_update_stream($ctx, $h);
			return hash_equals($sha256, hash_final($ctx));
		} finally {
			fclose($h);
		}
	}

	/** @return array{erlaubt: bool, grund: ?string} */
	private function pruefeAktion(string $uid, Ablage $a, Beleg $b, string $aktion): array {
		$u = self::UEBERGAENGE[$aktion] ?? null;
		if ($u === null) {
			return ['erlaubt' => false, 'grund' => 'unbekannt'];
		}
		if (!$this->rechte->darf($uid, $a, $u[2])) {
			return ['erlaubt' => false, 'grund' => 'rolle'];
		}
		if (!in_array($b->getStatus(), $u[0], true)) {
			return ['erlaubt' => false, 'grund' => 'status'];
		}
		// Vier Augen: wer sachlich geprüft hat, gibt nicht selbst frei
		if ($aktion === 'freigeben' && $a->getVierAugen() === 1 && $b->getGeprueftVon() === $uid) {
			return ['erlaubt' => false, 'grund' => 'vier_augen'];
		}
		return ['erlaubt' => true, 'grund' => null];
	}

	/** @return array{erlaubt: bool, grund: ?string} */
	private function pruefeZurueck(string $uid, Ablage $a, Beleg $b): array {
		if (!isset(self::ZURUECK[$b->getStatus()])) {
			return ['erlaubt' => false, 'grund' => 'status'];
		}
		if (!$this->rechte->darf($uid, $a, 'zurueck')) {
			return ['erlaubt' => false, 'grund' => 'rolle'];
		}
		// Zurücksetzen darf, wer den aktuellen Status setzen dürfte (bzw. Ablehnen bei „abgelehnt“)
		$noetig = match ($b->getStatus()) {
			'geprueft' => 'pruefen',
			'freigegeben' => 'freigeben',
			'bezahlt' => 'bezahlt',
			default => 'ablehnen',
		};
		if (!$this->rechte->darf($uid, $a, $noetig)) {
			return ['erlaubt' => false, 'grund' => 'rolle'];
		}
		return ['erlaubt' => true, 'grund' => null];
	}
}
