<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Format;

/**
 * Bestimmt das Profil aus der Spezifikationskennung BT-24 (CustomizationID / GuidelineSpecifiedDocumentContextParameter).
 * Unbekannte Kennungen auf UBL/CII-Grundlage werden als „EN 16931“ angezeigt.
 */
final class Profil {
	public static function bestimme(string $syntax, bool $gutschrift, ?string $kennung): Erkennung {
		if ($syntax === Erkennung::ZUGFERD1) {
			return new Erkennung($syntax, 'zugferd1', '1.0', $gutschrift, $kennung);
		}
		$k = strtolower(trim((string)$kennung));
		[$profil, $version] = match (true) {
			str_contains($k, 'kosit:xrechnung') && str_contains($k, 'cvd') => ['xrechnung-cvd', self::xrVersion($k)],
			str_contains($k, 'kosit:extension:xrechnung') => ['xrechnung-extension', self::xrVersion($k)],
			str_contains($k, 'kosit:xrechnung'), str_contains($k, 'xoev-de:kosit:standard:xrechnung') => [str_contains($k, 'factur-x') || str_contains($k, 'zugferd') ? 'facturx-xrechnung' : 'xrechnung', self::xrVersion($k)],
			str_contains($k, 'peppol.eu:2017:poacc:billing:3.0') => ['peppol', '3.0'],
			str_contains($k, 'nen.nl:nlcius') => ['nlcius', '1.0'],
			str_contains($k, ':minimum') => ['facturx-minimum', self::fxVersion($k)],
			str_contains($k, ':basicwl') => ['facturx-basicwl', self::fxVersion($k)],
			str_contains($k, ':basic') => ['facturx-basic', self::fxVersion($k)],
			str_contains($k, ':extended') => ['facturx-extended', self::fxVersion($k)],
			$k === 'urn:cen.eu:en16931:2017' && $syntax === Erkennung::CII => ['facturx-en16931', ''],
			default => ['en16931', ''],
		};
		return new Erkennung($syntax, $profil, $version, $gutschrift, $kennung);
	}

	private static function xrVersion(string $k): string {
		if (preg_match('/xrechnung_(\d+)(?:\.(\d+))?/', $k, $m) === 1) {
			return $m[1] . '.' . ($m[2] ?? 'x');
		}
		return '';
	}

	private static function fxVersion(string $k): string {
		if (str_contains($k, 'zugferd.de:2p0')) {
			return 'ZUGFeRD 2';
		}
		if (str_contains($k, 'factur-x.eu:1p0')) {
			return 'Factur-X 1';
		}
		return '';
	}
}
