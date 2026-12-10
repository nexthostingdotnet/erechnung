<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Xml;

/**
 * Datei ist kein lesbares, sicheres XML. Die Nachricht ist ein fester Code (leer, zu_gross, doctype, kodierung,
 * ungueltig, zu_viele_elemente) – nie Inhalt der Datei.
 */
final class XmlFehler extends \RuntimeException {
	public function __construct(
		public readonly string $grund,
	) {
		parent::__construct($grund);
	}
}
