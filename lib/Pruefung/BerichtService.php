<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Bericht;
use OCA\ERechnung\Db\BerichtMapper;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Leser\KeineRechnung;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Lizenz\LizenzDienst;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\IAppConfig;

/**
 * Normprüfung einer Datei über den Prüfdienst und Ablage des Berichts. Plus „pruefdienst“ + Einschalten durch den Admin
 * werden hier serverseitig erzwungen; der Dienst prüft die Lizenz zusätzlich selbst.
 */
class BerichtService {
	public function __construct(
		private DienstClient $client,
		private RechnungsLeser $leser,
		private BerichtMapper $berichte,
		private BelegMapper $belege,
		private VerlaufService $verlauf,
		private Einstellungen $einstellungen,
		private Lizenz $lizenz,
		private ITimeFactory $zeit,
		private LizenzDienst $lizenzDienst,
		private IAppConfig $appConfig,
		private Zugang $zugang,
	) {
	}

	/** Prüfdienst vom Admin eingeschaltet (unabhängig von der Lizenz). */
	public function dienstAn(): bool {
		return $this->einstellungen->pruefdienstAn();
	}

	public function erlaubt(): bool {
		return $this->einstellungen->pruefdienstAn() && $this->zugang->erlaubt() && $this->zugang->avvGrund() === null;
	}

	/**
	 * SHA-256 des XML, das jetzt in der Datei steckt (bei PDF das eingebettete), für den Vergleich mit einem gespeicherten
	 * Bericht (Sicherheit-6 Nr. 134). Ist die Datei noch die eingegangene (sha256_datei), gilt sha256_xml des Belegs,
	 * ohne die PDF noch einmal zu zerlegen. Null, wenn die Datei zu groß oder nicht lesbar ist.
	 */
	public function aktuellerXmlHash(File $d, ?Beleg $b): ?string {
		try {
			if ($d->getSize() > Verarbeitung::MAX_DATEI) {
				return null;
			}
			$bytes = $d->getContent();
		} catch (\Throwable) {
			return null;
		}
		$xmlBeleg = $b?->getSha256Xml();
		if ($b !== null && $xmlBeleg !== null && hash_equals($b->getSha256Datei(), hash('sha256', $bytes))) {
			return $xmlBeleg;
		}
		try {
			$x = $this->leser->xmlAus($bytes);
		} catch (\Throwable) {
			return null;
		}
		return $x === null ? null : hash('sha256', $x['xml']);
	}

	/**
	 * @return array{status: 'ok', bericht: Bericht}|array{status: 'fehler', fehler: string, wiederholen: bool}
	 */
	public function pruefeDatei(File $datei, ?Beleg $beleg, ?string $uid): array {
		if (!$this->lizenz->hat('pruefdienst')) {
			return ['status' => 'fehler', 'fehler' => 'plus_noetig', 'wiederholen' => false];
		}
		if ($this->zugang->gesperrt()) {
			// Recht (RECHTSTEXTE-APPS.md, Restrisiko 2): im Test ohne Freigabe (J1) kein externer Prüfdienst, nur lokal
			if ($beleg !== null && $beleg->getPruefErgebnis() === 'wartet') {
				// sonst versucht der Prüfjob es immer wieder
				$this->vermerke($beleg, 'keine');
			}
			return ['status' => 'fehler', 'fehler' => Zugang::FEHLER_TEST, 'wiederholen' => false];
		}
		if (!$this->einstellungen->pruefdienstAn()) {
			return ['status' => 'fehler', 'fehler' => 'dienst_aus', 'wiederholen' => false];
		}
		$avv = $this->zugang->avvGrund();
		if ($avv !== null) {
			// AVV Prüfdienst: ohne laufenden Vertrag (bestätigte Adresse) nur lokal; der Prüfjob versucht es nicht weiter
			if ($beleg !== null && $beleg->getPruefErgebnis() === 'wartet') {
				$this->vermerke($beleg, 'keine');
			}
			return ['status' => 'fehler', 'fehler' => $avv, 'wiederholen' => false];
		}
		try {
			$x = $this->leser->xmlAus($datei->getContent());
		} catch (\Throwable) {
			$x = null;
		}
		if ($x === null) {
			return ['status' => 'fehler', 'fehler' => 'kein_xml', 'wiederholen' => false];
		}
		try {
			// Vor dem Senden selbst sicher lesen: nur, was wir als Rechnung erkennen, verlässt die Nextcloud
			$this->leser->lies($x['xml']);
		} catch (KeineRechnung $e) {
			return ['status' => 'fehler', 'fehler' => 'keine_rechnung', 'wiederholen' => false];
		}
		$r = $this->client->pruefe($x['xml']);
		if (!isset($r['bericht'])) {
			if (($r['fehler'] ?? '') === 'keine_pruefung') {
				$this->lizenzNachholen();
			}
			$wiederholen = $r['wiederholen'] ?? true;
			if ($beleg !== null) {
				$this->vermerke($beleg, $wiederholen ? 'dienst_fehler' : 'unbekannt');
			}
			return ['status' => 'fehler', 'fehler' => $r['fehler'] ?? 'unbekannt', 'wiederholen' => $wiederholen];
		}
		$b = $r['bericht'];
		$roh = $r['roh'] ?? '';
		$signatur = $r['signatur'] ?? '';
		$bericht = new Bericht();
		$bericht->setBelegId($beleg?->getId());
		$bericht->setFileId($datei->getId());
		$bericht->setQuelle('dienst');
		$ergebnis = isset($b['ergebnis']) && is_string($b['ergebnis']) ? $b['ergebnis'] : 'ungueltig';
		$bericht->setErgebnis($ergebnis);
		$bericht->setSzenario(isset($b['szenario']) && is_string($b['szenario']) ? mb_substr($b['szenario'], 0, 300) : null);
		$regelwerk = json_encode(['regelwerk' => $b['regelwerk'] ?? null, 'hinweis' => $b['hinweis_regelwerk'] ?? null, 'zaehlung' => $b['zaehlung'] ?? null, 'geprueft_am' => $b['geprueft_am'] ?? null]);
		$bericht->setRegelwerk($regelwerk === false ? null : $regelwerk);
		$meldungen = json_encode(self::meldungen($b['meldungen'] ?? []));
		$bericht->setMeldungen($meldungen === false ? '[]' : $meldungen);
		$bericht->setXmlSha256(isset($b['xml_sha256']) && is_string($b['xml_sha256']) ? $b['xml_sha256'] : '');
		// Bericht samt Signatur aufheben, damit er später unabhängig geprüft werden kann
		$bericht->setSignatur($signatur . "\n" . base64_encode($roh));
		$bericht->setUid($uid);
		$bericht->setErstellt($this->zeit->getTime());
		$bericht = $this->berichte->insert($bericht);
		if ($beleg !== null) {
			$this->vermerke($beleg, match ($ergebnis) {
				'gueltig' => 'ok',
				'gueltig_mit_hinweisen' => 'hinweise',
				default => 'fehler',
			});
			$this->verlauf->schreibe($beleg->getAblageId(), $beleg->getId(), $uid, 'pruefung', null, $ergebnis);
		}
		return ['status' => 'ok', 'bericht' => $bericht];
	}

	/**
	 * Der Prüfdienst lehnt ab, weil diese Nextcloud seit 48 h nicht beim Lizenzserver war: die fällige Prüfung jetzt
	 * nachholen (höchstens alle 10 Minuten), damit der nächste Versuch klappt. Fehler hier sind egal.
	 */
	private function lizenzNachholen(): void {
		$jetzt = $this->zeit->getTime();
		if ($jetzt - $this->appConfig->getValueInt('erechnung', 'pruef_lizenz_nachholen', 0) < 600) {
			return;
		}
		$this->appConfig->setValueInt('erechnung', 'pruef_lizenz_nachholen', $jetzt);
		try {
			$this->lizenzDienst->pruefen();
		} catch (\Throwable) {
		}
	}

	private function vermerke(Beleg $b, string $ergebnis): void {
		$b->setPruefErgebnis($ergebnis);
		$b->setPruefZeit($this->zeit->getTime());
		$b->setPruefVersuche($b->getPruefVersuche() + 1);
		$b->setGeaendert($this->zeit->getTime());
		$this->belege->update($b);
	}

	/**
	 * Meldungen auf bekannte Felder und Längen begrenzen.
	 *
	 * @return list<array{id: string, stufe: string, klasse: string, ort: ?string, text: string}>
	 */
	public static function meldungen(mixed $roh): array {
		if (!is_array($roh)) {
			return [];
		}
		$aus = [];
		foreach (array_slice($roh, 0, 500) as $m) {
			if (!is_array($m)) {
				continue;
			}
			$aus[] = [
				'id' => mb_substr((string)($m['id'] ?? ''), 0, 100),
				'stufe' => in_array($m['stufe'] ?? '', ['fehler', 'warnung', 'hinweis'], true) ? (string)$m['stufe'] : 'hinweis',
				'klasse' => ($m['klasse'] ?? '') === 'format' ? 'format' : 'geschaeftsregel',
				'ort' => isset($m['ort']) && is_string($m['ort']) ? mb_substr($m['ort'], 0, 1000) : null,
				'text' => mb_substr((string)($m['text'] ?? ''), 0, 2000),
			];
		}
		return $aus;
	}
}
