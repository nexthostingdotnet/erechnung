<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Pruefung\AvvDienst;
use OCA\ERechnung\Pruefung\AvvFehler;
use OCA\ERechnung\Pruefung\AvvSpeicher;
use OCA\ERechnung\Service\Einstellungen;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Vertrag zur Auftragsverarbeitung für den Prüfdienst (AVV, VORSITZ-2). Nur echte Admins: bewusst ohne
 * #[NoAdminRequired] und ohne #[AuthorizedAdminSetting], delegierte Admins schließen keinen Vertrag für den
 * Verantwortlichen. Abschluss und Ende mit Passwortbestätigung. #[Gratis]: Ob die Nextcloud den Vertrag schließen darf,
 * entscheidet der Lizenzserver; Kopie und Ende gehen auch nach dem Ende der Lizenz.
 *
 * @psalm-api
 */
class AvvController extends Controller {
	use Antworten;

	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private AvvDienst $dienst,
		private AvvSpeicher $speicher,
		private Einstellungen $einstellungen,
		private ITimeFactory $zeit,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Vertragstext (Vorlage mit Platzhaltern) in de oder en. */
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/avv/text')]
	#[UserRateLimit(limit: 30, period: 600)]
	public function text(string $sprache = 'de'): JSONResponse {
		try {
			return new JSONResponse($this->dienst->text($sprache));
		} catch (AvvFehler $e) {
			return self::avvFehler($e);
		}
	}

	/** Lokaler Stand und Stand des Lizenzservers (E-Mail bestätigt, Pflicht, Fassungen). */
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/avv/stand')]
	#[UserRateLimit(limit: 60, period: 600)]
	public function stand(bool $neu = true): JSONResponse {
		$fehler = null;
		if ($neu) {
			try {
				$this->dienst->stand();
			} catch (AvvFehler $e) {
				$fehler = $e->grund;
			}
		}
		$ende = $this->ausWennBeendet();
		return new JSONResponse($this->antwort() + ['fehler' => $fehler, 'dienst_aus' => $ende]);
	}

	/** Vertrag verbindlich abschließen (Nextcloud-Passwort). */
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/avv/abschluss')]
	#[PasswordConfirmationRequired]
	#[UserRateLimit(limit: 10, period: 3600)]
	public function abschluss(
		string $fassung = '', string $sprache = '', string $sha256 = '', string $name = '', string $land = '', string $email = '',
		string $anschrift = '', string $dsb = '', string $vertreter = '', string $rolle = '', string $auftraggeber = '',
		bool $gelesen = false, bool $vertretung_beruflich = false, bool $genehmigung = false,
	): JSONResponse {
		/** @var mixed $aktuell */
		$aktuell = $this->speicher->stand()['aktuelle_fassung'] ?? null;
		if ($this->speicher->laeuft() && (!is_string($aktuell) || $aktuell === ($this->speicher->nachweis()['fassung'] ?? null))) {
			// ein laufender Vertrag je Nextcloud; Angaben ändern = beenden und neu abschließen. Neue Fassung: der
			// Lizenzserver beendet den alten Vertrag beim Abschluss (neue_fassung)
			return self::fehler('avv_laeuft', Http::STATUS_CONFLICT);
		}
		$uid = (string)$this->session->getUser()?->getUID();
		try {
			$this->dienst->abschluss(compact('fassung', 'sprache', 'sha256', 'name', 'land', 'email', 'anschrift', 'dsb', 'vertreter', 'rolle',
				'auftraggeber', 'gelesen', 'vertretung_beruflich', 'genehmigung'), $uid);
		} catch (AvvFehler $e) {
			return self::avvFehler($e);
		}
		// Lokaler Vermerk, wer in dieser Nextcloud abgeschlossen hat (uid bleibt hier, ANFORDERUNGEN 3.3)
		$this->einstellungen->avvAbschlussVermerken($uid, $this->zeit->getTime());
		return new JSONResponse($this->antwort());
	}

	/** Bestätigungsmail erneut senden (höchstens 3 am Tag, zählt der Lizenzserver). */
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/avv/mail')]
	#[UserRateLimit(limit: 5, period: 3600)]
	public function mail(): JSONResponse {
		try {
			$s = $this->dienst->mailErneut();
		} catch (AvvFehler $e) {
			return self::avvFehler($e);
		}
		return new JSONResponse($this->antwort() + ['gesendet' => $s['gesendet'] ?? false]);
	}

	/** Vertrag beenden: Prüfdienst sofort aus, Kopie bleibt. */
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/avv/ende')]
	#[PasswordConfirmationRequired]
	#[UserRateLimit(limit: 10, period: 3600)]
	public function ende(): JSONResponse {
		$uid = (string)$this->session->getUser()?->getUID();
		// erst lokal aus: ab hier geht keine Rechnung mehr hinaus, auch wenn der Lizenzserver nicht erreichbar ist
		$this->einstellungen->pruefdienstSetzen(false, $uid, $this->zeit->getTime());
		try {
			$this->dienst->ende();
		} catch (AvvFehler $e) {
			return self::avvFehler($e);
		}
		return new JSONResponse($this->antwort());
	}

	/** Kopie des Vertrags (HTML, druckbar) mit eingesetzten Angaben. */
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/avv/kopie')]
	public function kopie(): Response {
		$html = $this->dienst->kopie();
		$id = (string)($this->speicher->nachweis()['nachweis_id'] ?? '');
		if ($html === null || $id === '') {
			return self::fehler('kein_vertrag', Http::STATUS_NOT_FOUND);
		}
		return new DataDownloadResponse($html, self::dateiname('AVV-Pruefdienst-' . $id) . '.html', 'text/html; charset=utf-8');
	}

	/** @return array<string, mixed> */
	private function antwort(): array {
		$n = $this->speicher->nachweis();
		$nachweis = null;
		if ($n !== null) {
			$nachweis = [];
			foreach (['nachweis_id', 'zeit', 'fassung', 'sprache', 'name', 'land', 'email', 'anschrift', 'dsb', 'vertreter', 'rolle', 'auftraggeber', 'adresse', 'ende', 'ende_grund'] as $k) {
				/** @psalm-suppress MixedAssignment Werte aus dem eigenen, signierten Nachweis */
				$nachweis[$k] = $n[$k] ?? null;
			}
		}
		return ['nachweis' => $nachweis, 'laeuft' => $this->speicher->laeuft(), 'grund' => $this->speicher->grund(), 'server' => $this->speicher->stand(),
			'pruefdienst_an' => $this->einstellungen->pruefdienstAn()];
	}

	/** Ist der Vertrag (laut Server) beendet, Prüfdienst lokal aus. */
	private function ausWennBeendet(): bool {
		if (!$this->speicher->laeuft() && $this->speicher->nachweis() !== null && $this->einstellungen->pruefdienstAn()) {
			$this->einstellungen->pruefdienstSetzen(false, (string)$this->session->getUser()?->getUID(), $this->zeit->getTime());
			return true;
		}
		return false;
	}

	private static function avvFehler(AvvFehler $e): JSONResponse {
		$status = match ($e->http) {
			403 => Http::STATUS_FORBIDDEN,
			409 => Http::STATUS_CONFLICT,
			422 => Http::STATUS_UNPROCESSABLE_ENTITY,
			429 => Http::STATUS_TOO_MANY_REQUESTS,
			default => Http::STATUS_SERVICE_UNAVAILABLE,
		};
		$j = ['fehler' => $e->grund];
		if ($e->feld !== null) {
			$j['feld'] = $e->feld;
		}
		return new JSONResponse($j, $status);
	}
}
