<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

/**
 * Kopie des Vertrags zur Auftragsverarbeitung (AVV Prüfdienst): Vorlage vom Lizenzserver (Markdown mit Platzhaltern
 * {{name}}) + Werte des Abschlusses → druckbares HTML-Dokument. Gleiche Regeln wie lizenz-server AvvText (Mail-Anhang),
 * damit Kopie und Anhang übereinstimmen: #-Überschriften, Absätze (Zeilenumbruch bleibt), nummerierte und Strich-Listen,
 * ---, **fett**. Alles wird vorher HTML-maskiert, eingesetzte Werte ebenso.
 *
 * @psalm-api
 */
final class AvvKopie {
	public const PLATZHALTER = ['verantwortlicher_name', 'verantwortlicher_anschrift', 'verantwortlicher_land', 'verantwortlicher_email',
		'verantwortlicher_dsb', 'verantwortlicher_vertreter', 'nextcloud_adresse', 'kennung_kurz', 'rolle', 'auftraggeber_name',
		'nachweis_id', 'abschluss_zeit'];

	/**
	 * Werte der Platzhalter aus dem gespeicherten Nachweis (Rolle als Wort der Vertragssprache).
	 *
	 * @param array<string, mixed> $n avv_nachweis
	 * @return array<string, string>
	 */
	public static function werte(array $n, string $kennung): array {
		$rollen = [
			'de' => ['verantwortlicher' => 'Verantwortlicher', 'auftragsverarbeiter' => 'Auftragsverarbeiter für einen Auftraggeber'],
			'en' => ['verantwortlicher' => 'Controller', 'auftragsverarbeiter' => 'Processor on behalf of a client'],
		];
		$s = static fn (string $k): string => is_string($n[$k] ?? null) ? (string)$n[$k] : '';
		$oder = static fn (string $v): string => $v !== '' ? $v : '–';
		$sprache = $s('sprache') === 'en' ? 'en' : 'de';
		return [
			'verantwortlicher_name' => $s('name'),
			'verantwortlicher_anschrift' => $oder($s('anschrift')),
			'verantwortlicher_land' => $s('land'),
			'verantwortlicher_email' => $s('email'),
			'verantwortlicher_dsb' => $oder($s('dsb')),
			'verantwortlicher_vertreter' => $oder($s('vertreter')),
			'nextcloud_adresse' => $oder($s('adresse')),
			'kennung_kurz' => substr($kennung, 0, 12),
			'rolle' => $rollen[$sprache][$s('rolle')] ?? '–',
			'auftraggeber_name' => $oder($s('auftraggeber')),
			'nachweis_id' => $s('nachweis_id'),
			'abschluss_zeit' => $s('zeit'),
		];
	}

	/** @param array<string, string> $werte */
	public static function dokument(string $vorlage, array $werte, string $sprache, string $fussnote): string {
		$titel = $sprache === 'de' ? 'Vertrag zur Auftragsverarbeitung – Prüfdienst' : 'Data Processing Agreement – Validation Service';
		return '<!DOCTYPE html><html lang="' . ($sprache === 'de' ? 'de' : 'en') . '"><head><meta charset="utf-8"><title>' . self::e($titel . ' ' . ($werte['nachweis_id'] ?? ''))
			. '</title><style>body{font-family:sans-serif;max-width:46em;margin:2em auto;line-height:1.5;padding:0 1em}h1{font-size:1.5em}h2{font-size:1.2em;margin-top:1.6em}footer{margin-top:3em;font-size:.85em;color:#555}</style></head><body>'
			. self::html($vorlage, $werte) . '<footer>' . nl2br(self::e($fussnote), false) . '</footer></body></html>';
	}

	/** @param array<string, string> $werte */
	public static function html(string $md, array $werte): string {
		$md = (string)preg_replace('/<!--.*?-->/s', '', str_replace("\r\n", "\n", $md));
		$aus = '';
		foreach (preg_split('/\n\s*\n/', trim($md)) ?: [] as $block) {
			$zeilen = array_values(array_filter(array_map('rtrim', explode("\n", trim($block))), static fn (string $z): bool => $z !== ''));
			if ($zeilen === []) {
				continue;
			}
			if (count($zeilen) === 1 && preg_match('/^(#{1,4})\s+(.*)$/D', $zeilen[0], $m) === 1) {
				$n = strlen($m[1]);
				$aus .= "<h$n>" . self::inline($m[2], $werte) . "</h$n>\n";
			} elseif (count($zeilen) === 1 && preg_match('/^-{3,}$/D', $zeilen[0]) === 1) {
				$aus .= "<hr>\n";
			} elseif (self::alle($zeilen, '/^\d+\.\s+/')) {
				$aus .= '<ol>' . implode('', array_map(static fn (string $z): string => '<li>' . self::inline((string)preg_replace('/^\d+\.\s+/', '', $z), $werte) . '</li>', $zeilen)) . "</ol>\n";
			} elseif (self::alle($zeilen, '/^[-*]\s+/')) {
				$aus .= '<ul>' . implode('', array_map(static fn (string $z): string => '<li>' . self::inline((string)preg_replace('/^[-*]\s+/', '', $z), $werte) . '</li>', $zeilen)) . "</ul>\n";
			} else {
				$aus .= '<p>' . implode('<br>', array_map(static fn (string $z): string => self::inline($z, $werte), $zeilen)) . "</p>\n";
			}
		}
		return $aus;
	}

	/**
	 * @param list<string> $zeilen
	 * @param non-empty-string $re
	 */
	private static function alle(array $zeilen, string $re): bool {
		foreach ($zeilen as $z) {
			if (preg_match($re, $z) !== 1) {
				return false;
			}
		}
		return true;
	}

	/** @param array<string, string> $werte */
	private static function inline(string $text, array $werte): string {
		$h = (string)preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', self::e($text));
		return (string)preg_replace_callback('/\{\{([a-z_]{1,40})\}\}/', static fn (array $m): string => array_key_exists($m[1], $werte) ? self::e($werte[$m[1]]) : $m[0], $h);
	}

	public static function e(string $s): string {
		return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
	}
}
