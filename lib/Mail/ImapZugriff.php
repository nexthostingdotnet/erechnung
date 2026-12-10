<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/**
 * Schlanker IMAP4rev1-Client (RFC 3501) für genau das, was der Mail-Eingang braucht: Anmelden (nur über TLS),
 * Ordner auflisten, SELECT, UID SEARCH, UID FETCH (Größe, Kopf, ganze Mail mit Größenbremse), UID MOVE,
 * UID STORE, LOGOUT. Löschen (\Deleted, EXPUNGE) gibt es absichtlich nicht.
 *
 * Antworten werden als Folge aus Textzeilen und Literalen gelesen ({n}) und nur dort in Token zerlegt,
 * wo es nötig ist (LIST, SEARCH, FETCH). Zugangsdaten tauchen in keiner Ausnahme auf.
 */
final class ImapZugriff implements PostfachZugriff {
	/** Längste Antwortzeile (ohne Literale). */
	private const MAX_ZEILE = 1048576;
	/** Größtes Literal außerhalb von „ganze Mail holen“. */
	private const MAX_LITERAL = 1048576;
	/** Obergrenze für alles, was eine einzelne Antwort zusätzlich zum erlaubten Literal liefern darf. */
	private const MAX_ANTWORT = 64 * 1048576;
	/** Größtes Literal, das noch gelesen und verworfen wird; darüber wird die Verbindung beendet. */
	private const MAX_VERWERFEN = 64 * 1048576;
	private const MAX_ORDNER = 1000;
	/** Höchstens so viele UIDs aus einer SEARCH-Antwort (die kleinsten; je Lauf werden ohnehin nur 50 abgerufen) */
	public const MAX_UIDS = 1000;
	private const KOPF = 'BODY.PEEK[HEADER.FIELDS (MESSAGE-ID FROM SUBJECT DATE)]';

	private int $nr = 0;
	/** @var array<string, true> */
	private array $faehig = [];
	private bool $offen = true;
	private bool $getrennt = false;

	/** @var list<string|null> Zerleger: Teile der Antwort (gerade Stellen Text, ungerade Literale) */
	private array $ts = [];
	private int $ti = 0;
	private int $tp = 0;

	public function __construct(
		private Leitung $l,
	) {
	}

	/**
	 * Begrüßung lesen, bei $starttls auf TLS umschalten und anmelden.
	 *
	 * @throws MailFehler
	 */
	public function anmelden(bool $starttls, string $benutzer, #[\SensitiveParameter] string $passwort): void {
		$gruss = (string)$this->antwort(self::MAX_LITERAL, $gelesen)[0];
		if (preg_match('/^\* (OK|PREAUTH)\b/i', $gruss, $m) !== 1) {
			throw new MailFehler('verbindung');
		}
		$preauth = strtoupper($m[1]) === 'PREAUTH';
		$this->faehigkeitenAus($gruss);
		if ($starttls) {
			// Nach PREAUTH ist STARTTLS nicht mehr erlaubt: unverschlüsselt arbeiten wir nie.
			if ($preauth) {
				throw new MailFehler('tls_pflicht');
			}
			if ($this->faehig === []) {
				$this->faehigkeiten();
			}
			if (!isset($this->faehig['STARTTLS'])) {
				throw new MailFehler('tls_pflicht');
			}
			if ($this->befehl(['STARTTLS'])['status'] !== 'OK') {
				throw new MailFehler('tls_pflicht');
			}
			$this->l->tlsStarten();
			// Fähigkeiten von vor TLS gelten nicht mehr (RFC 3501 6.2.1)
			$this->faehig = [];
		}
		if ($preauth) {
			$this->faehigkeiten();
			return;
		}
		if ($this->faehig === []) {
			$this->faehigkeiten();
		}
		if (str_contains($benutzer, "\0") || str_contains($passwort, "\0")) {
			throw new MailFehler('anmeldung');
		}
		if (isset($this->faehig['LOGINDISABLED'])) {
			if (!isset($this->faehig['AUTH=PLAIN'])) {
				throw new MailFehler('anmeldung');
			}
			$r = $this->befehl(['AUTHENTICATE PLAIN', ['w' => base64_encode("\0" . $benutzer . "\0" . $passwort)]]);
		} else {
			$r = $this->befehl(['LOGIN ', $this->astring($benutzer), ' ', $this->astring($passwort)]);
		}
		if ($r['status'] !== 'OK') {
			throw new MailFehler('anmeldung');
		}
		$this->faehig = [];
		if (!$this->faehigkeitenAus($r['text'])) {
			$this->faehigkeiten();
		}
	}

	#[\Override]
	public function ordnerListe(): array {
		$r = $this->befehl(['LIST "" "*"']);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('verbindung');
		}
		$aus = [];
		foreach ($r['unmarkiert'] as $segs) {
			if (preg_match('/^\* LIST /i', (string)$segs[0], $m) !== 1) {
				continue;
			}
			$t = $this->tokens($segs, strlen($m[0]));
			if (count($t) < 3 || !is_array($t[0]) || !is_string($t[2])) {
				continue;
			}
			$merkmale = array_map(static fn (mixed $f): string => strtoupper(is_string($f) ? $f : ''), $t[0]);
			if (in_array('\\NOSELECT', $merkmale, true) || in_array('\\NONEXISTENT', $merkmale, true)) {
				continue;
			}
			$aus[] = self::ordnerDekodieren($t[2]);
			if (count($aus) >= self::MAX_ORDNER) {
				break;
			}
		}
		return $aus;
	}

	#[\Override]
	public function waehle(string $ordner): int {
		$r = $this->befehl(['SELECT ', $this->astring(self::ordnerKodieren($ordner))]);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('ordner_fehlt');
		}
		foreach ($r['unmarkiert'] as $segs) {
			if (preg_match('/^\* OK \[UIDVALIDITY (\d{1,10})\]/i', (string)$segs[0], $m) === 1) {
				return (int)$m[1];
			}
		}
		return 0;
	}

	#[\Override]
	public function uidsAb(int $ab): array {
		$ab = max(1, $ab);
		$r = $this->befehl(['UID SEARCH UID ' . $ab . ':*']);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('verbindung');
		}
		$aus = [];
		foreach ($r['unmarkiert'] as $segs) {
			if (preg_match('/^\* SEARCH\b(.*)$/i', (string)$segs[0], $m) !== 1) {
				continue;
			}
			// Zahlen einzeln lesen statt preg_split über die ganze Zeile; behalten werden nur die kleinsten MAX_UIDS
			// (Sicherheit-2 Nr. 46: ein Server mit Hunderttausenden UIDs bläht sonst den Speicher auf)
			$p = 0;
			$zeile = $m[1];
			while (preg_match('/\G\s*(\S+)/', $zeile, $t, 0, $p) === 1) {
				$p += strlen($t[0]);
				$z = $t[1];
				// „n:*“ liefert immer auch die höchste UID, selbst wenn sie kleiner als n ist (RFC 3501 6.4.8)
				if (preg_match('/^\d{1,10}$/D', $z) === 1 && (int)$z >= $ab) {
					$aus[(int)$z] = (int)$z;
					if (count($aus) > 2 * self::MAX_UIDS) {
						ksort($aus);
						$aus = array_slice($aus, 0, self::MAX_UIDS, true);
					}
				}
			}
		}
		ksort($aus);
		return array_values(array_slice($aus, 0, self::MAX_UIDS, true));
	}

	#[\Override]
	public function groessen(array $uids): array {
		if ($uids === []) {
			return [];
		}
		$r = $this->befehl(['UID FETCH ' . implode(',', $uids) . ' (RFC822.SIZE)']);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('verbindung');
		}
		$aus = [];
		foreach ($this->fetches($r['unmarkiert']) as $f) {
			$uid = $f['UID'] ?? null;
			$groesse = $f['RFC822.SIZE'] ?? null;
			if (is_string($uid) && is_string($groesse) && ctype_digit($uid) && ctype_digit($groesse) && in_array((int)$uid, $uids, true)) {
				$aus[(int)$uid] = (int)$groesse;
			}
		}
		return $aus;
	}

	#[\Override]
	public function kopf(int $uid): string {
		$r = $this->befehl(['UID FETCH ' . $uid . ' (' . self::KOPF . ')']);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('verbindung');
		}
		foreach ($this->fetches($r['unmarkiert']) as $f) {
			if (($f['UID'] ?? null) !== (string)$uid) {
				continue;
			}
			foreach ($f as $schluessel => $wert) {
				if (str_starts_with($schluessel, 'BODY[HEADER') && is_string($wert)) {
					return $wert;
				}
			}
		}
		return '';
	}

	#[\Override]
	public function holen(int $uid, int $max): ?string {
		$r = $this->befehl(['UID FETCH ' . $uid . ' (BODY.PEEK[])'], $max);
		if ($r['status'] !== 'OK') {
			return null;
		}
		foreach ($this->fetches($r['unmarkiert']) as $f) {
			if (($f['UID'] ?? null) === (string)$uid && array_key_exists('BODY[]', $f)) {
				return is_string($f['BODY[]']) ? $f['BODY[]'] : null;
			}
		}
		return null;
	}

	#[\Override]
	public function kannVerschieben(): bool {
		return isset($this->faehig['MOVE']);
	}

	#[\Override]
	public function verschieben(int $uid, string $ziel): void {
		if (!$this->kannVerschieben()) {
			throw new MailFehler('ordner_fehlt');
		}
		$r = $this->befehl(['UID MOVE ' . $uid . ' ', $this->astring(self::ordnerKodieren($ziel))]);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('ordner_fehlt');
		}
	}

	#[\Override]
	public function markieren(int $uid): void {
		if ($this->befehl(['UID STORE ' . $uid . ' +FLAGS.SILENT (\\Seen ' . self::SCHLAGWORT . ')'])['status'] === 'OK') {
			return;
		}
		// Server ohne eigene Schlagwörter (PERMANENTFLAGS ohne \*): nur gelesen
		if ($this->befehl(['UID STORE ' . $uid . ' +FLAGS.SILENT (\\Seen)'])['status'] !== 'OK') {
			throw new MailFehler('verbindung');
		}
	}

	#[\Override]
	public function abmelden(): void {
		if ($this->getrennt) {
			return;
		}
		$this->getrennt = true;
		if ($this->offen) {
			try {
				$this->befehl(['LOGOUT']);
			} catch (MailFehler) {
				// Verbindung schon weg: nichts zu tun
			}
		}
		$this->offen = false;
		$this->l->schliessen();
	}

	/** Ordnername nach „modified UTF-7“ (RFC 3501 5.1.3). */
	public static function ordnerKodieren(string $s): string {
		$s = mb_scrub($s, 'UTF-8');
		$aus = '';
		$puffer = '';
		foreach (mb_str_split($s, 1, 'UTF-8') as $z) {
			$o = mb_ord($z, 'UTF-8');
			if ($o >= 0x20 && $o <= 0x7E) {
				if ($puffer !== '') {
					$aus .= self::utf7Block($puffer);
					$puffer = '';
				}
				$aus .= $z === '&' ? '&-' : $z;
			} else {
				$puffer .= $z;
			}
		}
		return $puffer === '' ? $aus : $aus . self::utf7Block($puffer);
	}

	private static function utf7Block(string $utf8): string {
		return '&' . str_replace('/', ',', rtrim(base64_encode(mb_convert_encoding($utf8, 'UTF-16BE', 'UTF-8')), '=')) . '-';
	}

	/** Ordnername aus „modified UTF-7“ nach UTF-8. */
	public static function ordnerDekodieren(string $s): string {
		$aus = (string)preg_replace_callback('/&([A-Za-z0-9+,]*)-/', static function (array $m): string {
			if ($m[1] === '') {
				return '&';
			}
			$b = base64_decode(str_replace(',', '/', $m[1]), true);
			return $b === false ? $m[0] : mb_convert_encoding($b, 'UTF-8', 'UTF-16BE');
		}, $s);
		return mb_scrub($aus, 'UTF-8');
	}

	/** @return string|array{l: string} Zeichenkette in Anführungszeichen oder als Literal (Steuer- und 8-Bit-Zeichen) */
	private function astring(#[\SensitiveParameter] string $s): string|array {
		if (preg_match('/^[\x20-\x7E]*$/D', $s) === 1) {
			return '"' . addcslashes($s, '"\\') . '"';
		}
		return ['l' => $s];
	}

	private function faehigkeiten(): void {
		$r = $this->befehl(['CAPABILITY']);
		if ($r['status'] !== 'OK') {
			throw new MailFehler('verbindung');
		}
		foreach ($r['unmarkiert'] as $segs) {
			if (preg_match('/^\* CAPABILITY (.*)$/i', (string)$segs[0], $m) === 1) {
				$this->faehigkeitenSetzen($m[1]);
			}
		}
	}

	/** Fähigkeiten aus „[CAPABILITY …]“ in einer Statuszeile; false, wenn keine dabei waren. */
	private function faehigkeitenAus(string $text): bool {
		if (preg_match('/\[CAPABILITY ([^\]]*)\]/i', $text, $m) === 1) {
			$this->faehigkeitenSetzen($m[1]);
			return true;
		}
		return false;
	}

	private function faehigkeitenSetzen(string $liste): void {
		foreach (preg_split('/\s+/', strtoupper(trim($liste))) ?: [] as $f) {
			if ($f !== '') {
				$this->faehig[$f] = true;
			}
		}
	}

	/**
	 * Befehl senden und bis zur markierten Antwort lesen.
	 * Teile: Text, ['l' => Literal] oder ['w' => Daten nach einer Fortsetzungsanfrage „+“ (AUTHENTICATE)].
	 *
	 * @param list<string|array{l: string}|array{w: string}> $teile
	 * @return array{status: string, text: string, unmarkiert: list<list<string|null>>}
	 */
	private function befehl(#[\SensitiveParameter] array $teile, int $maxLiteral = self::MAX_LITERAL): array {
		if (!$this->offen) {
			throw new MailFehler('verbindung');
		}
		$tag = 'E' . (++$this->nr);
		$puffer = $tag . ' ';
		$plus = isset($this->faehig['LITERAL+']);
		$unmarkiert = [];
		foreach ($teile as $t) {
			if (is_string($t)) {
				$puffer .= $t;
				continue;
			}
			if (isset($t['l'])) {
				if ($plus) {
					$puffer .= '{' . strlen($t['l']) . "+}\r\n" . $t['l'];
					continue;
				}
				$puffer .= '{' . strlen($t['l']) . '}';
				$daten = $t['l'];
			} else {
				$daten = $t['w'] ?? '';
			}
			$this->l->schreibe($puffer . "\r\n");
			// Auf die Fortsetzungsanfrage warten; lehnt der Server ab, ist der Befehl hier zu Ende.
			while (true) {
				$segs = $this->antwort(self::MAX_LITERAL, $gelesen);
				$kopf = (string)$segs[0];
				if (str_starts_with($kopf, '+')) {
					break;
				}
				if (str_starts_with($kopf, $tag . ' ')) {
					return $this->status($kopf, $unmarkiert);
				}
				$unmarkiert[] = $segs;
				if (count($unmarkiert) > 1000) {
					throw new MailFehler('verbindung');
				}
			}
			$puffer = $daten;
		}
		$this->l->schreibe($puffer . "\r\n");
		$summe = 0;
		while (true) {
			$segs = $this->antwort($maxLiteral, $gelesen);
			$summe += $gelesen;
			if ($summe > $maxLiteral + self::MAX_ANTWORT) {
				throw new MailFehler('verbindung');
			}
			$kopf = (string)$segs[0];
			if (str_starts_with($kopf, $tag . ' ')) {
				return $this->status($kopf, $unmarkiert);
			}
			if (str_starts_with($kopf, '+')) {
				throw new MailFehler('verbindung');
			}
			if (preg_match('/^\* BYE\b/i', $kopf) === 1) {
				$this->offen = false;
			}
			$unmarkiert[] = $segs;
		}
	}

	/**
	 * @param list<list<string|null>> $unmarkiert
	 * @return array{status: string, text: string, unmarkiert: list<list<string|null>>}
	 */
	private function status(string $kopf, array $unmarkiert): array {
		if (preg_match('/^\S+ (OK|NO|BAD)\b ?(.*)$/is', $kopf, $m) !== 1) {
			throw new MailFehler('verbindung');
		}
		return ['status' => strtoupper($m[1]), 'text' => $m[2], 'unmarkiert' => $unmarkiert];
	}

	/**
	 * Eine Antwort lesen: Textzeilen und Literale im Wechsel. Literale über $maxLiteral werden gelesen und verworfen
	 * (der Platz in der Liste ist dann null), damit die Verbindung im Takt bleibt.
	 *
	 * @param-out int $gelesen
	 * @return non-empty-list<string|null>
	 */
	private function antwort(int $maxLiteral, ?int &$gelesen = 0): array {
		$segs = [];
		$gelesen = 0;
		$literalSumme = 0;
		while (true) {
			$z = $this->l->zeile(self::MAX_ZEILE);
			$gelesen += strlen($z);
			$z = (string)preg_replace('/\r?\n$/', '', $z);
			$segs[] = $z;
			if (preg_match('/\{(\d{1,10})\+?\}$/', $z, $m) !== 1) {
				return $segs;
			}
			$n = (int)$m[1];
			if ($n > max($maxLiteral, self::MAX_VERWERFEN)) {
				// Nicht gigabyteweise verwerfen: Verbindung beenden
				$this->getrennt = true;
				$this->offen = false;
				$this->l->schliessen();
				throw new MailFehler('verbindung');
			}
			if ($n > $maxLiteral || $literalSumme + $n > $maxLiteral + self::MAX_LITERAL) {
				$this->l->verwirf($n);
				$segs[] = null;
				// Verworfenes zählt mit (Obergrenze je Antwort in befehl())
				$gelesen += $n;
			} else {
				$segs[] = $n === 0 ? '' : $this->l->lies($n);
				$literalSumme += $n;
				$gelesen += $n;
			}
			if (count($segs) > 2000) {
				throw new MailFehler('verbindung');
			}
		}
	}

	/**
	 * FETCH-Antworten als Schlüssel => Wert (Schlüssel groß geschrieben).
	 *
	 * Nur Werte, die Zeichenketten sind (Listen wie FLAGS werden zu null).
	 *
	 * @param list<list<string|null>> $unmarkiert
	 * @return list<array<string, string|null>>
	 */
	private function fetches(array $unmarkiert): array {
		$aus = [];
		foreach ($unmarkiert as $segs) {
			if (preg_match('/^\* \d+ FETCH /i', (string)$segs[0], $m) !== 1) {
				continue;
			}
			$t = $this->tokens($segs, strlen($m[0]));
			if (!isset($t[0]) || !is_array($t[0])) {
				continue;
			}
			$l = array_values($t[0]);
			$paar = [];
			for ($i = 0; $i + 1 < count($l); $i += 2) {
				if (is_string($l[$i])) {
					$paar[strtoupper($l[$i])] = self::zeichenkette($l[$i + 1]);
				}
			}
			$aus[] = $paar;
		}
		return $aus;
	}

	private static function zeichenkette(mixed $v): ?string {
		return is_string($v) ? $v : null;
	}

	/**
	 * @param list<string|null> $segs
	 * @return list<mixed>
	 */
	private function tokens(array $segs, int $ab): array {
		$this->ts = $segs;
		$this->ti = 0;
		$this->tp = $ab;
		try {
			return $this->liste(0);
		} finally {
			$this->ts = [];
		}
	}

	/** @return list<mixed> */
	private function liste(int $tiefe): array {
		if ($tiefe > 20) {
			throw new MailFehler('verbindung');
		}
		$aus = [];
		while (true) {
			$text = $this->ts[$this->ti] ?? '';
			$laenge = strlen($text);
			while ($this->tp < $laenge && $text[$this->tp] === ' ') {
				$this->tp++;
			}
			if ($this->tp >= $laenge) {
				return $aus;
			}
			$c = $text[$this->tp];
			if ($c === '(') {
				$this->tp++;
				$aus[] = $this->liste($tiefe + 1);
			} elseif ($c === ')') {
				$this->tp++;
				return $aus;
			} elseif ($c === '"') {
				$aus[] = $this->inAnfuehrung($text);
			} elseif ($c === '{' && preg_match('/\G\{\d{1,10}\+?\}\z/', $text, $m, 0, $this->tp) === 1) {
				$aus[] = $this->ts[$this->ti + 1] ?? null;
				$this->ti += 2;
				$this->tp = 0;
			} else {
				$aus[] = $this->atom($text);
			}
		}
	}

	private function inAnfuehrung(string $text): string {
		$aus = '';
		$laenge = strlen($text);
		$i = $this->tp + 1;
		while ($i < $laenge) {
			$c = $text[$i];
			if ($c === '\\' && $i + 1 < $laenge) {
				$aus .= $text[$i + 1];
				$i += 2;
				continue;
			}
			if ($c === '"') {
				$this->tp = $i + 1;
				return $aus;
			}
			$aus .= $c;
			$i++;
		}
		throw new MailFehler('verbindung');
	}

	/** Atom; eckige Klammern (BODY[HEADER.FIELDS (…)]) gehören dazu, auch mit Leerzeichen darin. */
	private function atom(string $text): ?string {
		if (preg_match('/\G(?:[^ ()\[]|\[[^\]]*\]?)+/', $text, $m, 0, $this->tp) !== 1) {
			$this->tp++;
			return '';
		}
		$this->tp += strlen($m[0]);
		return strtoupper($m[0]) === 'NIL' ? null : $m[0];
	}
}
