<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Diagnose;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Lizenz\Bereich;
use OCA\ERechnung\Lizenz\DiagnoseQuelle;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;

/**
 * Beitrag der E-Rechnung zu Diagnosebericht und Nutzungsstatistik (Lizenzpaket, DiagnoseQuelle).
 * Nur Zählwerte und Schalter: nie Lieferanten, Beträge, Rechnungsnummern, Ablagenamen, Postfach-Adressen.
 *
 * @psalm-api
 */
class AppDiagnose implements DiagnoseQuelle {
	public function __construct(
		private IDBConnection $db,
		private IAppConfig $appConfig,
		private ITimeFactory $zeit,
	) {
	}

	#[\Override]
	public function gesundheit(): array {
		$aus = [
			'storages' => $this->zaehlen('erechnung_ablage'),
			'storages_with_lock' => $this->zaehlen('erechnung_ablage', 'sperre_aktiv', 1),
			'storages_with_four_eyes' => $this->zaehlen('erechnung_ablage', 'vier_augen', 1),
			'storages_with_auto_check' => $this->zaehlen('erechnung_ablage', 'auto_pruefung', 1),
			'roles' => $this->zaehlen('erechnung_rolle'),
			'invoices' => Bereich::klein($this->zaehlen('erechnung_beleg')),
			'invoices_last_30_days' => Bereich::klein($this->seit('erechnung_beleg', 30)),
		];
		foreach (['neu', 'geprueft', 'freigegeben', 'abgelehnt'] as $status) {
			$aus['invoices_' . $status] = Bereich::klein($this->zaehlen('erechnung_beleg', 'status', $status));
		}
		foreach (['fehler', 'warnung'] as $ergebnis) {
			$aus['check_result_' . $ergebnis] = Bereich::klein($this->zaehlen('erechnung_beleg', 'pruef_ergebnis', $ergebnis));
		}
		$aus['mailboxes_active'] = $this->zaehlen('erechnung_postfach', 'aktiv', 1);
		$aus['mailboxes_inactive'] = $this->zaehlen('erechnung_postfach', 'aktiv', 0);
		$aus['mailboxes_with_error'] = $this->postfaecherMitFehler();
		$aus['locks_active'] = $this->offeneSperren();
		$aus['exports_last_30_days'] = $this->seit('erechnung_export', 30);
		$aus['check_service'] = $this->appConfig->getValueBool(Application::APP_ID, 'pruefdienst_an', false);
		return $aus;
	}

	#[\Override]
	public function nutzung(): array {
		return [
			'ablagen' => $this->zaehlen('erechnung_ablage'),
			'rechnungen_30_tage' => $this->seit('erechnung_beleg', 30),
			'postfaecher' => $this->zaehlen('erechnung_postfach', 'aktiv', 1),
		];
	}

	#[\Override]
	public function nutzungGross(): array {
		return [];
	}

	#[\Override]
	public function funktionenAktiv(): array {
		return [
			'pruefdienst' => $this->appConfig->getValueBool(Application::APP_ID, 'pruefdienst_an', false),
			'mail' => $this->zaehlen('erechnung_postfach', 'aktiv', 1) > 0,
			'sperre' => $this->zaehlen('erechnung_ablage', 'sperre_aktiv', 1) > 0,
			'vier_augen' => $this->zaehlen('erechnung_ablage', 'vier_augen', 1) > 0,
			'export' => $this->zaehlen('erechnung_export') > 0,
		];
	}

	#[\Override]
	public function erweiterungen(): array {
		return [];
	}

	#[\Override]
	public function streng(): bool {
		return false;
	}

	private function zaehlen(string $tabelle, ?string $spalte = null, int|string|null $wert = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from($tabelle);
		if ($spalte !== null) {
			$qb->where($qb->expr()->eq($spalte, is_int($wert)
				? $qb->createNamedParameter($wert, IQueryBuilder::PARAM_INT)
				: $qb->createNamedParameter((string)$wert)));
		}
		return $this->zahl($qb);
	}

	private function seit(string $tabelle, int $tage): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from($tabelle)
			->where($qb->expr()->gte('erstellt', $qb->createNamedParameter($this->zeit->getTime() - $tage * 86400, IQueryBuilder::PARAM_INT)));
		return $this->zahl($qb);
	}

	private function postfaecherMitFehler(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from('erechnung_postfach')
			->where($qb->expr()->gt('fehler_zaehler', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
		return $this->zahl($qb);
	}

	private function offeneSperren(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from('erechnung_sperre')
			->where($qb->expr()->isNull('aufgehoben_am'));
		return $this->zahl($qb);
	}

	private function zahl(IQueryBuilder $qb): int {
		$r = $qb->executeQuery();
		/** @var mixed $w */
		$w = $r->fetchOne();
		$r->closeCursor();
		return is_numeric($w) ? (int)$w : 0;
	}
}
