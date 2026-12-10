<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pdf;

/**
 * PDF ließ sich nicht sicher lesen. Nachricht = fester Code (zu_gross, keine_pdf, verschluesselt, keine_objekte,
 * zu_viele_objekte, zu_gross_entpackt, zu_aufwendig), nie Inhalt der Datei.
 */
final class PdfFehler extends \RuntimeException {
	public function __construct(
		public readonly string $grund,
	) {
		parent::__construct($grund);
	}
}
