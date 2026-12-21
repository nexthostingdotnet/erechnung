<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\BerichtMapper;
use OCA\ERechnung\Db\LieferantMapper;
use OCA\ERechnung\Db\VerlaufMapper;
use OCA\ERechnung\Eingang\LieferantService;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Lizenz\Plus;
use OCA\ERechnung\Modell\Betrag;
use OCA\ERechnung\Pruefung\BerichtService;
use OCA\ERechnung\Service\Anzeigenamen;
use OCA\ERechnung\Service\Rechte;
use OCA\ERechnung\Service\StatusFehler;
use OCA\ERechnung\Service\StatusService;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Eingangsliste und Belege. Lesen: jede Rolle (auch nach Ablauf der Lizenz). Schreiben: Plus („eingang“ bzw.
 * „freigabe“) und passende Rolle. Nutzer ohne Rolle sehen keine Belege (404, nicht 403, damit nichts verraten wird).
 *
 * @psalm-api
 */
class BelegController extends Controller {
	use Antworten;

	public const MAX_UPLOAD = 50 * 1024 * 1024;
	private const UPLOAD_ENDUNGEN = ['xml', 'pdf', 'png', 'jpg', 'jpeg', 'tif', 'tiff', 'webp', 'heic'];

	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private AblageMapper $ablagen,
		private BelegMapper $belege,
		private BerichtMapper $berichte,
		private VerlaufMapper $verlauf,
		private LieferantMapper $lieferanten,
		private Rechte $rechte,
		private StatusService $status,
		private Verarbeitung $verarbeitung,
		private Ordner $ordner,
		private RechnungsLeser $leser,
		private BerichtService $berichtService,
		private VerlaufService $verlaufService,
		private Lizenz $lizenz,
		private ITimeFactory $zeit,
		private Anzeigenamen $namen,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return (string)$this->session->getUser()?->getUID();
	}

	/** @return array{0: Ablage, 1: Beleg}|null */
	private function beleg(int $id, string $aktion = 'lesen'): ?array {
		$b = $this->belege->finde($id);
		$a = $b === null ? null : $this->ablagen->finde($b->getAblageId());
		if ($b === null || $a === null || !$this->rechte->darf($this->uid(), $a, $aktion)) {
			return null;
		}
		return [$a, $b];
	}

	#[Gratis]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/ablagen')]
	public function ablagen(): JSONResponse {
		$uid = $this->uid();
		$liste = $this->rechte->ablagenFuer($uid);
		$zahlen = $this->belege->zaehleStatus(array_map(static fn (Ablage $a): int => $a->getId(), $liste));
		$aus = [];
		foreach ($liste as $a) {
			$rechte = [];
			foreach (array_keys(Rechte::AKTIONEN) as $akt) {
				$rechte[$akt] = $this->rechte->darf($uid, $a, $akt);
			}
			$aus[] = ['id' => $a->getId(), 'name' => $a->getName(), 'vier_augen' => $a->getVierAugen() === 1, 'rechte' => $rechte, 'rollen' => $this->rechte->rollen($uid)[$a->getId()] ?? []];
		}
		return new JSONResponse([
			'ablagen' => $aus,
			'zaehlung' => $zahlen,
			'plus' => ['eingang' => $this->lizenz->hat('eingang'), 'freigabe' => $this->lizenz->hat('freigabe'), 'export' => $this->lizenz->hat('export'), 'pruefdienst' => $this->berichtService->erlaubt()],
		]);
	}

	#[Gratis]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/belege')]
	public function liste(?int $ablage = null, ?string $status = null, ?string $suche = null, ?string $von = null, ?string $bis = null, ?int $lieferant = null, int $versatz = 0, ?string $pruefung = null): JSONResponse {
		$ids = array_map(static fn (Ablage $a): int => $a->getId(), $this->rechte->ablagenFuer($this->uid()));
		if ($ablage !== null) {
			$ids = in_array($ablage, $ids, true) ? [$ablage] : [];
		}
		if ($status !== null && !in_array($status, Beleg::STATUS, true) && $status !== 'faellig') {
			return self::fehler('status');
		}
		foreach ([$von, $bis] as $t) {
			if ($t !== null && $t !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $t) !== 1) {
				return self::fehler('datum');
			}
		}
		$filter = ['status' => $status === 'faellig' ? null : $status, 'pruefung' => $pruefung === 'fehler' ? 'fehler' : null, 'suche' => $suche === null ? null : mb_substr($suche, 0, 100), 'von' => ($von === '' ? null : $von), 'bis' => ($bis === '' ? null : $bis), 'lieferant' => $lieferant];
		if ($status === 'faellig') {
			// in der Abfrage, nicht danach: sonst fehlen fällige Rechnungen, sobald mehr als 200 neuere Belege da sind
			$filter['faellig_bis'] = gmdate('Y-m-d', $this->zeit->getTime() + 7 * 86400);
		}
		$liste = $this->belege->liste($ids, $filter, 200, max(0, $versatz));
		return new JSONResponse(['belege' => array_map(static fn (Beleg $b): array => $b->alsListe(), $liste)]);
	}

	#[Gratis]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/belege/{id}', requirements: ['id' => '\d+'])]
	public function zeige(int $id): JSONResponse {
		$ab = $this->beleg($id);
		if ($ab === null) {
			return self::nichtGefunden();
		}
		[$a, $b] = $ab;
		$moeglich = $this->status->moeglich($this->uid(), $a, $b);
		if (!$this->lizenz->hat('freigabe')) {
			foreach (['pruefen', 'freigeben', 'bezahlt', 'ablehnen', 'zurueck'] as $k) {
				$moeglich[$k] = ['erlaubt' => false, 'grund' => 'plus'];
			}
		}
		if (!$this->lizenz->hat('eingang')) {
			foreach (['behalten', 'verwerfen'] as $k) {
				$moeglich[$k] = ['erlaubt' => false, 'grund' => 'plus'];
			}
		}
		$dubletteVon = $b->getDubletteVon();
		$original = $dubletteVon === null ? null : $this->belege->finde($dubletteVon);
		$bericht = $this->berichte->letzterFuerBeleg($b->getId());
		// Sicherheit-6 Nr. 134: Passt der Bericht nicht mehr zum aktuellen Inhalt, sagt die Ansicht „veraltet“
		$datei = $bericht === null ? null : $this->ordner->datei($a, $b->getFileId());
		$berichtAnzeige = $bericht?->alsAnzeige($datei === null ? null : $this->berichtService->aktuellerXmlHash($datei, $b));
		return new JSONResponse([
			'beleg' => $b->alsDetail() + [
				'geprueft_von_name' => $this->namen->fuer($b->getGeprueftVon()),
				'freigegeben_von_name' => $this->namen->fuer($b->getFreigegebenVon()),
			],
			'ablage' => ['id' => $a->getId(), 'name' => $a->getName(), 'vier_augen' => $a->getVierAugen() === 1],
			'aktionen' => $moeglich,
			'felder_moeglich' => $b->getArt() === 'sonstig' && $b->getStatus() === 'neu' && $this->lizenz->hat('eingang') && $this->rechte->darf($this->uid(), $a, 'felder'),
			'pruefen_moeglich' => $b->getArt() === 'erechnung' && $this->berichtService->erlaubt() && $this->rechte->darf($this->uid(), $a, 'pruefen'),
			'pruefdienst_an' => $this->berichtService->dienstAn(),
			'original' => $original === null || $original->getAblageId() !== $a->getId() ? null : $original->alsListe(),
			'bericht' => $berichtAnzeige,
			'verlauf' => array_map(fn ($v): array => $v->alsArray() + ['uid_name' => $this->namen->fuer($v->getUid())], $this->verlauf->fuerBeleg($b->getId())),
		]);
	}

	/** Lesbare Rechnung zum Beleg (Zugriff über die Rolle, nicht über eine Freigabe der Datei). */
	#[Gratis]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/belege/{id}/rechnung', requirements: ['id' => '\d+'])]
	public function rechnung(int $id): JSONResponse {
		$ab = $this->beleg($id);
		$d = $ab === null ? null : $this->ordner->datei($ab[0], $ab[1]->getFileId());
		if ($d === null) {
			return self::nichtGefunden();
		}
		$r = RechnungController::lesen($this->leser, $d);
		return $r instanceof JSONResponse ? $r : new JSONResponse($r);
	}

	#[Gratis]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/belege/{id}/anhang/{nr}', requirements: ['id' => '\d+', 'nr' => '\d+'])]
	public function anhang(int $id, int $nr): Response {
		$ab = $this->beleg($id);
		$d = $ab === null ? null : $this->ordner->datei($ab[0], $ab[1]->getFileId());
		if ($d === null) {
			return self::nichtGefunden();
		}
		return RechnungController::anhangAntwort($this->leser, $d, $nr);
	}

	/** Originaldatei herunterladen (immer als Download). */
	#[Gratis]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/belege/{id}/datei', requirements: ['id' => '\d+'])]
	public function datei(int $id): Response {
		$ab = $this->beleg($id);
		$d = $ab === null ? null : $this->ordner->datei($ab[0], $ab[1]->getFileId());
		$f = $d?->fopen('r');
		if ($d === null || $f === false || $f === null) {
			return self::nichtGefunden();
		}
		$r = new StreamResponse($f);
		$r->addHeader('Content-Type', 'application/octet-stream');
		$r->addHeader('Content-Disposition', 'attachment; filename="' . self::dateiname($d->getName()) . '"');
		$r->addHeader('X-Content-Type-Options', 'nosniff');
		$r->addHeader('Content-Security-Policy', "default-src 'none'; sandbox");
		return $r;
	}

	/** Plus „eingang“: Rechnung hochladen (Rolle Bearbeiter). */
	#[Plus('eingang')]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/belege/hochladen')]
	public function hochladen(int $ablage = 0): JSONResponse {
		// Größer als post_max_size: PHP verwirft alle Felder, auch die Ablage. Ohne diese Zeile hieße es „nicht gefunden“.
		/** @var array{error?: int, tmp_name?: string, size?: int, name?: string}|null $datei */
		$datei = $this->request->getUploadedFile('datei');
		if ($ablage === 0 && $datei === null && (int)$this->request->getHeader('Content-Length') > 0) {
			return self::fehler('zu_gross_server', Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		$a = $this->ablagen->finde($ablage);
		if ($a === null || !$this->rechte->darf($this->uid(), $a, 'lesen')) {
			return self::nichtGefunden();
		}
		if (!$this->rechte->darf($this->uid(), $a, 'hochladen')) {
			return self::verboten('rolle');
		}
		$tmp = $datei['tmp_name'] ?? '';
		if (in_array($datei['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
			return self::fehler('zu_gross_server', Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		if (($datei['error'] ?? 1) !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
			return self::fehler('upload');
		}
		if (($datei['size'] ?? 0) > self::MAX_UPLOAD || filesize($tmp) > self::MAX_UPLOAD) {
			return self::fehler('zu_gross', Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		$name = $datei['name'] ?? 'beleg';
		if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::UPLOAD_ENDUNGEN, true)) {
			return self::fehler('dateityp', Http::STATUS_UNSUPPORTED_MEDIA_TYPE);
		}
		$bytes = (string)file_get_contents($tmp);
		$b = $this->verarbeitung->ablegenUndVerarbeiten($a, $name, $bytes, 'upload', null, $this->uid());
		if ($b === null) {
			return new JSONResponse(['beleg' => null, 'hinweis' => 'nicht_erkannt'], Http::STATUS_ACCEPTED);
		}
		return new JSONResponse(['beleg' => $b->alsListe()], Http::STATUS_CREATED);
	}

	/** Statuswechsel (prüfen, freigeben, bezahlt, ablehnen, zurück): Plus „freigabe“, Rolle laut StatusService. */
	#[Plus('freigabe')]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 300, period: 600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/belege/{id}/status', requirements: ['id' => '\d+'])]
	public function status(int $id, string $aktion = '', ?string $grund = null, ?string $bezahlt_am = null, ?string $notiz = null): JSONResponse {
		if (in_array($aktion, ['behalten', 'verwerfen'], true)) {
			return self::fehler('aktion');
		}
		return $this->wechsel($id, $aktion, ['grund' => $grund, 'bezahlt_am' => $bezahlt_am, 'notiz' => $notiz]);
	}

	/** Doppel behalten oder verwerfen: Plus „eingang“, Rolle Bearbeiter. */
	#[Plus('eingang')]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 300, period: 600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/belege/{id}/doppel', requirements: ['id' => '\d+'])]
	public function doppel(int $id, string $aktion = '', ?string $grund = null): JSONResponse {
		if (!in_array($aktion, ['behalten', 'verwerfen'], true)) {
			return self::fehler('aktion');
		}
		return $this->wechsel($id, $aktion, ['grund' => $grund]);
	}

	/** @param array{grund?: ?string, bezahlt_am?: ?string, notiz?: ?string} $daten */
	private function wechsel(int $id, string $aktion, array $daten): JSONResponse {
		$ab = $this->beleg($id);
		if ($ab === null) {
			return self::nichtGefunden();
		}
		[$a, $b] = $ab;
		try {
			$b = $this->status->wechsle($this->uid(), $a, $b, $aktion, $daten);
		} catch (StatusFehler $e) {
			return self::fehler($e->grund, in_array($e->grund, ['rolle', 'vier_augen'], true) ? Http::STATUS_FORBIDDEN : Http::STATUS_CONFLICT);
		}
		// Behaltene Doppel werden jetzt normal abgelegt
		if ($aktion === 'behalten') {
			$d = $this->ordner->datei($a, $b->getFileId());
			if ($d !== null && $b->getArt() === 'erechnung') {
				$this->verarbeitung->ablegen($a, $b, $d);
			}
		}
		return new JSONResponse(['beleg' => $b->alsDetail()]);
	}

	/** Plus „eingang“: Felder eines Belegs ohne E-Rechnung von Hand nachtragen; danach Ablage und Sperre. */
	#[Plus('eingang')]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/belege/{id}/felder', requirements: ['id' => '\d+'])]
	public function felder(int $id, string $lieferant = '', string $nummer = '', string $datum = '', string $brutto = '', string $faellig = ''): JSONResponse {
		$ab = $this->beleg($id);
		if ($ab === null) {
			return self::nichtGefunden();
		}
		[$a, $b] = $ab;
		if (!$this->rechte->darf($this->uid(), $a, 'felder')) {
			return self::verboten('rolle');
		}
		if ($b->getArt() !== 'sonstig' || $b->getStatus() !== 'neu') {
			return self::fehler('status', Http::STATUS_CONFLICT);
		}
		$lieferant = trim($lieferant);
		$nummer = trim($nummer);
		$wert = Betrag::ausEingabe($brutto);
		$ok = static fn (string $t): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $t) === 1 && checkdate((int)substr($t, 5, 2), (int)substr($t, 8, 2), (int)substr($t, 0, 4));
		if ($lieferant === '' || mb_strlen($lieferant) > 300 || $nummer === '' || mb_strlen($nummer) > 200 || !$ok($datum) || $wert === null || ($faellig !== '' && !$ok($faellig))) {
			return self::fehler('felder');
		}
		$schluessel = LieferantService::schluessel(null, null, $lieferant);
		$l = $schluessel === null ? null : $this->lieferanten->mitSchluessel($a->getId(), $schluessel);
		$b->setLieferantName($lieferant);
		$b->setLieferantId($l?->getId());
		$b->setRechnungsnr($nummer);
		$b->setRechnungsnrNorm(mb_strtolower((string)preg_replace('/\s+/u', '', $nummer)));
		$b->setRechnungsdatum($datum);
		$b->setBrutto(Betrag::zweiStellen(Betrag::runde2($wert)));
		$b->setFaelligAm($faellig !== '' ? $faellig : null);
		$b->setGeaendert($this->zeit->getTime());
		$b = $this->belege->update($b);
		$this->verlaufService->schreibe($a->getId(), $b->getId(), $this->uid(), 'felder');
		$d = $this->ordner->datei($a, $b->getFileId());
		if ($d !== null) {
			$this->verarbeitung->ablegen($a, $b, $d);
		}
		return new JSONResponse(['beleg' => $b->alsDetail()]);
	}

	/** Plus „pruefdienst“: Beleg (erneut) prüfen lassen. */
	#[Plus('pruefdienst')]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 300)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/belege/{id}/pruefen', requirements: ['id' => '\d+'])]
	public function pruefen(int $id): JSONResponse {
		$ab = $this->beleg($id);
		if ($ab === null) {
			return self::nichtGefunden();
		}
		[$a, $b] = $ab;
		if (!$this->rechte->darf($this->uid(), $a, 'pruefen')) {
			return self::verboten('rolle');
		}
		$d = $this->ordner->datei($a, $b->getFileId());
		if ($d === null) {
			return self::nichtGefunden();
		}
		return RechnungController::pruefAntwort($this->berichtService->pruefeDatei($d, $b, $this->uid()));
	}
}
