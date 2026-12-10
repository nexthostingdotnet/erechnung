<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Rolle;
use OCA\ERechnung\Db\RolleMapper;
use OCP\Group\ISubAdmin;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Wer darf was in welcher Ablage. Einzige Stelle für Rollenfragen; Controller und Dienste fragen nur hier.
 *
 * Gruppen mit Gruppenadministratoren geben keine Rollen (Sicherheit-4, Rest von Nr. 72): Wer eine Gruppe verwaltet,
 * könnte sonst ein Zweitkonto aufnehmen und damit eine Ablage lesen. Solche Gruppen lassen sich auch nicht vergeben.
 *
 * Ebenso haben Nutzer keine Rolle, die in einer Gruppe stehen, die jemand anderes verwaltet (Sicherheit-5 Nr. 123):
 * Ein Gruppenadministrator darf in Nextcloud das Passwort seiner Mitglieder neu setzen und sich dann als sie anmelden.
 * Admins sind ausgenommen, an ihnen darf ein Gruppenadministrator nichts ändern.
 *
 * Rollen: bearbeiter (prüfen, ablehnen, Doppel entscheiden, hochladen), freigeber (freigeben), buchhaltung (bezahlt,
 * Export), leser (nur lesen, CSV-Export). Admins sehen alle Ablagen lesend und verwalten sie; Statusaktionen nur mit Rolle.
 */
class Rechte {
	public const AKTIONEN = [
		'lesen' => ['bearbeiter', 'freigeber', 'buchhaltung', 'leser'],
		'hochladen' => ['bearbeiter'],
		'pruefen' => ['bearbeiter'],
		'ablehnen' => ['bearbeiter', 'freigeber'],
		'doppel' => ['bearbeiter'],
		'freigeben' => ['freigeber'],
		'bezahlt' => ['buchhaltung'],
		'zurueck' => ['bearbeiter', 'freigeber', 'buchhaltung'],
		'felder' => ['bearbeiter'],
		'export' => ['buchhaltung', 'leser'],
	];

	/** @var array<string, array<int, list<string>>> */
	private array $cache = [];
	/** @var array<string, list<string>> Gruppe => Gruppenadministratoren */
	private array $teilAdmins = [];
	/** @var array<string, bool> */
	private array $nutzerVerwaltet = [];

	public function __construct(
		private RolleMapper $rollen,
		private AblageMapper $ablagen,
		private IGroupManager $gruppen,
		private IUserManager $nutzer,
		private ISubAdmin $subAdmin,
	) {
	}

	public function istAdmin(string $uid): bool {
		return $this->gruppen->isAdmin($uid);
	}

	/**
	 * Rollen des Nutzers je Ablage (direkt und über Gruppen).
	 *
	 * @return array<int, list<string>>
	 */
	public function rollen(string $uid): array {
		if (!isset($this->cache[$uid])) {
			$aus = [];
			if ($this->nutzerVerwaltet($uid)) {
				return $this->cache[$uid] = [];
			}
			foreach ($this->rollen->fuerNutzer($uid, $this->gruppenVon($uid)) as $r) {
				$aus[$r->getAblageId()][] = $r->getRolle();
			}
			foreach ($aus as $id => $liste) {
				$aus[$id] = array_values(array_unique($liste));
			}
			$this->cache[$uid] = $aus;
		}
		return $this->cache[$uid];
	}

	public function vergessen(): void {
		$this->cache = [];
		$this->teilAdmins = [];
		$this->nutzerVerwaltet = [];
	}

	public function darf(string $uid, Ablage $a, string $aktion): bool {
		if ($aktion === 'lesen' && $this->istAdmin($uid)) {
			return true;
		}
		$erlaubt = self::AKTIONEN[$aktion] ?? [];
		return array_intersect($this->rollen($uid)[$a->getId()] ?? [], $erlaubt) !== [];
	}

	/** Darf ein Export den Exportstand (exportiert_am) der Belege setzen? Nur Buchhaltung oder Admin. */
	public function setztExportstand(string $uid, Ablage $a): bool {
		return $this->istAdmin($uid) || in_array('buchhaltung', $this->rollen($uid)[$a->getId()] ?? [], true);
	}

	/**
	 * Ablagen, in denen der Nutzer die Aktion ausführen darf.
	 *
	 * @return list<Ablage>
	 */
	public function ablagenFuer(string $uid, string $aktion = 'lesen'): array {
		return array_values(array_filter($this->ablagen->alle(), fn (Ablage $a): bool => $this->darf($uid, $a, $aktion)));
	}

	/** Hat der Nutzer irgendeine Rolle (für Navigation/App-Sichtbarkeit)? */
	public function hatIrgendeineRolle(string $uid): bool {
		return $this->rollen($uid) !== [];
	}

	/**
	 * Alle Nutzer mit einer der Rollen in der Ablage (Gruppen aufgelöst).
	 *
	 * @param list<string> $rollenNamen
	 * @return list<string>
	 */
	public function nutzerMitRolle(int $ablageId, array $rollenNamen): array {
		$aus = [];
		foreach ($this->rollen->fuerAblage($ablageId) as $r) {
			if (!in_array($r->getRolle(), $rollenNamen, true)) {
				continue;
			}
			foreach ($this->aufloesen($r) as $uid) {
				$aus[$uid] = true;
			}
		}
		return array_keys($aus);
	}

	/**
	 * Gruppen einer Rolle aufgelöst (Plätze-Zählung, Benachrichtigungen).
	 *
	 * @return list<string>
	 */
	public function aufloesen(Rolle $r): array {
		if ($r->getTyp() === 'user') {
			return $this->nutzerVerwaltet($r->getWer()) ? [] : [$r->getWer()];
		}
		$g = $this->gruppen->get($r->getWer());
		if ($g === null || $this->gruppeVerwaltet($r->getWer())) {
			return [];
		}
		return array_values(array_filter(array_map(static fn ($u): string => $u->getUID(), $g->getUsers()), fn (string $uid): bool => !$this->nutzerVerwaltet($uid)));
	}

	/** Hat die Gruppe Gruppenadministratoren (Teil-Admins)? Dann zählt sie für keine Rolle. */
	public function gruppeVerwaltet(string $gid): bool {
		return $this->teilAdminsVon($gid) !== [];
	}

	/**
	 * Steht der Nutzer in einer Gruppe, die jemand anderes verwaltet? Der könnte sein Passwort neu setzen
	 * (Sicherheit-5 Nr. 123). Admins nicht: An ihnen darf ein Gruppenadministrator nichts ändern.
	 */
	public function nutzerVerwaltet(string $uid): bool {
		if (!isset($this->nutzerVerwaltet[$uid])) {
			$ja = false;
			$u = $this->nutzer->get($uid);
			if ($u !== null && !$this->gruppen->isAdmin($uid)) {
				foreach ($this->gruppen->getUserGroupIds($u) as $gid) {
					if (array_diff($this->teilAdminsVon($gid), [$uid]) !== []) {
						$ja = true;
						break;
					}
				}
			}
			$this->nutzerVerwaltet[$uid] = $ja;
		}
		return $this->nutzerVerwaltet[$uid];
	}

	/** @return list<string> */
	private function teilAdminsVon(string $gid): array {
		if (!isset($this->teilAdmins[$gid])) {
			$g = $this->gruppen->get($gid);
			$this->teilAdmins[$gid] = $g === null ? [] : array_values(array_map(static fn ($u): string => $u->getUID(), $this->subAdmin->getGroupsSubAdmins($g)));
		}
		return $this->teilAdmins[$gid];
	}

	/** @return list<string> Gruppen des Nutzers ohne Gruppenadministratoren */
	private function gruppenVon(string $uid): array {
		$u = $this->nutzer->get($uid);
		return $u === null ? [] : array_values(array_filter($this->gruppen->getUserGroupIds($u), fn (string $gid): bool => !$this->gruppeVerwaltet($gid)));
	}
}
