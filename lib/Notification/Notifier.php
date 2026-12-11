<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Notification;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Texte der App-Benachrichtigungen (die Lizenz-Benachrichtigungen kommen aus Lizenz\Notifier).
 *
 * @psalm-api
 */
class Notifier implements INotifier {
	private const BETREFFE = ['neue_belege', 'wartet_freigabe', 'abgelehnt', 'abruf_fehler', 'integritaet', 'sperre_aufgehoben', 'plaetze', 'export_fertig', 'verlauf_kette', 'mail_abgebrochen', 'verlauf_anker_fehler', 'integritaet_haengt', 'datei_abgebrochen', 'mail_fehler', 'mail_tagesgrenze'];

	public function __construct(
		private IFactory $l10n,
		private IURLGenerator $url,
		private BelegMapper $belege,
		private PostfachMapper $postfaecher,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID . '-eingang';
	}

	#[\Override]
	public function getName(): string {
		return $this->l10n->get(Application::APP_ID)->t('E-Invoice Inbox');
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID || !in_array($notification->getSubject(), self::BETREFFE, true)) {
			throw new UnknownNotificationException();
		}
		$l = $this->l10n->get(Application::APP_ID, $languageCode);
		$p = $notification->getSubjectParameters();
		$link = $this->url->linkToRouteAbsolute('erechnung.page.index');
		$beleg = null;
		if ($notification->getObjectType() === 'beleg') {
			$beleg = $this->belege->finde((int)$notification->getObjectId());
			if ($beleg === null) {
				throw new UnknownNotificationException('Beleg gelöscht');
			}
			$link .= '#/beleg/' . $beleg->getId();
		}
		$wer = $beleg === null ? '' : trim(($beleg->getLieferantName() ?? '') . ' ' . ($beleg->getRechnungsnr() ?? ''));
		$text = match ($notification->getSubject()) {
			'neue_belege' => $l->n('%n new invoice in the inbox', '%n new invoices in the inbox', (int)($p['anzahl'] ?? 1)),
			'wartet_freigabe' => $l->t('Invoice %s is waiting for approval', [$wer]),
			'abgelehnt' => $l->t('Invoice %s was rejected', [$wer]),
			'abruf_fehler' => $l->t('Mail import failed repeatedly for a mailbox'),
			'mail_abgebrochen' => $l->t('A mail was skipped because processing it stopped twice. You can try it again at the mailbox.'),
			'mail_fehler' => $l->t('A mail could not be processed, for example because the storage is full. It is still in the mailbox. You can try it again at the mailbox.'),
			'mail_tagesgrenze' => $l->t('The daily limit of a mailbox was reached (%1$s mails or %2$s MB). Further mails stay in the mailbox and are collected the next day.', [(string)(int)($p['anzahl'] ?? 0), (string)(int)($p['mb'] ?? 0)]),
			'datei_abgebrochen' => $l->t('A file in an inbox folder was moved to the folder "%s" because processing it stopped twice.', [Ordner::NICHT_ERKANNT]),
			'integritaet' => $l->t('Integrity check: a locked invoice file is missing or was changed'),
			'sperre_aufgehoben' => $l->t('A lock on an invoice file was lifted before the end of the retention period'),
			'plaetze' => $l->t('More users have a role in the E-Invoice Inbox than the licence allows'),
			'export_fertig' => $l->t('Your export is ready'),
			'verlauf_kette' => $l->t('Integrity check: the history of an invoice inbox was changed or shortened'),
			'verlauf_anker_fehler' => $l->t('Integrity check: the history of an invoice inbox could not be checked or saved outside the database. Please look at the Nextcloud log.'),
			'integritaet_haengt' => $l->t('Integrity check: the check of locked invoice files stopped several times at the same place. Please look at the Nextcloud log.'),
			default => throw new UnknownNotificationException(),
		};
		$notification->setParsedSubject($text);
		if ($notification->getObjectType() === 'postfach') {
			// Mail-Abruf: Name des Postfachs als Nachricht (kein Inhalt, keine Zugangsdaten)
			$pf = $this->postfaecher->finde((int)$notification->getObjectId());
			if ($pf === null) {
				throw new UnknownNotificationException('Postfach gelöscht');
			}
			$notification->setParsedMessage($pf->getName());
		}
		$notification->setLink($link)
			->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}
}
