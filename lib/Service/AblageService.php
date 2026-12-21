<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Rolle;
use OCA\ERechnung\Db\RolleMapper;
use OCA\ERechnung\Eingang\Ablagepfad;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\ISharedStorage;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Ablagen anlegen, ändern, löschen; Rollen setzen (mit Plätze-Grenze).
 */
class AblageService {
	public function __construct(
		private AblageMapper $ablagen,
		private RolleMapper $rollen,
		private BelegMapper $belege,
		private Plaetze $plaetze,
		private Rechte $rechte,
		private VerlaufService $verlauf,
		private IRootFolder $root,
		private IUserManager $nutzer,
		private IGroupManager $gruppen,
		private IDBConnection $db,
		private ITimeFactory $zeit,
	) {
	}

	/**
	 * Neue Ablage. Eingangs- und Ablageordner müssen neu oder leer sein: Was vorher dort lag, wird nie zum Beleg
	 * (Sicherheit-2 Nr. 6: sonst holt man über eine Ablage fremde Dateien wie „Documents“ in die App).
	 * Delegierte Admins ($echterAdmin = false) dürfen Ordner nur im eigenen Konto anlegen.
	 *
	 * @param array<array-key, mixed> $d
	 * @throws EingabeFehler
	 */
	public function anlegen(array $d, string $uid, bool $echterAdmin = false): Ablage {
		$name = trim((string)($d['name'] ?? ''));
		$besitzer = trim((string)($d['besitzer'] ?? ''));
		if ($name === '' || mb_strlen($name) > 200) {
			throw new EingabeFehler('name');
		}
		if ($besitzer === '' || $this->nutzer->get($besitzer) === null) {
			throw new EingabeFehler('besitzer');
		}
		if (!$echterAdmin && $besitzer !== $uid) {
			throw new EingabeFehler('besitzer_fremd');
		}
		$home = $this->root->getUserFolder($besitzer);
		// Sicherheit-3 Nr. 74: Ordner, die hier neu entstehen, werden bei jedem Fehler wieder entfernt
		$neu = [];
		try {
			return $this->anlegenIn($home, $d, $name, $besitzer, $uid, $neu);
		} catch (\Throwable $e) {
			foreach (array_reverse($neu) as $o) {
				try {
					if ($o->getDirectoryListing() === []) {
						$o->delete();
					}
				} catch (\Throwable) {
				}
			}
			throw $e;
		}
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @param list<Folder> $neu neu angelegte Ordner (zum Aufräumen)
	 * @throws EingabeFehler
	 */
	private function anlegenIn(Folder $home, array $d, string $name, string $besitzer, string $uid, array &$neu): Ablage {
		$eingang = $this->ordner($home, (string)($d['eingang_pfad'] ?? ('E-Rechnungen/' . $name . '/Eingang')), $neu);
		$ablage = $this->ordner($home, (string)($d['ablage_pfad'] ?? ('E-Rechnungen/' . $name . '/Ablage')), $neu);
		// Sicherheit-3 Nr. 74: keine Ordner in einer empfangenen Freigabe (dort gehören die Dateien jemand anderem)
		foreach ([$eingang, $ablage] as $o) {
			if ($o->getStorage()->instanceOfStorage(ISharedStorage::class)) {
				throw new EingabeFehler('pfad_freigabe');
			}
		}
		if ($eingang->getId() === $ablage->getId() || str_starts_with($ablage->getPath() . '/', $eingang->getPath() . '/') || str_starts_with($eingang->getPath() . '/', $ablage->getPath() . '/')) {
			throw new EingabeFehler('ordner_verschachtelt');
		}
		if ($this->ablagen->mitEingang($eingang->getId()) !== null) {
			throw new EingabeFehler('eingang_belegt');
		}
		foreach ([$eingang, $ablage] as $o) {
			if ($o->getDirectoryListing() !== []) {
				throw new EingabeFehler('ordner_nicht_leer');
			}
		}
		$a = new Ablage();
		$a->setName($name);
		$a->setBesitzerUid($besitzer);
		$a->setEingangFileId($eingang->getId());
		$a->setAblageFileId($ablage->getId());
		$a->setErstellt($this->zeit->getTime());
		$this->regeln($a, $d);
		$a = $this->ablagen->insert($a);
		$this->ablagen->vergessen();
		$this->verlauf->schreibe($a->getId(), null, $uid, 'ablage_angelegt', null, null, $name);
		return $a;
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @throws EingabeFehler
	 */
	public function aendern(Ablage $a, array $d, string $uid): Ablage {
		$vorher = self::regelText($a);
		if (isset($d['name'])) {
			$name = trim((string)$d['name']);
			if ($name === '' || mb_strlen($name) > 200) {
				throw new EingabeFehler('name');
			}
			$a->setName($name);
		}
		$this->regeln($a, $d);
		$a = $this->ablagen->update($a);
		$this->ablagen->vergessen();
		// Was sich geändert hat, steht im Verlauf: Wer die Vier-Augen-Regel kurz abschaltet, hinterlässt eine Spur
		$aus = [];
		foreach (self::regelText($a) as $k => $w) {
			if ($w !== $vorher[$k]) {
				$aus[] = $k . ': ' . $vorher[$k] . ' → ' . $w;
			}
		}
		$this->verlauf->schreibe($a->getId(), null, $uid, 'ablage_geaendert', null, null, $aus === [] ? null : implode('; ', $aus));
		return $a;
	}

	/** @return array<string, string> */
	private static function regelText(Ablage $a): array {
		return [
			'name' => $a->getName(),
			'muster' => $a->getMuster(),
			'frist_jahre' => (string)$a->getFristJahre(),
			'vier_augen' => (string)$a->getVierAugen(),
			'auto_pruefung' => (string)$a->getAutoPruefung(),
			'sperre_aktiv' => (string)$a->getSperreAktiv(),
		];
	}

	/** @throws EingabeFehler */
	public function loeschen(Ablage $a): void {
		if ($this->belege->anzahl($a->getId()) > 0) {
			throw new EingabeFehler('hat_belege');
		}
		$this->rollen->loescheNach('ablage_id', $a->getId());
		$this->ablagen->delete($a);
		$this->ablagen->vergessen();
	}

	/**
	 * Rollen einer Ablage ersetzen.
	 *
	 * @param list<mixed> $liste
	 * @throws EingabeFehler
	 */
	public function rollenSetzen(Ablage $a, array $liste, ?int $grenze, string $uid, bool $echterAdmin = false): void {
		$neu = [];
		$gesehen = [];
		foreach (array_slice($liste, 0, 500) as $e) {
			if (!is_array($e)) {
				throw new EingabeFehler('rolle');
			}
			$typ = (string)($e['typ'] ?? '');
			$wer = (string)($e['wer'] ?? '');
			$rolle = (string)($e['rolle'] ?? '');
			if (!in_array($rolle, Rolle::ROLLEN, true) || !in_array($typ, ['user', 'group'], true)) {
				throw new EingabeFehler('rolle');
			}
			if (($typ === 'user' && $this->nutzer->get($wer) === null) || ($typ === 'group' && !$this->gruppen->groupExists($wer))) {
				throw new EingabeFehler('wer');
			}
			// Sicherheit-4, Rest von Nr. 72: Wer eine Gruppe verwaltet, nähme sonst ein Zweitkonto auf
			if ($typ === 'group' && $this->rechte->gruppeVerwaltet($wer)) {
				throw new EingabeFehler('gruppe_verwaltet');
			}
			// Sicherheit-5 Nr. 123: Ein Gruppenadministrator könnte das Passwort dieser Person neu setzen
			if ($typ === 'user' && $this->rechte->nutzerVerwaltet($wer)) {
				throw new EingabeFehler('nutzer_verwaltet');
			}
			$k = $typ . "\n" . $wer . "\n" . $rolle;
			if (isset($gesehen[$k])) {
				continue;
			}
			$gesehen[$k] = true;
			$r = new Rolle();
			$r->setAblageId($a->getId());
			$r->setTyp($typ);
			$r->setWer($wer);
			$r->setRolle($rolle);
			$neu[] = $r;
		}
		// Delegierte Admins dürfen sich selbst keine neue Rolle geben (direkt oder über eine eigene Gruppe)
		if (!$echterAdmin) {
			$alt = array_values(array_filter($this->rollen->alle(), static fn (Rolle $r): bool => $r->getAblageId() === $a->getId()));
			if (array_diff($this->eigeneRollen($neu, $uid), $this->eigeneRollen($alt, $uid)) !== []) {
				throw new EingabeFehler('selbst');
			}
		}
		$andere = array_values(array_filter($this->rollen->alle(), static fn (Rolle $r): bool => $r->getAblageId() !== $a->getId()));
		$vorher = count($this->plaetze->nutzer($this->rollen->alle()));
		$nachher = array_merge($andere, $neu);
		// Mehr Plätze als erlaubt: neue Vergabe ablehnen (bestehende Überschreitung darf nur kleiner werden)
		if (!$this->plaetze->passt($nachher, $grenze) && ($grenze === null || count($this->plaetze->nutzer($nachher)) > $vorher)) {
			throw new EingabeFehler('plaetze');
		}
		$this->db->beginTransaction();
		try {
			$this->rollen->loescheNach('ablage_id', $a->getId());
			foreach ($neu as $r) {
				$this->rollen->insert($r);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		$this->rechte->vergessen();
		$this->verlauf->schreibe($a->getId(), null, $uid, 'rollen', null, null, (string)json_encode(array_map(static fn (Rolle $r): array => $r->jsonSerialize(), $neu)));
	}

	/**
	 * Rollen, die $uid in der Liste hat (direkt oder über eine Gruppe).
	 *
	 * @param list<Rolle> $liste
	 * @return list<string>
	 */
	private function eigeneRollen(array $liste, string $uid): array {
		$r = [];
		foreach ($liste as $e) {
			if (($e->getTyp() === 'user' && $e->getWer() === $uid) || ($e->getTyp() === 'group' && $this->gruppen->isInGroup($uid, $e->getWer()))) {
				$r[] = $e->getRolle();
			}
		}
		return array_values(array_unique($r));
	}

	/** @param array<array-key, mixed> $d */
	private function regeln(Ablage $a, array $d): void {
		if (isset($d['muster'])) {
			$m = trim((string)$d['muster']);
			if (!Ablagepfad::gueltig($m)) {
				throw new EingabeFehler('muster');
			}
			$a->setMuster(Ablagepfad::normalisiere($m));
		} elseif ($a->getMuster() === '') {
			$a->setMuster(Ablagepfad::STANDARD);
		}
		if (isset($d['frist_jahre'])) {
			$f = (int)$d['frist_jahre'];
			if ($f < 0 || $f > 30) {
				throw new EingabeFehler('frist');
			}
			$a->setFristJahre($f);
		}
		foreach (['vier_augen' => 'setVierAugen', 'auto_pruefung' => 'setAutoPruefung', 'sperre_aktiv' => 'setSperreAktiv'] as $k => $setter) {
			if (array_key_exists($k, $d)) {
				$a->$setter($d[$k] === true || $d[$k] === 1 || $d[$k] === '1' || $d[$k] === 'true' ? 1 : 0);
			}
		}
	}

	/** Ordner im Konto anlegen/holen; Pfad relativ zum Home, ohne „..“. */
	/** @param list<Folder> $neu */
	private function ordner(Folder $home, string $pfad, array &$neu): Folder {
		$teile = array_values(array_filter(explode('/', str_replace('\\', '/', $pfad)), static fn (string $t): bool => $t !== '' && $t !== '.'));
		if ($teile === [] || in_array('..', $teile, true) || count($teile) > 20) {
			throw new EingabeFehler('pfad');
		}
		$o = $home;
		foreach ($teile as $t) {
			$t = Ablagepfad::bereinige($t);
			if ($t === '') {
				throw new EingabeFehler('pfad');
			}
			if ($o->nodeExists($t)) {
				$n = $o->get($t);
				if (!$n instanceof Folder) {
					throw new EingabeFehler('pfad');
				}
				$o = $n;
			} else {
				$o = $o->newFolder($t);
				$neu[] = $o;
			}
		}
		if (!$o->isCreatable()) {
			throw new EingabeFehler('pfad');
		}
		return $o;
	}
}
