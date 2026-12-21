<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Eingang;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Event\BelegGeaendert;
use OCA\ERechnung\Leser\Gelesen;
use OCA\ERechnung\Leser\KeineRechnung;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Modell\Betrag;
use OCA\ERechnung\Pruefung\Iban;
use OCA\ERechnung\Pruefung\Zugang;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\VerlaufService;
use OCA\ERechnung\Sperre\SperreService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbFehler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\FilesMetadata\IFilesMetadataManager;
use Psr\Log\LoggerInterface;

/**
 * Eingangs-Verarbeitung (Plus „eingang“): Datei im Ordner Eingang → Beleg → Doppel-Prüfung → Ablage nach Muster →
 * Sperre → Normprüfung vormerken → Verlauf und Ereignis. Idempotent je Datei (unique file_id).
 * Die Originaldatei wird nur verschoben, nie neu geschrieben.
 */
class Verarbeitung {
	/** Größte Datei, die im Eingang gelesen wird (größere gehen nach „Nicht erkannt“). */
	public const MAX_DATEI = 50 * 1024 * 1024;
	private const ENDUNGEN_SONSTIG = ['pdf', 'png', 'jpg', 'jpeg', 'tif', 'tiff', 'webp', 'heic'];

	public function __construct(
		private BelegMapper $belege,
		private RechnungsLeser $leser,
		private LieferantService $lieferanten,
		private Ordner $ordner,
		private SperreService $sperre,
		private VerlaufService $verlauf,
		private Einstellungen $einstellungen,
		private Lizenz $lizenz,
		private ITimeFactory $zeit,
		private IEventDispatcher $events,
		private LoggerInterface $log,
		private Zugang $zugang,
		/** fehlt nur in alten Tests */
		private ?IFilesMetadataManager $metadaten = null,
	) {
	}

	/** Ablage, in deren Eingangsordner (direkt) die Datei liegt, oder null. */
	/**
	 * Legt eine Datei (Upload in der App, Mail-Anhang) in den Eingang und verarbeitet sie sofort.
	 *
	 * @param 'upload'|'mail' $quelle
	 */
	public function ablegenUndVerarbeiten(Ablage $a, string $name, string $bytes, string $quelle, ?int $mailId = null, ?string $uid = null): ?Beleg {
		$eingang = $this->ordner->eingang($a);
		$name = Ablagepfad::bereinige($name);
		if ($name === '') {
			$name = 'beleg';
		}
		// Sicherheit-6 Nr. 124: erst lesen, dann ablegen. Stirbt der Prozess beim Lesen, liegt nichts im Eingang, das der
		// Nachlauf immer wieder anfasst; die Mail selbst fängt der Merker in Mail\Abruf ab.
		$vorab = strlen($bytes) > self::MAX_DATEI || !$this->lizenz->hat('eingang') ? null : $this->lesen($bytes);
		$datei = $eingang->newFile($this->ordner->freierName($eingang, $name), $bytes);
		return $this->verarbeite($a, $datei, $quelle, $mailId, $uid, $vorab);
	}

	/**
	 * Datei, deren Verarbeitung wiederholt abbrach (Sicherheit-6 Nr. 124, EingangNachlaufJob): nach „Nicht erkannt“.
	 */
	public function abgebrochen(Ablage $a, File $datei): void {
		$this->nichtErkannt($a, $datei, $this->ordner->eingang($a), 'abgebrochen');
	}

	/** Gelesene Rechnung oder der Grund, warum es keine ist. */
	private function lesen(string $bytes): Gelesen|KeineRechnung {
		try {
			return $this->leser->lies($bytes);
		} catch (KeineRechnung $e) {
			return $e;
		}
	}

	/**
	 * @param 'ordner'|'upload'|'mail' $quelle
	 * @param Gelesen|KeineRechnung|null $vorab schon gelesener Inhalt genau dieser Datei (nur aus ablegenUndVerarbeiten; null: hier lesen)
	 */
	public function verarbeite(Ablage $a, File $datei, string $quelle = 'ordner', ?int $mailId = null, ?string $uid = null, Gelesen|KeineRechnung|null $vorab = null): ?Beleg {
		if (!$this->lizenz->hat('eingang')) {
			return null;
		}
		$vorhanden = $this->belege->mitDatei($datei->getId());
		if ($vorhanden !== null) {
			return $vorhanden;
		}
		$eingang = $this->ordner->eingang($a);
		if (!Ordner::direktIn($datei, $eingang)) {
			return null;
		}
		// Sicherheit-3 Nr. 74: nur Dateien aus dem Speicher des Eingangs. Eine mit dem Besitzer geteilte Datei, die er in
		// den Eingang schiebt, liegt im Speicher der Eigentümerin; die Sperre träfe deren Datei (bis 30 Jahre).
		if (!Ordner::selberSpeicher($datei, $eingang)) {
			$this->verlauf->schreibe($a->getId(), null, null, 'nicht_erkannt', null, null, 'Datei ' . $datei->getId() . ': fremder_speicher');
			return null;
		}
		$endung = strtolower(pathinfo($datei->getName(), PATHINFO_EXTENSION));
		if ($datei->getSize() > self::MAX_DATEI) {
			$this->nichtErkannt($a, $datei, $eingang, 'zu_gross');
			return null;
		}
		$bytes = $datei->getContent();
		$jetzt = $this->zeit->getTime();

		$ergebnis = $vorab ?? $this->lesen($bytes);
		$gelesen = $ergebnis instanceof Gelesen ? $ergebnis : null;
		$grund = $ergebnis instanceof KeineRechnung ? $ergebnis->grund : null;
		if ($gelesen === null && !in_array($endung, self::ENDUNGEN_SONSTIG, true)) {
			$this->nichtErkannt($a, $datei, $eingang, (string)$grund);
			return null;
		}

		$b = new Beleg();
		$b->setAblageId($a->getId());
		$b->setFileId($datei->getId());
		$b->setQuelle($quelle);
		$b->setMailId($mailId);
		$b->setSha256Datei(hash('sha256', $bytes));
		$b->setStatus('neu');
		$b->setEingegangenAm($jetzt);
		$b->setErstellt($jetzt);
		$b->setGeaendert($jetzt);
		if ($gelesen !== null) {
			$this->uebernehmen($a, $b, $gelesen);
		} else {
			$b->setArt('sonstig');
		}

		// Doppel-Erkennung Stufe 1 und 2 (sicher)
		$shaDatei = $b->getSha256Datei();
		$shaXml = $b->getSha256Xml();
		$lieferantId = $b->getLieferantId();
		$nummer = $b->getRechnungsnrNorm();
		$brutto = $b->getBrutto();
		$datum = $b->getRechnungsdatum();
		$original = $this->belege->gleicherInhalt($a->getId(), 'datei', $shaDatei, 0);
		if ($original === null && $shaXml !== null) {
			$original = $this->belege->gleicherInhalt($a->getId(), 'xml', $shaXml, 0);
		}
		if ($original === null && $lieferantId !== null && $nummer !== null) {
			$original = $this->belege->gleicheNummer($a->getId(), $lieferantId, $nummer, 0);
		}
		if ($original !== null) {
			$b->setStatus('dublette');
			$b->setDubletteVon($original->getId());
			$b->setDubletteArt('sicher');
		} elseif ($lieferantId !== null && $brutto !== null && $datum !== null) {
			// Stufe 3: möglicherweise doppelt (wird abgelegt, bekommt einen Hinweis)
			$t = strtotime($datum . ' 12:00:00 UTC');
			if ($t !== false) {
				$aehnlich = $this->belege->aehnlich($a->getId(), $lieferantId, $brutto, gmdate('Y-m-d', $t - 3 * 86400), gmdate('Y-m-d', $t + 3 * 86400), 0);
				if ($aehnlich !== null) {
					$b->setDubletteVon($aehnlich->getId());
					$b->setDubletteArt('moeglich');
				}
			}
		}

		$pruefen = $gelesen !== null && $b->getStatus() !== 'dublette' && $a->getAutoPruefung() === 1
			&& $this->einstellungen->pruefdienstAn() && $this->zugang->erlaubt() && !$gelesen->erkennung->eingeschraenkt();
		$b->setPruefErgebnis($pruefen ? 'wartet' : 'keine');

		try {
			$b = $this->belege->insert($b);
		} catch (DbFehler $e) {
			if ($e->getReason() === DbFehler::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return $this->belege->mitDatei($datei->getId());
			}
			throw $e;
		}

		if ($gelesen !== null && $quelle !== 'ordner' && $uid !== $a->getBesitzerUid()) {
			$this->erkennungMerken($datei);
		}

		// Datei an ihren Platz
		try {
			if ($b->getStatus() === 'dublette') {
				$this->ordner->verschiebe($datei, $this->ordner->unterordner($eingang, [Ordner::DOPPELT]));
			} elseif ($b->getArt() === 'sonstig') {
				$this->ordner->verschiebe($datei, $this->ordner->unterordner($eingang, [Ordner::OHNE_XML]));
			} else {
				$this->ablegen($a, $b, $datei, $endung);
			}
		} catch (\Throwable $e) {
			$this->log->warning('E-Rechnung: Ablegen von Beleg {id} fehlgeschlagen', ['id' => $b->getId(), 'exception' => $e]);
		}

		$this->verlauf->schreibe($a->getId(), $b->getId(), $uid, $b->getStatus() === 'dublette' ? 'dublette' : 'eingang', null, $b->getStatus(), $quelle);
		$this->events->dispatchTyped(new BelegGeaendert($a, $b, $uid, $b->getStatus() === 'dublette' ? 'dublette' : 'eingang', null, $b->getStatus()));
		return $b;
	}

	/**
	 * Erkennung als Datei-Metadaten merken, damit ein Klick in Dateien die lesbare Rechnung öffnet. Nextcloud meldet
	 * geschriebene Dateien nur im Konto des angemeldeten Nutzers: Lädt jemand anderes als der Besitzer hoch, lief der
	 * MetadatenListener nie, und die abgelegte Rechnung öffnete sich als XML-Quelltext.
	 */
	private function erkennungMerken(File $datei): void {
		try {
			$this->metadaten?->refreshMetadata($datei);
		} catch (\Throwable $e) {
			$this->log->warning('E-Rechnung: Erkennung für Datei {id} nicht gemerkt', ['id' => $datei->getId(), 'exception' => $e]);
		}
	}

	/** Datei nach Muster in die Ablage verschieben und sperren. */
	public function ablegen(Ablage $a, Beleg $b, File $datei, ?string $endung = null): void {
		$endung ??= strtolower(pathinfo($datei->getName(), PATHINFO_EXTENSION));
		$teile = Ablagepfad::teile($a->getMuster() !== '' ? $a->getMuster() : Ablagepfad::STANDARD, [
			'lieferant' => $b->getLieferantName(),
			'datum' => $b->getRechnungsdatum(),
			'nummer' => $b->getRechnungsnr(),
			'eingang' => $b->getEingegangenAm(),
			'endung' => $endung !== '' ? $endung : 'xml',
		]);
		$name = (string)array_pop($teile);
		$ziel = $this->ordner->unterordner($this->ordner->ablage($a), $teile);
		$neu = $this->ordner->verschiebe($datei, $ziel, $name);
		if ($neu instanceof File) {
			$this->sperre->setzeFuerBeleg($a, $b, $neu, null);
		}
	}

	/** Daten aus der gelesenen Rechnung in den Beleg. */
	private function uebernehmen(Ablage $a, Beleg $b, Gelesen $g): void {
		$b->setArt('erechnung');
		$b->setFormat($g->erkennung->format($g->ausPdf));
		$b->setProfil($g->erkennung->profil);
		$b->setSha256Xml(hash('sha256', $g->xml));
		$json = json_encode($g->auffaellig);
		$b->setSchnellcheck($json === false ? null : $json);
		$r = $g->rechnung;
		if ($r === null) {
			return;
		}
		$v = $r->verkaeufer;
		$b->setLieferantName(self::k($v['name'], 300));
		$b->setLieferantUstId(self::k($v['ust_id'], 60));
		$b->setRechnungsnr(self::k($r->nummer, 200));
		$b->setRechnungsnrNorm($r->nummer === null ? null : self::k(mb_strtolower((string)preg_replace('/\s+/u', '', $r->nummer), 'UTF-8'), 200));
		$b->setBelegtyp(self::k($r->belegtyp, 10));
		$b->setRechnungsdatum(self::datum($r->datum));
		$b->setFaelligAm(self::datum($r->faellig));
		$b->setWaehrung(self::k($r->waehrung, 10));
		$b->setNetto(self::geld($r->summen['netto']));
		$b->setSteuer(self::geld($r->summen['steuer']));
		$b->setBrutto(self::geld($r->summen['brutto']));
		$b->setZahlbetrag(self::geld($r->summen['zahlbetrag']));
		$b->setKaeuferReferenz(self::k($r->kaeuferReferenz, 200));
		$b->setBestellnr(self::k($r->bestellnr, 200));
		$iban = $r->ersteIban();
		$b->setIban($iban === null ? null : self::k(Iban::normalisiere($iban), 60));
		$l = $this->lieferanten->zuordnen($a->getId(), $v['ust_id'], $v['steuernr'], $v['name']);
		if ($l !== null) {
			$b->setLieferantId($l->getId());
			// Sicherheit-6 Nr. 135: nur vergleichen; gemerkt wird die IBAN erst bei Freigabe oder „bezahlt“ (StatusService)
			$b->setIbanNeu($this->lieferanten->ibanNeu($l, $b->getIban(), $v['name']) ? 1 : 0);
		}
	}

	private function nichtErkannt(Ablage $a, File $datei, Folder $eingang, string $grund): void {
		try {
			$this->ordner->verschiebe($datei, $this->ordner->unterordner($eingang, [Ordner::NICHT_ERKANNT]));
		} catch (\Throwable $e) {
			$this->log->warning('E-Rechnung: Datei {id} nicht verschiebbar', ['id' => $datei->getId(), 'exception' => $e]);
		}
		$this->verlauf->schreibe($a->getId(), null, null, 'nicht_erkannt', null, null, 'Datei ' . $datei->getId() . ': ' . $grund);
	}

	private static function k(?string $s, int $max): ?string {
		return $s === null ? null : mb_substr($s, 0, $max, 'UTF-8');
	}

	private static function datum(?string $s): ?string {
		// nur echte Kalendertage: „2026-13-45“ landete sonst als Datum in Liste, Export und Ablageordner
		return $s !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $s : null;
	}

	private static function geld(?string $s): ?string {
		$w = Betrag::lies($s);
		// decimal(18,2): unrealistische Werte nicht speichern (die Anzeige liest die Datei selbst)
		return $w === null || abs($w) >= 10 ** 19 ? null : Betrag::zweiStellen(Betrag::runde2($w));
	}
}
