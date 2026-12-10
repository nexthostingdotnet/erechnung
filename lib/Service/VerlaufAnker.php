<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Notification\Melder;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Kettenende des Verlaufs automatisch außerhalb der Datenbank aufheben (Sicherheit-3, Rest von Nr. 18).
 *
 * Wöchentlich (VerlaufAnkerJob) wird je Ablage die Kette geprüft und bei Erfolg eine Zeile „Zeit Anzahl Kettenwert
 * Signatur“ an eine Datei in den App-Daten angehängt (appdata_<instanz>/erechnung/verlauf-anker/ablage-<id>.txt). Die
 * Datei liegt im Datenverzeichnis, nicht in der Datenbank, und ist für Nutzer nicht erreichbar (Sicherheit-4 Nr. 100a).
 * Gelesen werden höchstens die letzten MAX_LESEN Bytes, geschrieben höchstens MAX_ZEILEN Zeilen.
 *
 * Wer nur die Datenbank ändert (Kette austauschen, Einträge am Ende löschen, alles löschen), fällt bei der nächsten
 * Prüfung auf: Jeder aufgehobene Stand muss sich in der Kette an seiner Stelle wiederfinden. Dann gehen eine
 * Benachrichtigung an die Admins und ein Eintrag ins Nextcloud-Log.
 *
 * Sicherheit-5 Nr. 114a:
 * - Jede Zeile trägt eine HMAC-Signatur mit einem Schlüssel aus dem Nextcloud-secret, gebunden an die Ablage. Zeilen
 *   mit falscher Signatur melden „anker_datei“, statt still wegzufallen.
 * - Beim ersten Aufheben steht in der (signierten) Kette der Eintrag „anker_angelegt“. Fehlt danach die Datei oder ist
 *   sie nicht lesbar, heißt das „anker_fehlt“ und nicht mehr „in Ordnung“. Der Wochenlauf verankert dann nichts neu.
 *   Neu anlegen kann nur ein Admin mit occ erechnung:verlauf:pruefen --neu-verankern=<id>, das steht dann im Verlauf.
 *
 * @psalm-api
 */
class VerlaufAnker {
	public const ORDNER = 'verlauf-anker';
	public const MAX_ZEILEN = 2000;
	/** 2.000 Zeilen zu je höchstens 140 Bytes passen sicher hinein */
	public const MAX_LESEN = 393216;
	public const AKTION_ANGELEGT = 'anker_angelegt';
	public const AKTION_NEU = 'anker_neu';
	private const SIG = 's1:';

	private ?string $schluessel = null;

	public function __construct(
		private VerlaufService $verlauf,
		private AblageMapper $ablagen,
		private IAppData $appData,
		private Melder $melder,
		private ITimeFactory $zeit,
		private LoggerInterface $log,
		private IConfig $config,
	) {
	}

	public static function dateiname(int $ablageId): string {
		return 'ablage-' . $ablageId . '.txt';
	}

	/**
	 * Aufgehobene Stände einer Ablage und Befund zur Datei.
	 *
	 * @return array{staende: array<int, string>, fehler: ?string} fehler: null, anker_fehlt, anker_datei
	 */
	public function lesen(Ablage $a): array {
		try {
			$d = $this->datei($a, false);
			$text = $d === null ? null : self::ende($d);
		} catch (\Throwable $e) {
			$this->log->warning('E-Rechnung: Prüfkettendatei von Ablage {id} nicht lesbar', ['id' => $a->getId(), 'exception' => $e]);
			$text = null;
		}
		if ($text === null) {
			$pflicht = $this->verlauf->hatAktion($a->getId(), self::AKTION_ANGELEGT);
			return ['staende' => [], 'fehler' => $pflicht ? 'anker_fehlt' : null];
		}
		[$zeilen, $falsch] = $this->zeilen($a->getId(), $text);
		$staende = [];
		foreach ($zeilen as [, $n, $k]) {
			$staende[$n] = $k;
		}
		$fehler = null;
		if ($falsch > 0) {
			$fehler = 'anker_datei';
		} elseif ($staende === [] && $this->verlauf->hatAktion($a->getId(), self::AKTION_ANGELEGT)) {
			$fehler = 'anker_fehlt';
		}
		return ['staende' => $staende, 'fehler' => $fehler];
	}

	/**
	 * Gültige, richtig signierte Zeilen „Zeit Anzahl Kettenwert Signatur“ (höchstens die letzten MAX_ZEILEN) und die
	 * Zahl der Zeilen in dieser Form mit falscher Signatur. Alles andere (Kopf, Leerzeilen) fällt weg.
	 *
	 * @return array{0: list<array{0: string, 1: int, 2: string}>, 1: int}
	 */
	private function zeilen(int $ablageId, string $text): array {
		$aus = [];
		$falsch = 0;
		$muster = '/^(\S{1,40}) (\d{1,10}) (' . preg_quote(VerlaufService::V2, '/') . '[A-Za-z0-9_-]{43}) (' . preg_quote(self::SIG, '/') . '[A-Za-z0-9_-]{43})$/D';
		foreach (explode("\n", $text) as $z) {
			if (preg_match($muster, rtrim($z, "\r"), $m) !== 1) {
				continue;
			}
			if (!hash_equals($this->signatur($ablageId, $m[1], (int)$m[2], $m[3]), $m[4])) {
				$falsch++;
				continue;
			}
			$aus[] = [$m[1], (int)$m[2], $m[3]];
		}
		return [array_slice($aus, -self::MAX_ZEILEN), $falsch];
	}

	/** Signatur einer Zeile, gebunden an Ablage, Zeit, Anzahl und Kettenwert. */
	public function signatur(int $ablageId, string $zeit, int $n, string $kette): string {
		$this->schluessel ??= hash_hmac('sha256', 'nh-erechnung-verlauf-anker', $this->config->getSystemValueString('secret', ''), true);
		$mac = hash_hmac('sha256', 'nh-erechnung-anker|' . $ablageId . '|' . $zeit . '|' . $n . '|' . $kette, $this->schluessel, true);
		return self::SIG . rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
	}

	/** @return array{geprueft: int, fehler_bei: ?int, ende: string, grund: ?string} */
	public function pruefe(Ablage $a): array {
		$l = $this->lesen($a);
		return $this->verlauf->pruefe($a->getId(), $l['staende'], $l['fehler']);
	}

	public function standText(Ablage $a): string {
		$l = $this->lesen($a);
		return $this->verlauf->standText($a->getId(), $a->getName(), $this->zeit->getTime(), $l['staende'], $l['fehler']);
	}

	/**
	 * Alle Ablagen prüfen und den Stand fortschreiben. Weicht eine ab oder scheitert das Aufheben, wird gemeldet.
	 *
	 * @return int Anzahl Ablagen mit Abweichung oder Fehler
	 */
	public function alle(): int {
		$abweichend = 0;
		foreach ($this->ablagen->alle() as $a) {
			try {
				if (!$this->fortschreiben($a)) {
					$abweichend++;
				}
			} catch (\Throwable $e) {
				// Sicherheit-5 Nr. 114: nicht nur ins Log, sonst fällt ein dauerhaft scheiternder Lauf niemandem auf
				$abweichend++;
				$this->log->error('E-Rechnung: Prüfkette von Ablage {id} nicht aufgehoben', ['id' => $a->getId(), 'exception' => $e]);
				$this->melder->anAdmins('verlauf_anker_fehler', ['ablage' => $a->getId()]);
			}
		}
		return $abweichend;
	}

	/**
	 * @return bool Kette in Ordnung (und Stand angehängt)
	 * @throws \RuntimeException wenn die Datei nicht geschrieben werden kann
	 */
	public function fortschreiben(Ablage $a): bool {
		$l = $this->lesen($a);
		$r = $this->verlauf->pruefe($a->getId(), $l['staende'], $l['fehler']);
		if ($r['grund'] !== null) {
			$this->log->error('E-Rechnung: Verlauf von Ablage {id} wurde verändert: {text}', ['id' => $a->getId(), 'text' => VerlaufService::ergebnisText($r)]);
			$this->melder->anAdmins('verlauf_kette', ['ablage' => $a->getId(), 'grund' => $r['grund']]);
			return false;
		}
		if (!$this->verlauf->hatAktion($a->getId(), self::AKTION_ANGELEGT)) {
			// zuerst in die Kette, dann die Datei: Scheitert die Datei, meldet der nächste Lauf „anker_fehlt“
			$this->verlauf->schreibe($a->getId(), null, null, self::AKTION_ANGELEGT, null, null, 'Prüfkette wird ab jetzt wöchentlich außerhalb der Datenbank aufgehoben');
			$r = $this->verlauf->pruefe($a->getId(), $l['staende']);
			if ($r['grund'] !== null) {
				return false;
			}
		}
		$this->schreibeDatei($a, $r['geprueft'], $r['ende'], false);
		return true;
	}

	/**
	 * Anker-Datei neu anlegen, nachdem sie verloren ging (nur occ). Geht nur, wenn die Kette selbst stimmt; der
	 * Vorgang steht danach im Verlauf.
	 *
	 * @return array{geprueft: int, fehler_bei: ?int, ende: string, grund: ?string}
	 */
	public function neuVerankern(Ablage $a, string $grund): array {
		$r = $this->verlauf->pruefe($a->getId());
		if ($r['grund'] !== null) {
			return $r;
		}
		$this->verlauf->schreibe($a->getId(), null, null, self::AKTION_NEU, null, null, 'Aufgehobener Stand außerhalb der Datenbank neu angelegt (occ): ' . mb_substr($grund, 0, 500));
		if (!$this->verlauf->hatAktion($a->getId(), self::AKTION_ANGELEGT)) {
			$this->verlauf->schreibe($a->getId(), null, null, self::AKTION_ANGELEGT, null, null, 'Prüfkette wird ab jetzt wöchentlich außerhalb der Datenbank aufgehoben');
		}
		$r = $this->verlauf->pruefe($a->getId());
		if ($r['grund'] === null) {
			$this->schreibeDatei($a, $r['geprueft'], $r['ende'], true);
		}
		return $r;
	}

	/** @throws \RuntimeException */
	private function schreibeDatei(Ablage $a, int $n, string $ende, bool $neu): void {
		$d = $this->datei($a, true);
		if ($d === null) {
			throw new \RuntimeException('Prüfkettendatei nicht erreichbar');
		}
		$alt = $neu ? [] : $this->zeilen($a->getId(), self::ende($d))[0];
		$zeilen = array_map(fn (array $z): string => $this->zeile($a->getId(), $z[0], $z[1], $z[2]), array_slice($alt, -(self::MAX_ZEILEN - 1)));
		$zeilen[] = $this->zeile($a->getId(), gmdate('Y-m-d\TH:i:s\Z', $this->zeit->getTime()), $n, $ende);
		$d->putContent("# Prüfkette des Verlaufs (E-Rechnung): Zeit Anzahl Kettenwert Signatur\n" . implode("\n", $zeilen) . "\n");
	}

	private function zeile(int $ablageId, string $zeit, int $n, string $kette): string {
		return $zeit . ' ' . $n . ' ' . $kette . ' ' . $this->signatur($ablageId, $zeit, $n, $kette);
	}

	/** Höchstens die letzten MAX_LESEN Bytes; eine angeschnittene erste Zeile wird verworfen. */
	private static function ende(ISimpleFile $d): string {
		if ($d->getSize() <= self::MAX_LESEN) {
			return $d->getContent();
		}
		$h = $d->read();
		if (!is_resource($h)) {
			throw new \RuntimeException('Prüfkettendatei nicht lesbar');
		}
		try {
			fseek($h, -self::MAX_LESEN, SEEK_END);
			$text = (string)stream_get_contents($h, self::MAX_LESEN);
		} finally {
			fclose($h);
		}
		$nl = strpos($text, "\n");
		return $nl === false ? '' : substr($text, $nl + 1);
	}

	/** @throws \Throwable wenn die App-Daten nicht erreichbar sind */
	private function datei(Ablage $a, bool $anlegen): ?ISimpleFile {
		try {
			$ordner = $this->appData->getFolder(self::ORDNER);
		} catch (NotFoundException) {
			if (!$anlegen) {
				return null;
			}
			$ordner = $this->appData->newFolder(self::ORDNER);
		}
		return $this->dateiIn($ordner, self::dateiname($a->getId()), $anlegen);
	}

	private function dateiIn(ISimpleFolder $ordner, string $name, bool $anlegen): ?ISimpleFile {
		if ($ordner->fileExists($name)) {
			return $ordner->getFile($name);
		}
		return $anlegen ? $ordner->newFile($name) : null;
	}
}
