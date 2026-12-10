<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Leser;

use OCA\ERechnung\Modell\Betrag;
use OCA\ERechnung\Xml\XPfad;

/**
 * Gemeinsame Hilfen der Leser: Längen begrenzen, Beträge und Daten normalisieren, eingebettete Anhänge sicher dekodieren.
 */
abstract class LeserBasis {
	public const MAX_TEXT = 2000;
	public const MAX_ANHANG_BYTES = 20 * 1024 * 1024;

	protected XPfad $x;

	public function __construct(XPfad $x) {
		$this->x = $x;
	}

	/** Text mit Längengrenze (Steuerzeichen außer Zeilenumbruch/Tab entfernt). */
	protected function t(string $ausdruck, ?\DOMNode $ctx = null, int $max = self::MAX_TEXT): ?string {
		return self::kuerze($this->x->text($ausdruck, $ctx), $max);
	}

	public static function kuerze(?string $s, int $max = self::MAX_TEXT): ?string {
		if ($s === null) {
			return null;
		}
		// Steuerzeichen und Richtungs-Überschreibungen (könnten Namen oder IBAN optisch verfälschen) entfernen
		$s = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s);
		if (mb_strlen($s, 'UTF-8') > $max) {
			$s = mb_substr($s, 0, $max, 'UTF-8') . '…';
		}
		return $s === '' ? null : $s;
	}

	/** Betrag normalisieren; ungültige Werte bleiben als (gekürzter) Text sichtbar, damit der Schnellcheck sie meldet. */
	protected function b(string $ausdruck, ?\DOMNode $ctx = null): ?string {
		$roh = $this->x->text($ausdruck, $ctx);
		if ($roh === null) {
			return null;
		}
		$w = Betrag::lies($roh);
		return $w === null ? self::kuerze($roh, 40) : Betrag::text($w);
	}

	/** UBL-Datum (JJJJ-MM-TT) prüfen. */
	protected static function isoDatum(?string $s): ?string {
		if ($s === null) {
			return null;
		}
		$s = trim($s);
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return self::kuerze($s, 40);
	}

	/** CII-Datum (Format 102 = JJJJMMTT, 610 = JJJJMM, 616 = JJJJWW) nach ISO. */
	protected static function ciiDatum(?string $s, ?string $format): ?string {
		if ($s === null) {
			return null;
		}
		$s = trim($s);
		if (($format === null || $format === '102') && preg_match('/^(\d{4})(\d{2})(\d{2})$/D', $s, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		if ($format === '610' && preg_match('/^(\d{4})(\d{2})$/D', $s, $m) === 1) {
			return $m[1] . '-' . $m[2];
		}
		return self::kuerze($s, 40);
	}

	/** Geschätzte Größe eines Base64-Anhangs ohne Dekodieren. */
	protected static function base64Groesse(\DOMElement $e): int {
		$laenge = strlen((string)preg_replace('/\s+/', '', $e->textContent));
		return (int)floor($laenge * 3 / 4);
	}

	/**
	 * Dekodiert einen eingebetteten Anhang mit Größengrenze.
	 *
	 * @return array{dateiname: string, mime: string, bytes: string}|null
	 */
	protected static function dekodiere(\DOMElement $e, ?string $name): ?array {
		$roh = (string)preg_replace('/\s+/', '', $e->textContent);
		if ($roh === '' || strlen($roh) > (int)ceil(self::MAX_ANHANG_BYTES * 4 / 3) + 4) {
			return null;
		}
		$bytes = base64_decode($roh, true);
		if ($bytes === false) {
			return null;
		}
		$mime = $e->getAttribute('mimeCode');
		$datei = $e->getAttribute('filename');
		if ($datei === '') {
			$datei = $name ?? 'anhang';
		}
		return ['dateiname' => $datei, 'mime' => $mime === '' ? 'application/octet-stream' : $mime, 'bytes' => $bytes];
	}
}
