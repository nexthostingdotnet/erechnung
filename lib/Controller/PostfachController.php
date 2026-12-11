<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\MailMapper;
use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Lizenz\Gratis;
use OCA\ERechnung\Lizenz\Plus;
use OCA\ERechnung\Mail\Abruf;
use OCA\ERechnung\Mail\Fabrik;
use OCA\ERechnung\Mail\MailFehler;
use OCA\ERechnung\Mail\Postfaecher;
use OCA\ERechnung\Service\EingabeFehler;
use OCA\ERechnung\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Postfächer für den Mail-Eingang (nur Admins: bewusst ohne #[NoAdminRequired]; delegierbar über
 * „Verwaltungsrechte delegieren“ mit #[AuthorizedAdminSetting] und lib/Settings/AdminSettings.php).
 * Lesen und Löschen gehen immer, Anlegen, Ändern, Testen und Abrufen brauchen Plus „mail“.
 * Das Passwort wird nie ausgegeben (nur „passwort_gesetzt“); Antworten des Mailservers gehen nie roh an den Browser.
 *
 * @psalm-api
 */
class PostfachController extends Controller {
	use Antworten;

	public function __construct(
		IRequest $request,
		private AblageMapper $ablagen,
		private PostfachMapper $postfaecher,
		private Postfaecher $dienst,
		private Fabrik $fabrik,
		private Abruf $abruf,
		private MailMapper $mails,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/ablagen/{id}/postfaecher', requirements: ['id' => '\d+'])]
	public function liste(int $id): JSONResponse {
		if ($this->ablagen->finde($id) === null) {
			return self::nichtGefunden();
		}
		return new JSONResponse(['postfaecher' => array_map(fn (Postfach $pf): array => $pf->jsonSerialize() + [
			'abgebrochen' => count($this->mails->mitStatus($pf->getId(), Abruf::ABGEBROCHEN)),
			'nicht_verarbeitet' => count($this->mails->mitStatus($pf->getId(), Abruf::FEHLER)),
		], $this->postfaecher->fuerAblage($id))]);
	}

	#[Plus('mail')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/ablagen/{id}/postfaecher', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function anlegen(int $id): JSONResponse {
		if ($this->ablagen->finde($id) === null) {
			return self::nichtGefunden();
		}
		try {
			$pf = $this->dienst->anlegen($id, $this->request->getParams());
		} catch (EingabeFehler $e) {
			return self::eingabe($e->feld);
		}
		return new JSONResponse(['postfach' => $pf->jsonSerialize()], Http::STATUS_CREATED);
	}

	#[Plus('mail')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/admin/postfaecher/{id}', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function aendern(int $id): JSONResponse {
		$pf = $this->postfaecher->finde($id);
		if ($pf === null) {
			return self::nichtGefunden();
		}
		try {
			$pf = $this->dienst->aendern($pf, $this->request->getParams());
		} catch (EingabeFehler $e) {
			return self::eingabe($e->feld);
		}
		return new JSONResponse(['postfach' => $pf->jsonSerialize()]);
	}

	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/admin/postfaecher/{id}', requirements: ['id' => '\d+'])]
	#[PasswordConfirmationRequired]
	public function loeschen(int $id): JSONResponse {
		$pf = $this->postfaecher->finde($id);
		if ($pf === null) {
			return self::nichtGefunden();
		}
		$this->dienst->loeschen($pf);
		return new JSONResponse(['ok' => true]);
	}

	/** Verbindung testen: TLS, Anmeldung, Ordnerliste; prüft, ob Abruf- und Zielordner da sind. */
	#[Plus('mail')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/postfaecher/{id}/testen', requirements: ['id' => '\d+'])]
	#[UserRateLimit(limit: 20, period: 600)]
	public function testen(int $id): JSONResponse {
		$pf = $this->postfaecher->finde($id);
		if ($pf === null) {
			return self::nichtGefunden();
		}
		try {
			$z = $this->fabrik->oeffne($pf);
			try {
				$ordner = $z->ordnerListe();
			} finally {
				$z->abmelden();
			}
		} catch (MailFehler $e) {
			return self::mailFehler($e);
		}
		sort($ordner, SORT_NATURAL | SORT_FLAG_CASE);
		$ziel = $pf->getNachAbruf() === 'verschieben' ? (string)$pf->getZielOrdner() : null;
		if (!self::enthaelt($ordner, $pf->getOrdner()) || ($ziel !== null && !self::enthaelt($ordner, $ziel))) {
			return new JSONResponse(['fehler' => 'ordner_fehlt', 'ordner' => $ordner], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse(['ok' => true, 'ordner' => $ordner]);
	}

	#[Plus('mail')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/postfaecher/{id}/abrufen', requirements: ['id' => '\d+'])]
	#[UserRateLimit(limit: 20, period: 600)]
	public function abrufen(int $id): JSONResponse {
		$pf = $this->postfaecher->finde($id);
		if ($pf === null) {
			return self::nichtGefunden();
		}
		try {
			$neu = $this->abruf->lauf($pf);
		} catch (MailFehler $e) {
			return self::mailFehler($e);
		}
		return new JSONResponse(['ok' => true, 'neu' => $neu]);
	}

	/** Übersprungene (zweimal abgebrochen) und nicht verarbeitete Mails noch einmal versuchen (Sicherheit-4 Nr. 100b, Sicherheit-6 Nr. 133). */
	#[Plus('mail')]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/admin/postfaecher/{id}/erneut', requirements: ['id' => '\d+'])]
	#[UserRateLimit(limit: 20, period: 600)]
	public function erneut(int $id): JSONResponse {
		$pf = $this->postfaecher->finde($id);
		if ($pf === null) {
			return self::nichtGefunden();
		}
		try {
			return new JSONResponse(['ok' => true, 'erneut' => $this->abruf->erneutVersuchen($pf)]);
		} catch (MailFehler $e) {
			// Sicherheit-5 Nr. 114c: läuft gerade ein Abruf, 409 statt eines verlorenen Zurücksetzens
			return self::mailFehler($e);
		}
	}

	private static function eingabe(string $feld): JSONResponse {
		return new JSONResponse(['fehler' => 'eingabe', 'feld' => $feld], Http::STATUS_BAD_REQUEST);
	}

	private static function mailFehler(MailFehler $e): JSONResponse {
		return match ($e->fehler) {
			'ziel' => self::eingabe('host'),
			'laeuft', 'ablage_fehlt' => self::fehler($e->fehler, Http::STATUS_CONFLICT),
			default => self::fehler($e->fehler),
		};
	}

	/** @param list<string> $liste */
	private static function enthaelt(array $liste, string $ordner): bool {
		foreach ($liste as $o) {
			if ($o === $ordner || (strcasecmp($ordner, 'INBOX') === 0 && strcasecmp($o, 'INBOX') === 0)) {
				return true;
			}
		}
		return false;
	}
}
