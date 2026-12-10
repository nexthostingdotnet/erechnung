<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Controller;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Einheitliche Fehlerantworten: {"fehler": "<code>"}. Fehlende Plus-Funktion beantwortet die PlusMiddleware (403 plus_noetig).
 */
trait Antworten {
	/** @param Http::STATUS_* $status */
	protected static function fehler(string $code, int $status = Http::STATUS_BAD_REQUEST): JSONResponse {
		return new JSONResponse(['fehler' => $code], $status);
	}

	protected static function nichtGefunden(): JSONResponse {
		return new JSONResponse(['fehler' => 'nicht_gefunden'], Http::STATUS_NOT_FOUND);
	}

	protected static function verboten(string $code = 'verboten'): JSONResponse {
		return new JSONResponse(['fehler' => $code], Http::STATUS_FORBIDDEN);
	}

	/** Dateiname für Content-Disposition (nur sichere Zeichen). */
	protected static function dateiname(string $name, string $ersatz = 'datei'): string {
		$n = (string)preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name);
		$n = trim($n, '. ');
		return $n === '' ? $ersatz : mb_substr($n, 0, 150);
	}
}
