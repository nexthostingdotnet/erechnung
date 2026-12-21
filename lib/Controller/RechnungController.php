<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\BerichtMapper;
use OCA\ERechnung\Leser\Gelesen;
use OCA\ERechnung\Leser\KeineRechnung;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Lizenz\Plus;
use OCA\ERechnung\Pruefung\BerichtService;
use OCA\ERechnung\Service\Freigabe;
use OCA\ERechnung\Service\Rechte;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Rechnung aus einer Datei, auf die der Nutzer selbst Zugriff hat (gratis): lesbare Ansicht, Anhänge, Rohdaten.
 * Normprüfung derselben Datei: Plus „pruefdienst“.
 *
 * @psalm-api
 */
class RechnungController extends Controller {
	use Antworten;

	public const MAX_DATEI = 50 * 1024 * 1024;
	public const MAX_ROH = 2 * 1024 * 1024;

	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private IRootFolder $root,
		private RechnungsLeser $leser,
		private BerichtMapper $berichte,
		private BerichtService $berichtService,
		private BelegMapper $belege,
		private AblageMapper $ablagen,
		private Rechte $rechte,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return (string)$this->session->getUser()?->getUID();
	}

	private function datei(int $fileId): ?File {
		$n = $this->root->getUserFolder($this->uid())->getFirstNodeById($fileId);
		return $n instanceof File && $n->isReadable() ? $n : null;
	}

	/** Wie datei(), aber null bei einer Freigabe mit „Download verhindern“ (Inhalt wird herausgegeben). */
	private function dateiZumHerausgeben(int $fileId): ?File {
		$d = $this->datei($fileId);
		return $d !== null && Freigabe::downloadErlaubt($d) ? $d : null;
	}

	#[Gratis]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/rechnung/{fileId}', requirements: ['fileId' => '\d+'])]
	public function zeige(int $fileId): JSONResponse {
		$d = $this->datei($fileId);
		if ($d === null) {
			return self::nichtGefunden();
		}
		$antwort = self::lesen($this->leser, $d);
		if ($antwort instanceof JSONResponse) {
			return $antwort;
		}
		// „Download verhindern“: lesbare Ansicht ja, Roh-XML nein
		$download = Freigabe::downloadErlaubt($d);
		if (!$download) {
			$antwort['xml'] = null;
		}
		$antwort['download'] = $download;
		$bericht = $this->berichte->letzterFuerDatei($d->getId());
		$xmlHash = isset($antwort['xml_sha256']) && is_string($antwort['xml_sha256']) ? $antwort['xml_sha256'] : null;
		// Beleg zur Datei nur nennen, wenn der Nutzer die Ablage sehen darf (sonst verrät die Antwort nichts)
		$beleg = $this->belege->mitDatei($d->getId());
		$ablage = $beleg === null ? null : $this->ablagen->finde($beleg->getAblageId());
		$belegInfo = ($beleg !== null && $ablage !== null && $this->rechte->darf($this->uid(), $ablage, 'lesen'))
			? ['id' => $beleg->getId(), 'ablage_id' => $beleg->getAblageId(), 'status' => $beleg->getStatus()]
			: null;
		return new JSONResponse($antwort + [
			// Sicherheit-6 Nr. 134: Bericht gehört zur Datei-ID; „veraltet“, wenn der Inhalt seitdem ein anderer ist
			'bericht' => $bericht?->alsAnzeige($xmlHash),
			'pruefen_moeglich' => $this->berichtService->erlaubt(),
			'beleg' => $belegInfo,
		]);
	}

	#[Gratis]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/rechnung/{fileId}/anhang/{nr}', requirements: ['fileId' => '\d+', 'nr' => '\d+'])]
	public function anhang(int $fileId, int $nr): Response {
		$d = $this->dateiZumHerausgeben($fileId);
		if ($d === null) {
			return self::nichtGefunden();
		}
		return self::anhangAntwort($this->leser, $d, $nr);
	}

	/** Plus „pruefdienst“: Normprüfung über den Prüfdienst. */
	#[Plus('pruefdienst')]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 300)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/rechnung/{fileId}/pruefen', requirements: ['fileId' => '\d+'])]
	public function pruefen(int $fileId): JSONResponse {
		// Die Prüfung schickt den Inhalt an den Prüfdienst: bei „Download verhindern“ nicht
		$d = $this->dateiZumHerausgeben($fileId);
		if ($d === null) {
			return self::nichtGefunden();
		}
		// Prüfergebnis und Verlauf des Belegs nur ändern, wer dort prüfen darf; sonst nur die Datei prüfen
		$beleg = $this->belege->mitDatei($d->getId());
		if ($beleg !== null) {
			$a = $this->ablagen->finde($beleg->getAblageId());
			if ($a === null || !$this->rechte->darf($this->uid(), $a, 'pruefen')) {
				$beleg = null;
			}
		}
		return self::pruefAntwort($this->berichtService->pruefeDatei($d, $beleg, $this->uid()));
	}

	/**
	 * Gemeinsame Ansicht für Datei- und Beleg-Zugriff.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	public static function lesen(RechnungsLeser $leser, File $d): array|JSONResponse {
		if ($d->getSize() > self::MAX_DATEI) {
			return self::fehler('zu_gross', Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		try {
			$g = $leser->lies($d->getContent());
		} catch (KeineRechnung $e) {
			return new JSONResponse(['fehler' => 'keine_rechnung', 'grund' => $e->grund], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
		return self::alsArray($g, $d);
	}

	/** @return array<string, mixed> */
	private static function alsArray(Gelesen $g, File $d): array {
		return [
			'datei' => ['id' => $d->getId(), 'name' => $d->getName(), 'mime' => $d->getMimetype(), 'groesse' => $d->getSize(), 'pdf' => $g->ausPdf],
			'erkennung' => $g->erkennung->alsArray($g->ausPdf) + ['nur_buchungshilfe' => $g->erkennung->nurBuchungshilfe(), 'eingeschraenkt' => $g->erkennung->eingeschraenkt()],
			'rechnung' => $g->rechnung?->alsArray(),
			'auffaellig' => $g->auffaellig,
			'regelstand' => $g->regelstand,
			'xml' => strlen($g->xml) <= self::MAX_ROH ? $g->xml : null,
			'xml_sha256' => hash('sha256', $g->xml),
		];
	}

	public static function anhangAntwort(RechnungsLeser $leser, File $d, int $nr): Response {
		if ($d->getSize() > self::MAX_DATEI) {
			return self::fehler('zu_gross', Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		try {
			$a = $leser->anhang($leser->lies($d->getContent()), $nr);
		} catch (KeineRechnung) {
			$a = null;
		}
		if ($a === null) {
			return self::nichtGefunden();
		}
		// Immer als Download, nie im Browser darstellen (Anhänge sind fremde Inhalte)
		$r = new DataDownloadResponse($a['bytes'], self::dateiname($a['dateiname'], 'anhang-' . $nr), 'application/octet-stream');
		$r->addHeader('X-Content-Type-Options', 'nosniff');
		$r->addHeader('Content-Security-Policy', "default-src 'none'; sandbox");
		return $r;
	}

	/** @param array{status: 'ok', bericht: \OCA\ERechnung\Db\Bericht}|array{status: 'fehler', fehler: string, wiederholen: bool} $r */
	public static function pruefAntwort(array $r): JSONResponse {
		if (isset($r['bericht'])) {
			// gerade geprüft: gehört zum aktuellen Inhalt
			return new JSONResponse(['bericht' => $r['bericht']->alsArray() + ['veraltet' => false]]);
		}
		$code = $r['fehler'] ?? 'unbekannt';
		$status = match ($code) {
			'plus_noetig', 'nicht_berechtigt', 'test_ohne_pruefdienst', 'avv_fehlt', 'avv_email_offen' => Http::STATUS_FORBIDDEN,
			'dienst_aus', 'keine_pruefung' => Http::STATUS_CONFLICT,
			'kein_xml', 'keine_rechnung', 'format_unbekannt', 'zu_gross' => Http::STATUS_UNPROCESSABLE_ENTITY,
			default => Http::STATUS_SERVICE_UNAVAILABLE,
		};
		return self::fehler($code, $status);
	}
}
