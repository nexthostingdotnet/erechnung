<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\Db\Verlauf;
use OCA\ERechnung\Db\VerlaufMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Verlauf mit Prüfkette. Nur anfügen. Lesen der letzten Kette und Einfügen laufen unter einer Sperre je Ablage.
 * Wer selbst eine Transaktion öffnet, hält die Sperre mit gesperrt() bis nach dem Commit, sonst könnte sich die
 * Kette verzweigen.
 *
 * Kette v2 (neue Einträge): „h2:“ + Base64url(HMAC-SHA256(Schlüssel aus dem Nextcloud-secret, vorherige Kette +
 * längenkodierte Felder)). Wer nur die Datenbank ändern kann, kann die Kette damit nicht neu berechnen.
 * Die alte Kette v1 (SHA-256 ohne Schlüssel) wird nicht mehr anerkannt: Es gab keine Altbestände, und wer in die
 * Datenbank schreibt, hätte sonst die ganze Kette durch eine v1-Kette ersetzen können (Sicherheit-2 Nr. 18).
 * Gegen das Abschneiden am Ende stehen Anzahl und letzter Kettenwert im Export-Paket (pruefkette.txt), im
 * Integritätsprotokoll und in der Ausgabe von occ erechnung:verlauf:pruefen. Wer diese Werte außerhalb aufhebt, sieht
 * fehlende Einträge.
 */
class VerlaufService {
	public const V2 = 'h2:';

	/** @var array<int, true> */
	private array $gehalten = [];
	private ?string $schluessel = null;

	public function __construct(
		private VerlaufMapper $mapper,
		private ITimeFactory $zeit,
		private ILockingProvider $sperren,
		private IConfig $config,
	) {
	}

	private function schluessel(): string {
		return $this->schluessel ??= hash_hmac('sha256', 'nh-erechnung-verlauf-schluessel', $this->config->getSystemValueString('secret', ''), true);
	}

	/** Kettenwert v2 für einen Eintrag nach $vorher. */
	public function kette(Verlauf $v, string $vorher): string {
		return self::V2 . rtrim(strtr(base64_encode(hash_hmac('sha256', $v->kettenTextV2($vorher), $this->schluessel(), true)), '+/', '-_'), '=');
	}

	/**
	 * @template T
	 * @param callable(): T $f
	 * @return T
	 */
	public function gesperrt(int $ablageId, callable $f): mixed {
		if (isset($this->gehalten[$ablageId])) {
			return $f();
		}
		$pfad = 'erechnung/verlauf/' . $ablageId;
		for ($i = 0; ; $i++) {
			try {
				$this->sperren->acquireLock($pfad, ILockingProvider::LOCK_EXCLUSIVE);
				break;
			} catch (LockedException $e) {
				if ($i >= 200) {
					throw $e;
				}
				usleep(50000);
			}
		}
		$this->gehalten[$ablageId] = true;
		try {
			return $f();
		} finally {
			unset($this->gehalten[$ablageId]);
			$this->sperren->releaseLock($pfad, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	public function schreibe(int $ablageId, ?int $belegId, ?string $uid, string $aktion, ?string $alt = null, ?string $neu = null, ?string $notiz = null): void {
		$v = new Verlauf();
		$v->setAblageId($ablageId);
		$v->setBelegId($belegId);
		$v->setUid($uid);
		$v->setAktion(substr($aktion, 0, 30));
		$v->setAlt($alt === null ? null : substr($alt, 0, 30));
		$v->setNeu($neu === null ? null : substr($neu, 0, 30));
		$v->setNotiz($notiz === null ? null : mb_substr($notiz, 0, 2000));
		$v->setZeit($this->zeit->getTime());
		$this->gesperrt($ablageId, function () use ($v, $ablageId): void {
			$v->setKette($this->kette($v, $this->mapper->letzteKette($ablageId)));
			$this->mapper->insert($v);
		});
	}

	/**
	 * Prüft die Kette einer Ablage.
	 *
	 * - „ende“ ist der letzte gültige Kettenwert (zum Aufheben außerhalb der Datenbank).
	 * - $anker: früher außerhalb aufgehobene Stände (Anzahl => Kettenwert, siehe VerlaufAnker). Jeder muss sich in der
	 *   Kette an genau dieser Stelle wiederfinden; sonst wurde die Kette ausgetauscht oder gekürzt.
	 * - Eine Ablage ohne einen einzigen Eintrag gilt als verändert: „ablage_angelegt“ steht immer am Anfang
	 *   (Sicherheit-3, Rest von Nr. 18: früher meldete eine ganz gelöschte Kette „0 Einträge, in Ordnung“).
	 * - $ankerFehler: Befund zur Anker-Datei selbst (anker_fehlt, anker_datei, siehe VerlaufAnker). Er gilt, wenn die
	 *   Kette sonst in Ordnung ist (Sicherheit-5 Nr. 114a: früher galt eine fehlende Datei als „in Ordnung“).
	 *
	 * @param array<int, string> $anker
	 * @return array{geprueft: int, fehler_bei: ?int, ende: string, grund: ?string} grund: null, kette, leer, anker, anker_fehlt, anker_datei
	 */
	public function pruefe(int $ablageId, array $anker = [], ?string $ankerFehler = null): array {
		$vorher = VerlaufMapper::START;
		$nach = 0;
		$n = 0;
		do {
			$block = $this->mapper->block($ablageId, $nach, 1000);
			foreach ($block as $v) {
				$n++;
				$k = $v->getKette();
				if (!str_starts_with($k, self::V2) || !hash_equals($this->kette($v, $vorher), $k)) {
					return ['geprueft' => $n, 'fehler_bei' => $v->getId(), 'ende' => $vorher, 'grund' => 'kette'];
				}
				if (isset($anker[$n]) && !hash_equals($anker[$n], $k)) {
					return ['geprueft' => $n, 'fehler_bei' => $v->getId(), 'ende' => $vorher, 'grund' => 'anker'];
				}
				$vorher = $k;
				$nach = $v->getId();
			}
		} while (count($block) === 1000);
		if ($n === 0) {
			return ['geprueft' => 0, 'fehler_bei' => 0, 'ende' => $vorher, 'grund' => 'leer'];
		}
		if ($anker !== [] && max(array_keys($anker)) > $n) {
			// Ein aufgehobener Stand hatte mehr Einträge: am Ende abgeschnitten
			return ['geprueft' => $n, 'fehler_bei' => 0, 'ende' => $vorher, 'grund' => 'anker'];
		}
		if ($ankerFehler !== null) {
			return ['geprueft' => $n, 'fehler_bei' => 0, 'ende' => $vorher, 'grund' => $ankerFehler];
		}
		return ['geprueft' => $n, 'fehler_bei' => null, 'ende' => $vorher, 'grund' => null];
	}

	/** Steht in der Kette der Ablage ein Eintrag mit dieser Aktion? */
	public function hatAktion(int $ablageId, string $aktion): bool {
		return $this->mapper->hatAktion($ablageId, $aktion);
	}

	/** @param array{geprueft: int, fehler_bei: ?int, ende: string, grund: ?string} $r */
	public static function ergebnisText(array $r): string {
		return match ($r['grund']) {
			null => 'in Ordnung',
			'leer' => 'keine Einträge: Verlauf gelöscht',
			'anker' => 'weicht vom aufgehobenen Stand ab (ausgetauscht oder gekürzt)',
			'anker_fehlt' => 'aufgehobener Stand außerhalb der Datenbank fehlt (Datei gelöscht oder nicht lesbar)',
			'anker_datei' => 'aufgehobener Stand außerhalb der Datenbank wurde verändert (Signatur falsch)',
			default => 'Kette bricht bei Eintrag ' . (string)$r['fehler_bei'],
		};
	}

	/**
	 * Kurzer Text mit Anzahl und Kettenende für Export und Protokoll.
	 *
	 * @param array<int, string> $anker
	 */
	public function standText(int $ablageId, string $ablageName, int $jetzt, array $anker = [], ?string $ankerFehler = null): string {
		$r = $this->pruefe($ablageId, $anker, $ankerFehler);
		return "Prüfkette Verlauf (E-Rechnung)\n"
			. 'Ablage: ' . $ablageId . ' ' . $ablageName . "\n"
			. 'Stand: ' . gmdate('Y-m-d H:i:s', $jetzt) . " UTC\n"
			. 'Einträge: ' . $r['geprueft'] . "\n"
			. 'Letzter Kettenwert: ' . $r['ende'] . "\n"
			. 'Prüfung: ' . self::ergebnisText($r) . "\n"
			. "Bitte außerhalb der Nextcloud aufheben. Weniger Einträge oder ein anderer Kettenwert bei einer späteren Prüfung\n"
			. "heißen: Der Verlauf wurde nachträglich verändert.\n";
	}
}
