<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Export\Csv;
use OCA\ERechnung\Export\ExportService;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Lizenz\Plus;
use OCA\ERechnung\Service\Rechte;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\ZipResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Export (Rolle Buchhaltung oder Leser). CSV bleibt auch ohne aktive Lizenz möglich (Daten gehören dem Kunden);
 * das Paket mit Originaldateien ist Plus „export“.
 *
 * @psalm-api
 */
class ExportController extends Controller {
	use Antworten;

	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private AblageMapper $ablagen,
		private Rechte $rechte,
		private ExportService $export,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Übersicht als CSV: gratis, auch nach Ablauf der Lizenz (Daten gehören dem Kunden).
	 *
	 * @param list<string> $status
	 */
	#[Gratis]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/export')]
	public function export(int $ablage = 0, ?string $von = null, ?string $bis = null, array $status = [], bool $nur_neue = false): Response {
		return $this->erzeuge('csv', $ablage, $von, $bis, $status, $nur_neue);
	}

	/**
	 * Paket mit unveränderten Originaldateien und CSV (Rückfall „Belege für DATEV“): Plus „export“.
	 *
	 * @param list<string> $status
	 */
	#[Plus('export')]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/export/paket')]
	public function paket(int $ablage = 0, ?string $von = null, ?string $bis = null, array $status = [], bool $nur_neue = false): Response {
		return $this->erzeuge('paket', $ablage, $von, $bis, $status, $nur_neue);
	}

	/**
	 * @param 'csv'|'paket' $art
	 * @param list<string> $status
	 */
	private function erzeuge(string $art, int $ablage, ?string $von, ?string $bis, array $status, bool $nurNeue): Response {
		$uid = (string)$this->session->getUser()?->getUID();
		$a = $this->ablagen->finde($ablage);
		if ($a === null || !$this->rechte->darf($uid, $a, 'lesen')) {
			return self::nichtGefunden();
		}
		if (!$this->rechte->darf($uid, $a, 'export')) {
			return self::verboten('rolle');
		}
		foreach ([$von, $bis] as $t) {
			if ($t !== null && $t !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $t) !== 1) {
				return self::fehler('datum');
			}
		}
		$von = ($von === '' ? null : $von);
		$bis = ($bis === '' ? null : $bis);
		$belege = $this->export->auswahl($a, $von, $bis, array_map('strval', $status), $nurNeue);
		if (count($belege) > ExportService::MAX_BELEGE) {
			return self::fehler('zu_viele', Http::STATUS_UNPROCESSABLE_ENTITY);
		}
		$pfade = $this->export->pfade($a, $belege);
		$csv = Csv::erzeuge($belege, $pfade);
		$name = self::dateiname('erechnung-' . $a->getName() . '-' . ($von ?? 'alle') . '-' . ($bis ?? 'heute'), 'erechnung-export');
		// Exportstand (exportiert_am, „nur neue“) setzt nur die Buchhaltung oder ein Admin, nicht die Rolle „leser“
		$this->export->protokolliere($a, $uid, $art, $von, $bis, $belege, $this->rechte->setztExportstand($uid, $a));
		if ($art === 'csv') {
			return new DataDownloadResponse($csv, $name . '.csv', 'text/csv; charset=utf-8');
		}
		$zip = new ZipResponse($this->request, $name);
		$csvStrom = fopen('php://memory', 'r+');
		if ($csvStrom !== false) {
			fwrite($csvStrom, $csv);
			rewind($csvStrom);
			$zip->addResource($csvStrom, 'uebersicht.csv', strlen($csv));
		}
		// Kettenende des Verlaufs (nach dem Export-Eintrag): außerhalb aufgehoben, macht es Abschneiden sichtbar
		$kette = $this->export->pruefkette($a);
		$ketteStrom = fopen('php://memory', 'r+');
		if ($ketteStrom !== false) {
			fwrite($ketteStrom, $kette);
			rewind($ketteStrom);
			$zip->addResource($ketteStrom, 'pruefkette.txt', strlen($kette));
		}
		foreach ($this->export->dateien($a, $belege, $pfade) as $e) {
			$f = $e['datei']->fopen('r');
			if ($f !== false) {
				$zip->addResource($f, $e['name'], (int)$e['datei']->getSize(), $e['datei']->getMTime());
			}
		}
		return $zip;
	}
}
