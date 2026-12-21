<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\Format\Erkennung;
use OCA\ERechnung\Lizenz\Inhalte;
use OCA\ERechnung\Modell\Rechnung;

/**
 * Regelstand der lokalen Prüfung (Inhaltspaket „regelstand“, Plus „pruefdienst“, SCHNITTSTELLE 3.15):
 * gültige Format-Versionen mit Stichtagen, Neuerungen, Fristen der E-Rechnungspflicht und deklarative Regeln über die
 * Felder, die die App liest. Ein gültiges Paket hat Vorrang; sonst gilt der eingebaute Stand (RegelstandEingebaut).
 * Alles läuft in dieser Nextcloud, die Rechnung geht dafür nirgendwohin.
 *
 * Regeln, deren Art, Format, Feld oder Schlüssel diese App-Version nicht kennt, werden übersprungen (und gezählt),
 * statt das ganze Paket zu verwerfen. So kann ein neueres Paket Regeln mitbringen, die erst eine neuere App ausführt.
 *
 * @psalm-import-type Auffaelligkeit from Schnellcheck
 * @psalm-type Text = array<string, string>
 * @psalm-type Regel = array{id: string, art: string, felder: list<string>, stufe: 'warnung'|'hinweis', werte?: list<string>, format?: string, wenn?: array{feld: string, werte?: list<string>}, profile?: list<string>, ausser_profile?: list<string>, ab_version?: string, code?: string}
 * @psalm-type Format = array{familie: string, version: string, name: string, gilt_ab: ?string, gilt_bis: ?string, angekuendigt: bool, hinweis: ?Text}
 * @psalm-api
 */
class Regelstand {
	public const PAKET = 'regelstand';
	/** Sprachen der Texte im Paket; en und de sind Pflicht */
	public const SPRACHEN = ['en', 'de', 'da', 'es', 'fr', 'it', 'nl', 'pl'];
	private const FELDER = ['quelle', 'regelwerk', 'formate', 'neuerungen', 'fristen', 'regeln'];
	private const NEUERUNG_ARTEN = ['neu', 'geaendert', 'entfallen', 'angekuendigt', 'stand'];
	private const FRIST_ARTEN = ['empfang', 'ausstellen', 'uebergang', 'b2g', 'info'];
	/** Regelarten und Formatprüfungen, die diese App-Version ausführen kann */
	private const ARTEN = ['pflicht', 'werte', 'verboten', 'format'];
	private const FORMATPRUEFUNGEN = ['telefon', 'email', 'iban'];
	private const REGEL_SCHLUESSEL = ['id', 'art', 'felder', 'stufe', 'werte', 'format', 'wenn', 'profile', 'ausser_profile', 'ab_version', 'code'];
	/** Feste Meldungen der bisherigen Pflichtangaben (eigene Texte in der Oberfläche, auch in gespeicherten Ergebnissen) */
	public const ALTE_CODES = ['fehlt_nummer', 'fehlt_datum', 'fehlt_belegtyp', 'fehlt_waehrung', 'fehlt_verkaeufer', 'fehlt_kaeufer', 'fehlt_steuerkennung', 'fehlt_position'];

	/** @var array{inhalt: array<string, mixed>, quelle: 'paket'|'eingebaut'}|null */
	private ?array $geladen = null;

	public function __construct(
		private ?Inhalte $inhalte = null,
	) {
	}

	// ---------------------------------------------------------------- Schema

	/**
	 * Strenge Form des Pakets. Regeln werden nur auf ihre Grundform geprüft (id, art, felder, stufe); was diese
	 * App-Version darin nicht kennt, überspringt sie beim Ausführen.
	 *
	 * @param array<array-key, mixed> $inhalt
	 */
	public static function inhaltGueltig(array $inhalt): bool {
		if (array_keys($inhalt) !== self::FELDER) {
			return false;
		}
		if (!self::text1($inhalt['quelle'], 200) || !is_array($inhalt['regelwerk']) || count($inhalt['regelwerk']) > 10
			|| !is_array($inhalt['formate']) || !array_is_list($inhalt['formate']) || count($inhalt['formate']) > 100
			|| !is_array($inhalt['neuerungen']) || !array_is_list($inhalt['neuerungen']) || count($inhalt['neuerungen']) > 200
			|| !is_array($inhalt['fristen']) || !array_is_list($inhalt['fristen']) || count($inhalt['fristen']) > 100
			|| !is_array($inhalt['regeln']) || !array_is_list($inhalt['regeln']) || count($inhalt['regeln']) > 500) {
			return false;
		}
		if ($inhalt['regelwerk'] !== [] && array_is_list($inhalt['regelwerk'])) {
			return false;
		}
		/** @var mixed $wert */
		foreach ($inhalt['regelwerk'] as $name => $wert) {
			if (!is_string($name) || preg_match('/^[a-z_]{1,20}$/D', $name) !== 1 || !self::text1($wert, 40)) {
				return false;
			}
		}
		/** @var mixed $f */
		foreach ($inhalt['formate'] as $f) {
			if (!is_array($f) || array_keys($f) !== ['familie', 'version', 'name', 'gilt_ab', 'gilt_bis', 'angekuendigt', 'hinweis']
				|| !is_string($f['familie']) || preg_match('/^[a-z0-9-]{1,20}$/D', $f['familie']) !== 1
				|| !is_string($f['version']) || preg_match('/^[0-9A-Za-z.]{1,10}$/D', $f['version']) !== 1
				|| !self::text1($f['name'], 60)
				|| !self::datumOderNull($f['gilt_ab']) || !self::datumOderNull($f['gilt_bis'])
				|| (is_string($f['gilt_ab']) && is_string($f['gilt_bis']) && $f['gilt_bis'] < $f['gilt_ab'])
				|| !is_bool($f['angekuendigt']) || ($f['hinweis'] !== null && !self::textGueltig($f['hinweis']))) {
				return false;
			}
		}
		/** @var mixed $n */
		foreach ($inhalt['neuerungen'] as $n) {
			if (!is_array($n) || array_keys($n) !== ['datum', 'art', 'betrifft', 'regeln', 'text']
				|| !self::datumOderNull($n['datum']) || $n['datum'] === null
				|| !in_array($n['art'], self::NEUERUNG_ARTEN, true) || !self::text1($n['betrifft'], 80)
				|| !is_array($n['regeln']) || !array_is_list($n['regeln']) || count($n['regeln']) > 50
				|| !self::textGueltig($n['text'])) {
				return false;
			}
			/** @var mixed $id */
			foreach ($n['regeln'] as $id) {
				if (!self::regelId($id)) {
					return false;
				}
			}
		}
		/** @var mixed $f */
		foreach ($inhalt['fristen'] as $f) {
			if (!is_array($f) || array_keys($f) !== ['land', 'ab', 'bis', 'art', 'text']
				|| !is_string($f['land']) || preg_match('/^(?:[A-Z]{2}|EU)$/D', $f['land']) !== 1
				|| !self::datumOderNull($f['ab']) || $f['ab'] === null || !self::datumOderNull($f['bis'])
				|| (is_string($f['bis']) && $f['bis'] < $f['ab'])
				|| !in_array($f['art'], self::FRIST_ARTEN, true) || !self::textGueltig($f['text'])) {
				return false;
			}
		}
		$ids = [];
		/** @var mixed $r */
		foreach ($inhalt['regeln'] as $r) {
			if (!is_array($r) || !isset($r['id'], $r['art'], $r['felder'], $r['stufe']) || !self::regelId($r['id'])
				|| !is_string($r['art']) || preg_match('/^[a-z_]{1,20}$/D', $r['art']) !== 1
				|| !in_array($r['stufe'], ['warnung', 'hinweis'], true)
				|| !is_array($r['felder']) || !array_is_list($r['felder']) || $r['felder'] === [] || count($r['felder']) > 10
				|| count($r) > 20) {
				return false;
			}
			/** @var string $id geprüft in regelId */
			$id = $r['id'];
			if (isset($ids[$id])) {
				return false;
			}
			$ids[$id] = true;
			/** @var mixed $feld */
			foreach ($r['felder'] as $feld) {
				if (!self::feldId($feld)) {
					return false;
				}
			}
			foreach (array_keys($r) as $schluessel) {
				if (!is_string($schluessel) || preg_match('/^[a-z_]{1,20}$/D', $schluessel) !== 1) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Kann diese App-Version die Regel ausführen? (Schema schon geprüft.)
	 *
	 * @param array<array-key, mixed> $r
	 * @psalm-assert-if-true Regel $r
	 */
	public static function ausfuehrbar(array $r): bool {
		if (array_diff(array_keys($r), self::REGEL_SCHLUESSEL) !== [] || !in_array($r['art'] ?? null, self::ARTEN, true)) {
			return false;
		}
		/** @var list<string> $felder */
		$felder = $r['felder'];
		foreach ($felder as $f) {
			if (!self::feldBekannt($f)) {
				return false;
			}
		}
		if ($r['art'] !== 'pflicht' && $r['art'] !== 'verboten' && count($felder) !== 1) {
			return false;
		}
		if ($r['art'] === 'werte' && !self::codeListe($r['werte'] ?? null)) {
			return false;
		}
		if ($r['art'] !== 'werte' && array_key_exists('werte', $r)) {
			return false;
		}
		if (($r['art'] === 'format') !== (isset($r['format']) && in_array($r['format'], self::FORMATPRUEFUNGEN, true))) {
			return false;
		}
		if (array_key_exists('wenn', $r)) {
			$w = $r['wenn'];
			if (!is_array($w) || !isset($w['feld']) || !is_string($w['feld']) || !self::feldId($w['feld']) || !self::feldBekannt($w['feld'])
				|| array_diff(array_keys($w), ['feld', 'werte']) !== [] || (array_key_exists('werte', $w) && !self::codeListe($w['werte']))) {
				return false;
			}
		}
		foreach (['profile', 'ausser_profile'] as $k) {
			if (array_key_exists($k, $r)) {
				$p = $r[$k];
				if (!is_array($p) || !array_is_list($p) || count($p) > 20) {
					return false;
				}
				/** @var mixed $x */
				foreach ($p as $x) {
					if (!is_string($x) || preg_match('/^[a-z0-9-]{1,30}$/D', $x) !== 1) {
						return false;
					}
				}
			}
		}
		if (array_key_exists('ab_version', $r) && (!is_string($r['ab_version']) || preg_match('/^\d{1,2}\.\d{1,2}$/D', $r['ab_version']) !== 1)) {
			return false;
		}
		if (array_key_exists('code', $r) && !in_array($r['code'], self::ALTE_CODES, true)) {
			return false;
		}
		return true;
	}

	// ---------------------------------------------------------------- Stand

	/** @return 'paket'|'eingebaut' */
	public function quelle(): string {
		return $this->laden()['quelle'];
	}

	/**
	 * Kurzinfo für Prüfansicht und Einstellungen: Herkunft, Datum, Paketzustand.
	 *
	 * @return array{quelle: 'paket'|'eingebaut', stand: string, version: ?int, zustand: string, regeln: int, uebersprungen: int}
	 */
	public function info(): array {
		$l = $this->laden();
		try {
			$paket = $this->inhalte?->stand(self::PAKET);
		} catch (\Throwable) {
			$paket = null;
		}
		$alle = $this->rohRegeln();
		$lokal = count(array_filter($alle, static fn (array $r): bool => self::ausfuehrbar($r)));
		$istPaket = $l['quelle'] === 'paket' && $paket !== null && $paket['stand'] !== null;
		return [
			'quelle' => $istPaket ? 'paket' : 'eingebaut',
			'stand' => $istPaket ? $paket['stand'] : RegelstandEingebaut::STAND,
			'version' => $istPaket ? $paket['version'] : null,
			'zustand' => $paket['zustand'] ?? 'keins',
			'regeln' => $lokal,
			'uebersprungen' => count($alle) - $lokal,
		];
	}

	/**
	 * Alles für den Abschnitt „Regelstand“ in den Einstellungen; Status der Formate zum heutigen Tag.
	 *
	 * @return array<string, mixed>
	 */
	public function uebersicht(?string $heute = null): array {
		$i = $this->laden()['inhalt'];
		$heute ??= gmdate('Y-m-d');
		/** @var list<Format> $formate */
		$formate = $i['formate'];
		$f = [];
		foreach ($formate as $e) {
			$f[] = $e + ['status' => self::status($e, $heute)];
		}
		/** @var list<array{datum: string, art: string, betrifft: string, regeln: list<string>, text: Text}> $neu */
		$neu = $i['neuerungen'];
		usort($neu, static fn (array $a, array $b): int => strcmp((string)$b['datum'], (string)$a['datum']));
		/** @var list<array{land: string, ab: string, bis: ?string, art: string, text: Text}> $fristen */
		$fristen = $i['fristen'];
		usort($fristen, static fn (array $a, array $b): int => strcmp((string)$a['ab'], (string)$b['ab']));
		return $this->info() + [
			'herkunft' => $i['quelle'],
			'regelwerk' => $i['regelwerk'],
			'formate' => $f,
			'neuerungen' => $neu,
			'fristen' => $fristen,
		];
	}

	// ---------------------------------------------------------------- Prüfen

	/**
	 * Hinweis, wenn die Rechnung eine Version nutzt, die am Rechnungsdatum (ohne lesbares Datum: heute) nicht mehr
	 * oder noch nicht galt. Eine Rechnung von 2022 in XRechnung 2.2 ist kein Fehler.
	 *
	 * @return Auffaelligkeit|null
	 */
	public function versionHinweis(Erkennung $e, ?string $rechnungsdatum, ?string $heute = null): ?array {
		[$familie, $version] = self::familie($e);
		if ($familie === null || $version === null) {
			return null;
		}
		$tag = $rechnungsdatum !== null && self::datum($rechnungsdatum) ? $rechnungsdatum : ($heute ?? gmdate('Y-m-d'));
		/** @var list<Format> $formate */
		$formate = $this->laden()['inhalt']['formate'];
		$eintrag = self::eintrag($formate, $familie, $version);
		if ($eintrag === null) {
			return null;
		}
		$s = self::status($eintrag, $tag);
		if ($s === 'veraltet') {
			$aktuell = self::aktuell($formate, $familie, $tag);
			$a = ['code' => 'version_veraltet', 'stufe' => 'warnung', 'feld' => 'BT-24', 'soll' => $aktuell['name'] ?? null, 'ist' => $eintrag['name'], 'datum' => $eintrag['gilt_bis']];
			return $a;
		}
		if ($s === 'angekuendigt' || $s === 'kuenftig') {
			return ['code' => 'version_neu', 'stufe' => 'hinweis', 'feld' => 'BT-24', 'soll' => null, 'ist' => $eintrag['name'], 'datum' => $eintrag['gilt_ab']];
		}
		return null;
	}

	/**
	 * Deklarative Regeln auf die Rechnung anwenden (in der Reihenfolge des Pakets).
	 *
	 * @return list<Auffaelligkeit>
	 */
	public function pruefe(Rechnung $r, Erkennung $e): array {
		$aus = [];
		foreach ($this->rohRegeln() as $regel) {
			if (!self::ausfuehrbar($regel) || !self::giltFuer($regel, $e)) {
				continue;
			}
			if (isset($regel['wenn'])) {
				$w = self::werte($r, $regel['wenn']['feld']);
				if ($w === null) {
					continue;
				}
				$vorhanden = array_values(array_filter($w[1], static fn (?string $x): bool => $x !== null));
				$trifft = isset($regel['wenn']['werte'])
					? array_intersect($vorhanden, $regel['wenn']['werte']) !== []
					: $vorhanden !== [];
				if (!$trifft) {
					continue;
				}
			}
			foreach (self::anwenden($regel, $r) as $a) {
				$aus[] = $a;
			}
		}
		return $aus;
	}

	/**
	 * @param Regel $regel
	 * @return list<Auffaelligkeit>
	 */
	private static function anwenden(array $regel, Rechnung $r): array {
		$felder = $regel['felder'];
		$stufe = $regel['stufe'];
		$id = $regel['id'];
		$aus = [];
		switch ($regel['art']) {
			case 'pflicht':
				foreach ($felder as $f) {
					$w = self::werte($r, $f);
					if ($w !== null && self::erfuellt($w[0], $w[1])) {
						return [];
					}
				}
				return [isset($regel['code'])
					? ['code' => $regel['code'], 'stufe' => $stufe, 'feld' => $felder[0]]
					: ['code' => 'regel_fehlt', 'stufe' => $stufe, 'feld' => $felder[0], 'regel' => $id] + (count($felder) > 1 ? ['felder' => $felder] : [])];
			case 'verboten':
				foreach ($felder as $f) {
					$w = self::werte($r, $f);
					if ($w !== null && array_filter($w[1], static fn (?string $x): bool => $x !== null) !== []) {
						$aus[] = ['code' => 'regel_verboten', 'stufe' => $stufe, 'feld' => $f, 'regel' => $id];
					}
				}
				return $aus;
			case 'werte':
			case 'format':
				$w = self::werte($r, $felder[0]);
				$gemeldet = [];
				foreach ($w[1] ?? [] as $x) {
					if ($x === null || isset($gemeldet[$x])) {
						continue;
					}
					$ok = $regel['art'] === 'werte'
						? in_array($x, $regel['werte'] ?? [], true)
						: self::formatOk($regel['format'] ?? '', $x);
					if (!$ok) {
						$gemeldet[$x] = true;
						$aus[] = ['code' => $regel['art'] === 'werte' ? 'regel_wert' : 'regel_format', 'stufe' => $stufe, 'feld' => $felder[0], 'regel' => $id, 'ist' => mb_substr($x, 0, 60)];
					}
				}
				return $aus;
		}
		return [];
	}

	/** @param Regel $regel */
	private static function giltFuer(array $regel, Erkennung $e): bool {
		if (isset($regel['profile']) && $regel['profile'] !== [] && !in_array($e->profil, $regel['profile'], true)) {
			return false;
		}
		if (isset($regel['ausser_profile']) && in_array($e->profil, $regel['ausser_profile'], true)) {
			return false;
		}
		if (isset($regel['ab_version']) && preg_match('/^(\d+)\.(\d+|x)$/D', $e->version, $m) === 1) {
			[$aj, $am] = array_map('intval', explode('.', $regel['ab_version']));
			$j = (int)$m[1];
			$n = $m[2] === 'x' ? 0 : (int)$m[2];
			if ($j < $aj || ($j === $aj && $n < $am)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param 'einzeln'|'eines'|'je' $modus
	 * @param list<?string> $werte
	 */
	private static function erfuellt(string $modus, array $werte): bool {
		return match ($modus) {
			'einzeln', 'eines' => array_filter($werte, static fn (?string $x): bool => $x !== null) !== [],
			'je' => !in_array(null, $werte, true),
		};
	}

	private static function formatOk(string $format, string $x): bool {
		return match ($format) {
			// BR-DE-27: mindestens drei Ziffern
			'telefon' => preg_match_all('/\d/', $x) >= 3,
			// BR-DE-28: genau ein @, auf beiden Seiten mindestens zwei Zeichen, kein Leerzeichen oder Punkt am @, kein Punkt am Anfang/Ende
			'email' => preg_match('/^[^@\s.][^@\s]*[^@\s.]@[^@\s.][^@\s]*[^@\s.]$/uD', $x) === 1,
			'iban' => Iban::siehtAusWieIban($x) && Iban::gueltig($x),
			default => true,
		};
	}

	// ---------------------------------------------------------------- Felder

	/** Felder, die diese App-Version liest (BT-/BG-Nummern der EN 16931). */
	public const FELDKATALOG = ['BT-1', 'BT-2', 'BT-3', 'BT-5', 'BT-9', 'BT-10', 'BT-11', 'BT-12', 'BT-13', 'BT-14', 'BT-23', 'BT-24', 'BT-25',
		'BT-27', 'BT-29', 'BT-31', 'BT-32', 'BT-34', 'BT-35', 'BT-37', 'BT-38', 'BT-40', 'BG-6', 'BT-41', 'BT-42', 'BT-43',
		'BT-44', 'BT-46', 'BT-48', 'BT-49', 'BT-50', 'BT-52', 'BT-53', 'BT-55', 'BT-63', 'BT-72', 'BG-14', 'BG-15', 'BT-77', 'BT-78',
		'BT-80', 'BG-16', 'BT-81', 'BT-83', 'BG-17', 'BT-84', 'BG-18', 'BT-87', 'BG-19', 'BT-89', 'BT-90', 'BT-91', 'BG-23',
		'BT-118', 'BT-119', 'BG-25', 'BG-26', 'BT-130', 'BT-151'];

	private static function feldBekannt(string $f): bool {
		return in_array($f, self::FELDKATALOG, true);
	}

	/**
	 * Werte eines Feldes: Modus (einzeln, eines = mindestens eine Wiederholung, je = jede Wiederholung) und Werte
	 * (null = fehlt). Leere Texte zählen als fehlend.
	 *
	 * @return array{0: 'einzeln'|'eines'|'je', 1: list<?string>}|null
	 */
	private static function werte(Rechnung $r, string $feld): ?array {
		$v = $r->verkaeufer;
		$k = $r->kaeufer;
		$z = $r->zahlung;
		$einzeln = static fn (?string ...$x): array => ['einzeln', [self::erster(...$x)]];
		$je = static fn (array $liste): array => ['je', array_values(array_map(static fn (?string $x): ?string => self::leer($x), $liste))];
		$eines = static fn (array $liste): array => ['eines', array_values(array_map(static fn (?string $x): ?string => self::leer($x), $liste))];
		return match ($feld) {
			'BT-1' => $einzeln($r->nummer),
			'BT-2' => $einzeln($r->datum),
			'BT-3' => $einzeln($r->belegtyp),
			'BT-5' => $einzeln($r->waehrung),
			'BT-9' => $einzeln($r->faellig),
			'BT-10' => $einzeln($r->kaeuferReferenz),
			'BT-11' => $einzeln($r->projekt),
			'BT-12' => $einzeln($r->vertragsnr),
			'BT-13' => $einzeln($r->bestellnr),
			'BT-14' => $einzeln($r->auftragsnr),
			'BT-23' => $einzeln($r->prozess),
			'BT-24' => $einzeln($r->kennung),
			'BT-25' => $einzeln($r->vorherigeRechnung),
			'BT-27' => $einzeln($v['name']),
			'BT-29' => $einzeln($v['kennung']),
			'BT-31' => $einzeln($v['ust_id']),
			'BT-32' => $einzeln($v['steuernr']),
			'BT-34' => $einzeln($v['e_adresse']),
			'BT-35' => $einzeln($v['anschrift']['strasse']),
			'BT-37' => $einzeln($v['anschrift']['ort']),
			'BT-38' => $einzeln($v['anschrift']['plz']),
			'BT-40' => $einzeln($v['anschrift']['land']),
			'BG-6' => $einzeln($v['kontakt']['name'], $v['kontakt']['telefon'], $v['kontakt']['email']),
			'BT-41' => $einzeln($v['kontakt']['name']),
			'BT-42' => $einzeln($v['kontakt']['telefon']),
			'BT-43' => $einzeln($v['kontakt']['email']),
			'BT-44' => $einzeln($k['name']),
			'BT-46' => $einzeln($k['kennung']),
			'BT-48' => $einzeln($k['ust_id']),
			'BT-49' => $einzeln($k['e_adresse']),
			'BT-50' => $einzeln($k['anschrift']['strasse']),
			'BT-52' => $einzeln($k['anschrift']['ort']),
			'BT-53' => $einzeln($k['anschrift']['plz']),
			'BT-55' => $einzeln($k['anschrift']['land']),
			'BT-63' => $einzeln($r->steuervertreter['ust_id'] ?? null),
			'BT-72' => $einzeln($r->leistungsdatum),
			'BG-14' => $einzeln($r->zeitraumVon, $r->zeitraumBis),
			'BG-15' => $einzeln(...array_values($r->lieferung['anschrift'])),
			'BT-77' => $einzeln($r->lieferung['anschrift']['ort']),
			'BT-78' => $einzeln($r->lieferung['anschrift']['plz']),
			'BT-80' => $einzeln($r->lieferung['anschrift']['land']),
			'BG-16' => $einzeln($z['art_code'], $z['konten'] !== [] ? 'x' : null, $z['karte'], $z['mandat']),
			'BT-81' => $einzeln($z['art_code']),
			'BT-83' => $einzeln($z['verwendungszweck']),
			'BG-17' => $einzeln($z['konten'] !== [] ? 'x' : null),
			'BT-84' => $eines(array_map(static fn (array $kt): ?string => $kt['iban'], $z['konten'])),
			'BG-18', 'BT-87' => $einzeln($z['karte']),
			// BT-90 (Gläubiger-ID) zählt nicht als Lastschrift: UBL trägt sie auch bei Überweisungen am Verkäufer
			'BG-19' => $einzeln($z['mandat'], $z['belastetes_konto']),
			'BT-89' => $einzeln($z['mandat']),
			'BT-90' => $einzeln($z['glaeubiger_id']),
			'BT-91' => $einzeln($z['belastetes_konto']),
			'BG-23' => $einzeln($r->steuern !== [] ? 'x' : null),
			'BT-118' => $je(array_map(static fn (array $s): ?string => $s['kategorie'], $r->steuern)),
			'BT-119' => $je(array_map(static fn (array $s): ?string => $s['satz'], $r->steuern)),
			'BG-25' => $einzeln($r->positionen !== [] ? 'x' : null),
			'BG-26' => $je(array_map(static fn (array $p): ?string => self::erster($p['von'], $p['bis']), $r->positionen)),
			'BT-130' => $je(array_map(static fn (array $p): ?string => $p['einheit'], $r->positionen)),
			'BT-151' => $je(array_map(static fn (array $p): ?string => $p['steuerkategorie'], $r->positionen)),
			default => null,
		};
	}

	private static function leer(?string $x): ?string {
		return $x === null || trim($x) === '' ? null : $x;
	}

	private static function erster(?string ...$x): ?string {
		foreach ($x as $w) {
			if (self::leer($w) !== null) {
				return $w;
			}
		}
		return null;
	}

	// ---------------------------------------------------------------- Formate

	/**
	 * Familie und Version für die Versionstabelle.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	public static function familie(Erkennung $e): array {
		if (str_starts_with($e->profil, 'xrechnung') || $e->profil === 'facturx-xrechnung') {
			return ['xrechnung', $e->version !== '' ? $e->version : null];
		}
		if ($e->profil === 'peppol') {
			return ['peppol', $e->version !== '' ? $e->version : null];
		}
		if (str_starts_with($e->profil, 'facturx')) {
			return ['zugferd', str_contains($e->version, 'ZUGFeRD 2') || str_contains($e->version, 'Factur-X 1') ? '2' : null];
		}
		return [null, null];
	}

	/**
	 * @param list<Format> $formate
	 * @return Format|null
	 */
	private static function eintrag(array $formate, string $familie, string $version): ?array {
		$passend = null;
		foreach ($formate as $f) {
			if ($f['familie'] !== $familie) {
				continue;
			}
			if ($f['version'] === $version) {
				return $f;
			}
			// „3.x“ (Kennung ohne Unterversion): die neueste Fassung dieser Hauptversion
			if (str_ends_with($version, '.x') && str_starts_with($f['version'], substr($version, 0, -1))
				&& ($passend === null || version_compare($f['version'], $passend['version'], '>'))) {
				$passend = $f;
			}
		}
		return $passend;
	}

	/**
	 * Version, die am Tag gilt (die zuletzt in Kraft getretene).
	 *
	 * @param list<Format> $formate
	 * @return Format|null
	 */
	private static function aktuell(array $formate, string $familie, string $tag): ?array {
		$best = null;
		foreach ($formate as $f) {
			if ($f['familie'] === $familie && self::status($f, $tag) === 'gilt' && $f['gilt_ab'] !== null
				&& ($best === null || strcmp($f['gilt_ab'], $best['gilt_ab'] ?? '') > 0)) {
				$best = $f;
			}
		}
		return $best;
	}

	/**
	 * @param Format $f
	 * @return 'gilt'|'veraltet'|'kuenftig'|'angekuendigt'
	 */
	public static function status(array $f, string $tag): string {
		if ($f['angekuendigt'] && $f['gilt_ab'] === null) {
			return 'angekuendigt';
		}
		if ($f['gilt_ab'] !== null && $tag < $f['gilt_ab']) {
			return 'kuenftig';
		}
		if ($f['gilt_bis'] !== null && $tag > $f['gilt_bis']) {
			return 'veraltet';
		}
		return 'gilt';
	}

	// ---------------------------------------------------------------- Laden

	/** @return list<array<array-key, mixed>> */
	private function rohRegeln(): array {
		/** @var list<array<array-key, mixed>> */
		return $this->laden()['inhalt']['regeln'];
	}

	/** @return array{inhalt: array<string, mixed>, quelle: 'paket'|'eingebaut'} */
	private function laden(): array {
		if ($this->geladen === null) {
			try {
				$inhalt = $this->inhalte?->aktuell(self::PAKET);
			} catch (\Throwable) {
				$inhalt = null;
			}
			if (is_array($inhalt) && self::inhaltGueltig($inhalt)) {
				/** @var array<string, mixed> $inhalt */
				$this->geladen = ['inhalt' => $inhalt, 'quelle' => 'paket'];
			} else {
				$this->geladen = ['inhalt' => RegelstandEingebaut::inhalt(), 'quelle' => 'eingebaut'];
			}
		}
		return $this->geladen;
	}

	// ---------------------------------------------------------------- Hilfen

	private static function text1(mixed $s, int $max): bool {
		return is_string($s) && $s !== '' && mb_strlen($s) <= $max;
	}

	private static function textGueltig(mixed $t): bool {
		if (!is_array($t) || array_is_list($t) || !isset($t['en'], $t['de'])) {
			return false;
		}
		/** @var mixed $s */
		foreach ($t as $sprache => $s) {
			if (!in_array($sprache, self::SPRACHEN, true) || !self::text1($s, 600)) {
				return false;
			}
		}
		return true;
	}

	private static function regelId(mixed $id): bool {
		return is_string($id) && preg_match('/^[A-Z][A-Za-z0-9-]{1,39}$/D', $id) === 1;
	}

	private static function feldId(mixed $f): bool {
		return is_string($f) && preg_match('/^B[TG]-[A-Z0-9-]{1,12}$/D', $f) === 1;
	}

	private static function codeListe(mixed $l): bool {
		if (!is_array($l) || !array_is_list($l) || $l === [] || count($l) > 200) {
			return false;
		}
		/** @var mixed $c */
		foreach ($l as $c) {
			if (!is_string($c) || preg_match('/^[A-Za-z0-9.+_-]{1,40}$/D', $c) !== 1) {
				return false;
			}
		}
		return true;
	}

	private static function datumOderNull(mixed $s): bool {
		return $s === null || (is_string($s) && self::datum($s));
	}

	private static function datum(string $s): bool {
		return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
	}
}
