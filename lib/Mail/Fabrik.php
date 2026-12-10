<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

use OCA\ERechnung\Db\Postfach;
use OCP\ICertificateManager;
use OCP\Security\ICrypto;

/**
 * Baut den angemeldeten Zugriff auf ein Postfach: Ziel prüfen (ZielPruefung), TLS-Verbindung mit dem
 * Zertifikatsbündel der Nextcloud (inklusive der mit „occ security:certificates:import“ ergänzten Stellen),
 * Passwort aus ICrypto entschlüsseln, anmelden.
 */
class Fabrik {
	public function __construct(
		private ICrypto $crypto,
		private ZielPruefung $ziel,
		private ICertificateManager $zertifikate,
	) {
	}

	/** @throws MailFehler */
	public function oeffne(Postfach $pf): PostfachZugriff {
		$enc = $pf->getPasswortEnc();
		if ($enc === null || $enc === '') {
			throw new MailFehler('anmeldung');
		}
		try {
			$passwort = $this->crypto->decrypt($enc);
		} catch (\Throwable) {
			throw new MailFehler('anmeldung');
		}
		return $this->verbinde($pf->getHost(), $pf->getPort(), $pf->getTls(), $pf->getBenutzer(), $passwort);
	}

	/** @throws MailFehler */
	private function verbinde(string $host, int $port, string $tls, string $benutzer, #[\SensitiveParameter] string $passwort): PostfachZugriff {
		$adresse = $this->ziel->adresse($host);
		$leitung = TlsLeitung::oeffne($adresse, $port, $host, $tls !== 'starttls', $this->bundle());
		$z = new ImapZugriff($leitung);
		try {
			$z->anmelden($tls === 'starttls', $benutzer, $passwort);
		} catch (\Throwable $e) {
			$leitung->schliessen();
			throw $e instanceof MailFehler ? $e : new MailFehler('verbindung');
		}
		return $z;
	}

	private function bundle(): ?string {
		try {
			$pfad = $this->zertifikate->getAbsoluteBundlePath();
			return is_file($pfad) ? $pfad : null;
		} catch (\Throwable) {
			return null;
		}
	}
}
