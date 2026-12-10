<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/** Ergebnis von Mime::zerlege: Kopfdaten und passende Anhänge einer Mail. */
final class Nachricht {
	/**
	 * @param list<Anhang> $anhaenge höchstens Mime::MAX_ANHAENGE
	 * @param int $zip Anzahl ZIP-Anhänge (werden nicht entpackt)
	 * @param int $zuViele passende Anhänge über der Grenze (nicht übernommen)
	 * @param int $nichtGelesen Teile, die wegen Größenbudget, Tiefe, Teilezahl oder Zeitgrenze nicht gelesen wurden
	 */
	public function __construct(
		public readonly ?string $messageId,
		public readonly ?string $absender,
		public readonly ?string $betreff,
		public readonly ?int $datum,
		public readonly array $anhaenge,
		public readonly int $zip,
		public readonly int $zuViele,
		public readonly int $nichtGelesen = 0,
	) {
	}
}
