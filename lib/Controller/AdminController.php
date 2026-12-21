<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\BackgroundJob\ScanJob;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Export;
use OCA\ERechnung\Db\ExportMapper;
use OCA\ERechnung\Db\RolleMapper;
use OCA\ERechnung\Db\Sperre;
use OCA\ERechnung\Db\SperreMapper;
use OCA\ERechnung\Eingang\Ablagepfad;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Export\Csv;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Lizenz\Plus;
use OCA\ERechnung\Pruefung\AvvSpeicher;
use OCA\ERechnung\Pruefung\DienstClient;
use OCA\ERechnung\Pruefung\Regelstand;
use OCA\ERechnung\Pruefung\Zugang;
use OCA\ERechnung\Service\AblageService;
use OCA\ERechnung\Service\Anzeigenamen;
use OCA\ERechnung\Service\EingabeFehler;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\Plaetze;
use OCA\ERechnung\Service\VerlaufAnker;
use OCA\ERechnung\Service\VerlaufService;
use OCA\ERechnung\Settings\AdminSettings;
use OCA\ERechnung\Sperre\SperreService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Verwaltung (nur Admins: bewusst ohne #[NoAdminRequired]). Delegierte Admins („Verwaltungsrechte delegieren“,
 * #[AuthorizedAdminSetting] mit AdminSettings) dürfen alles außer den Aktionen ohne dieses Attribut: Ablage löschen,
 * Rollen vergeben, Sperre aufheben und Prüfdienst einschalten (Datenweitergabe) bleiben echten Admins vorbehalten.
 * Neue Ablagen und Rollen: Plus „eingang“.
 * Prüfdienst einschalten: Plus „pruefdienst“ + Zustimmung. Sperren aufheben: immer (auch ohne Lizenz), mit Grund.
 *
 * @psalm-api
 */
class AdminController extends Controller {
	use Antworten;

	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private AblageMapper $ablagen,
		private RolleMapper $rollen,
		private BelegMapper $belege,
		private SperreMapper $sperren,
		private ExportMapper $exporte,
		private AblageService $ablageService,
		private SperreService $sperreService,
		private Einstellungen $einstellungen,
		private DienstClient $dienst,
		private Plaetze $plaetze,
		private Ordner $ordner,
		private Lizenz $lizenz,
		private IJobList $jobs,
		private IUserManager $nutzer,
		private IGroupManager $gruppen,
		private ITimeFactory $zeit,
		private VerlaufAnker $anker,
		private Zugang $zugang,
		private Anzeigenamen $namen,
		private AvvSpeicher $avvSpeicher,
		private Regelstand $regelstand,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return (string)$this->session->getUser()?->getUID();
	}

	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/stand')]
	public function stand(): JSONResponse {
		$ablagen = [];
		foreach ($this->ablagen->alle() as $a) {
			$ablagen[] = $this->ablageArray($a);
		}
		$grenze = $this->lizenz->plaetze();
		return new JSONResponse([
			'ablagen' => $ablagen,
			'plus' => ['eingang' => $this->lizenz->hat('eingang'), 'pruefdienst' => $this->zugang->erlaubt(), 'sperre' => $this->lizenz->hat('sperre'), 'mail' => $this->lizenz->hat('mail'),
				// gepflegte Inhalte (Regelstand, Codelisten) gibt es auch im Test, den externen Prüfdienst nicht
				'inhalte' => $this->lizenz->hat('pruefdienst')],
			'plaetze' => ['genutzt' => $this->plaetze->genutzt(), 'grenze' => $grenze, 'ueberschritten' => $this->plaetze->ueberschritten($grenze)],
			'pruefdienst' => ['an' => $this->einstellungen->pruefdienstAn(), 'test' => $this->zugang->gesperrt(), 'test_freigabe' => $this->zugang->testFreigabe(), 'test_je_tag' => Zugang::TEST_JE_TAG, 'zustimmung' => $this->zustimmung(), 'avv_noetig' => $this->zugang->avvNoetig(), 'avv_grund' => $this->zugang->avvGrund(), 'avv_laeuft' => $this->avvSpeicher->laeuft(), 'schluessel_da' => $this->einstellungen->pruefdienstSchluessel() !== []],
			'muster_standard' => Ablagepfad::STANDARD,
			'scan_laeuft' => $this->jobs->has(ScanJob::class, null) || $this->einstellungen->scanStand() > 0,
			'echter_admin' => $this->gruppen->isAdmin($this->uid()),
			// Regelstand der lokalen Prüfung: Herkunft, Formate, Neuerungen, Fristen (gratis lesbar, mit Plus aktuell)
			'regelstand' => $this->regelstand->uebersicht(),
		]);
	}

	/** @return array<array-key, mixed> */
	private function ablageArray(Ablage $a): array {
		try {
			$eingang = Ordner::relativ($this->ordner->eingang($a));
		} catch (\Throwable) {
			$eingang = null;
		}
		try {
			$ablage = Ordner::relativ($this->ordner->ablage($a));
		} catch (\Throwable) {
			$ablage = null;
		}
		return ['muster' => Ablagepfad::normalisiere($a->getMuster())] + $a->jsonSerialize() + [
			'eingang_pfad' => $eingang,
			'ablage_pfad' => $ablage,
			'rollen' => array_map(static fn ($r): array => $r->jsonSerialize(), $this->rollen->fuerAblage($a->getId())),
			'belege' => $this->belege->anzahl($a->getId()),
			'exporte' => array_map(static fn (Export $e): array => $e->alsArray(), $this->exporte->fuerAblage($a->getId(), 10)),
		];
	}

	#[Plus('eingang')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/ablagen')]
	#[PasswordConfirmationRequired]
	public function ablageAnlegen(): JSONResponse {
		try {
			$a = $this->ablageService->anlegen($this->request->getParams(), $this->uid(), $this->gruppen->isAdmin($this->uid()));
		} catch (EingabeFehler $e) {
			return self::fehler($e->feld, $e->feld === 'besitzer_fremd' ? Http::STATUS_FORBIDDEN : Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse(['ablage' => $this->ablageArray($a)], Http::STATUS_CREATED);
	}

	#[Plus('eingang')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/admin/ablagen/{id}', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function ablageAendern(int $id): JSONResponse {
		$a = $this->ablagen->finde($id);
		if ($a === null) {
			return self::nichtGefunden();
		}
		try {
			$a = $this->ablageService->aendern($a, $this->request->getParams(), $this->uid());
		} catch (EingabeFehler $e) {
			return self::fehler($e->feld);
		}
		return new JSONResponse(['ablage' => $this->ablageArray($a)]);
	}

	#[Gratis]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/admin/ablagen/{id}', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function ablageLoeschen(int $id): JSONResponse {
		$a = $this->ablagen->finde($id);
		if ($a === null) {
			return self::nichtGefunden();
		}
		try {
			$this->ablageService->loeschen($a);
		} catch (EingabeFehler $e) {
			return self::fehler($e->feld, Http::STATUS_CONFLICT);
		}
		return new JSONResponse(['ok' => true]);
	}

	/**
	 * Rollen vergeben nur echte Admins (Sicherheit-3 Nr. 72): Ein delegierter Admin könnte sonst eine Rolle an eine
	 * Gruppe geben, der er später beitritt, oder an ein Zweitkonto, und danach jede Ablage lesen.
	 *
	 * @param list<mixed> $rollen
	 */
	#[Plus('eingang')]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/admin/ablagen/{id}/rollen', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function rollenSetzen(int $id, array $rollen = []): JSONResponse {
		$a = $this->ablagen->finde($id);
		if ($a === null) {
			return self::nichtGefunden();
		}
		try {
			$this->ablageService->rollenSetzen($a, $rollen, $this->lizenz->plaetze(), $this->uid(), $this->gruppen->isAdmin($this->uid()));
		} catch (EingabeFehler $e) {
			return self::fehler($e->feld, match ($e->feld) {
				'plaetze' => Http::STATUS_CONFLICT,
				'selbst' => Http::STATUS_FORBIDDEN,
				default => Http::STATUS_BAD_REQUEST,
			});
		}
		return new JSONResponse(['ablage' => $this->ablageArray($a)]);
	}

	/** Nutzer und Gruppen für die Rollenvergabe suchen. */
	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/suche')]
	public function suche(string $q = ''): JSONResponse {
		$q = mb_substr(trim($q), 0, 64);
		$aus = [];
		foreach ($this->nutzer->searchDisplayName($q, 10) as $u) {
			$aus[] = ['typ' => 'user', 'wer' => $u->getUID(), 'name' => $u->getDisplayName()];
		}
		foreach ($this->gruppen->search($q, 10) as $g) {
			$aus[] = ['typ' => 'group', 'wer' => $g->getGID(), 'name' => $g->getDisplayName()];
		}
		return new JSONResponse(['treffer' => $aus]);
	}

	/** Prüfdienst einschalten: Plus „pruefdienst“ und Zustimmung zur Auftragsverarbeitung. */
	#[Plus('pruefdienst')]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/pruefdienst/an')]
	#[PasswordConfirmationRequired]
	public function pruefdienstAn(bool $zustimmung = false): JSONResponse {
		if ($this->zugang->gesperrt()) {
			// Recht (RECHTSTEXTE-APPS.md, Restrisiko 2): im Test ohne Freigabe des Lizenzservers kein externer Prüfdienst
			return self::fehler(Zugang::FEHLER_TEST, Http::STATUS_FORBIDDEN);
		}
		// AVV Prüfdienst (VORSITZ-2): Wo der Vertrag nötig ist (Test; Plus nur mit Pflicht des Lizenzservers), schaltet nur
		// ein laufender Vertrag mit bestätigter Adresse ein, kein Häkchen. Plus ohne Pflicht: wie bisher mit Zustimmung
		// (gedeckt durch den AVV im Kundenkonto) oder mit einem freiwillig geschlossenen AVV.
		$avv = $this->zugang->avvGrund();
		if ($avv !== null) {
			return self::fehler($avv, Http::STATUS_FORBIDDEN);
		}
		if (!$zustimmung && !$this->zugang->avvNoetig() && !$this->avvSpeicher->laeuft()) {
			return self::fehler('zustimmung');
		}
		$this->einstellungen->pruefdienstSetzen(true, $this->uid(), $this->zeit->getTime());
		return $this->pruefdienstAntwort();
	}

	/** Prüfdienst ausschalten: immer möglich, auch ohne Lizenz. */
	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/pruefdienst/aus')]
	public function pruefdienstAus(): JSONResponse {
		$this->einstellungen->pruefdienstSetzen(false, $this->uid(), $this->zeit->getTime());
		return $this->pruefdienstAntwort();
	}

	private function pruefdienstAntwort(): JSONResponse {
		return new JSONResponse(['an' => $this->einstellungen->pruefdienstAn(), 'zustimmung' => $this->zustimmung()]);
	}

	/** @return array{uid: string, zeit: int, name: ?string}|null */
	private function zustimmung(): ?array {
		$z = $this->einstellungen->pruefdienstZustimmung();
		return $z === null ? null : $z + ['name' => $this->namen->fuer($z['uid'])];
	}

	/** Verbindung zum Prüfdienst testen (GET /v1/stand, öffentlich, ohne Schlüssel und ohne Rechnung). */
	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/pruefdienst/stand')]
	#[UserRateLimit(limit: 20, period: 600)]
	public function pruefdienstStand(): JSONResponse {
		$s = $this->dienst->stand();
		return $s === null ? self::fehler('nicht_erreichbar', Http::STATUS_SERVICE_UNAVAILABLE) : new JSONResponse(['stand' => $s]);
	}

	/** Vorhandene Dateien nach E-Rechnungen durchsuchen (gratis: setzt nur Metadaten). */
	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/scan')]
	public function scan(): JSONResponse {
		if (!$this->jobs->has(ScanJob::class, null)) {
			$this->jobs->add(ScanJob::class, null);
		}
		return new JSONResponse(['ok' => true]);
	}

	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/sperren')]
	public function sperren(int $ablage = 0): JSONResponse {
		$liste = $this->sperren->fuerAblage($ablage);
		$a = $this->ablagen->finde($ablage);
		return new JSONResponse(['sperren' => array_map(function (Sperre $s) use ($a): array {
			$d = $a === null ? null : $this->ordner->datei($a, $s->getFileId());
			return $s->alsArray() + ['pfad' => ($d === null ? null : Ordner::relativ($d)), 'aufgehoben_von_name' => $this->namen->fuer($s->getAufgehobenVon())];
		}, $liste)]);
	}

	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/sperren/{id}/aufheben', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function aufheben(int $id, string $grund = ''): JSONResponse {
		$s = $this->sperren->finde($id);
		if ($s === null) {
			return self::nichtGefunden();
		}
		if ($s->getAufgehobenAm() !== null) {
			return self::fehler('schon_aufgehoben', Http::STATUS_CONFLICT);
		}
		try {
			$s = $this->sperreService->aufheben($s, $this->uid(), $grund);
		} catch (\InvalidArgumentException) {
			return self::fehler('grund_fehlt');
		}
		return new JSONResponse(['sperre' => $s->alsArray()]);
	}

	/** Integritätsprotokoll (CSV) einer Ablage zum Aufbewahren außerhalb der Nextcloud. */
	#[Gratis]
	#[NoCSRFRequired]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/sperren/protokoll')]
	public function protokoll(int $ablage = 0): Response {
		$a = $this->ablagen->finde($ablage);
		if ($a === null) {
			return self::nichtGefunden();
		}
		$aus = "\xEF\xBB\xBF" . Csv::zeile(['Datei-ID', 'Pfad', 'SHA-256', 'Größe', 'Gesperrt am', 'Gesperrt bis', 'Geprüft am', 'Stand', 'Aufgehoben am', 'Aufgehoben von', 'Grund']);
		foreach ($this->sperren->fuerAblage($a->getId(), 100000) as $s) {
			$d = $this->ordner->datei($a, $s->getFileId());
			$aus .= Csv::zeile([(string)$s->getFileId(), ($d === null ? null : Ordner::relativ($d)), $s->getSha256(), (string)$s->getGroesse(), gmdate('Y-m-d H:i', $s->getGesetztAm()), $s->getGesperrtBis(), $s->getGeprueftAm() === null ? null : gmdate('Y-m-d H:i', $s->getGeprueftAm()), $s->getPruefStand(), $s->getAufgehobenAm() === null ? null : gmdate('Y-m-d H:i', $s->getAufgehobenAm()), $s->getAufgehobenVon(), $s->getAufgehobenGrund()]);
		}
		// Kettenende des Verlaufs (Sicherheit-2 Nr. 18): Anzahl und letzter Kettenwert zum Aufheben außerhalb
		$k = $this->anker->pruefe($a);
		$aus .= Csv::zeile([]) . Csv::zeile(['Prüfkette Verlauf', 'Einträge', 'Letzter Kettenwert', 'Prüfung'])
			. Csv::zeile(['', (string)$k['geprueft'], $k['ende'], VerlaufService::ergebnisText($k)]);
		return new DataDownloadResponse($aus, self::dateiname('integritaet-' . $a->getName()) . '.csv', 'text/csv; charset=utf-8');
	}
}
