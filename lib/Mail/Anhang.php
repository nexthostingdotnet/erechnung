<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/** Passender Anhang einer Mail (.xml oder .pdf), Name schon bereinigt, Inhalt dekodiert. */
final class Anhang {
	public function __construct(
		public readonly string $name,
		public readonly string $bytes,
	) {
	}
}
