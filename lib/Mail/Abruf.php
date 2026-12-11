<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Mail;
use OCA\ERechnung\Db\MailMapper;
use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Eingang\Ablagepfad;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbFehler;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotFoundException;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Mail-Abruf eines Postfachs (Plus „mail“): neue Mails seit der letzten UID holen (höchstens MAX_MAILS je Lauf,
 * je Mail höchstens MAX_GROESSE), Anhänge .xml/.pdf in den Eingang der Ablage legen und verarbeiten, Mail danach
 * verschieben oder als gelesen + $ERechnung markieren. Mails ohne passenden Anhang, zu große und doppelte Mails
 * bleiben unberührt. Gelöscht wird nie etwas.
 *
 * Status in erechnung_mail: verarbeitet, ohne_anhang, zu_gross, fehler (wiederholbar, Sicherheit-6 Nr. 133).
 */
class Abruf {
	public const MAX_MAILS = 50;
	/** Merker-Stati (Sicherheit-3 Nr. 71, Sicherheit-4 Nr. 100b) */
	public const IN_ARBEIT = 'in_arbeit';
	public const IN_ARBEIT_2 = 'in_arbeit_2';
	public const ABGEBROCHEN = 'abgebrochen';
	/** Mail gelesen, aber nicht übernommen (z. B. Speicher voll); bleibt unberührt im Postfach (Sicherheit-6 Nr. 133) */
	public const FEHLER = 'fehler';
	public const MAX_GROESSE = 30 * 1024 * 1024;
	/** Nach so vielen Fehlern in Folge bekommen die Admins eine Benachrichtigung (einmal). */
	public const FEHLER_MELDEN = 3;

	public function __construct(
		private PostfachMapper $postfaecher,
		private MailMapper $mails,
		private AblageMapper $ablagen,
		private Verarbeitung $verarbeitung,
		private Ordner $ordner,
		private Fabrik $fabrik,
		private ILockingProvider $sperren,
		private Lizenz $lizenz,
		private Melder $melder,
		private VerlaufService $verlauf,
		private ITimeFactory $zeit,
		private LoggerInterface $log,
		private IUserManager $nutzer,
		private Einstellungen $einstellungen,
	) {
	}

	/** Alle aktiven Postfächer nacheinander (Hintergrundjob). */
	public function alle(): void {
		if (!$this->lizenz->hat('mail')) {
			return;
		}
		foreach ($this->postfaecher->alle() as $pf) {
			if ($pf->getAktiv() !== 1) {
				continue;
			}
			try {
				$this->lauf($pf);
			} catch (MailFehler) {
				// steht am Postfach (letzter_fehler, fehler_zaehler)
			} catch (\Throwable $e) {
				$this->log->error('E-Rechnung: Mail-Abruf für Postfach {id} abgebrochen', ['id' => $pf->getId(), 'exception' => $e]);
			}
		}
	}

	/**
	 * Ein Lauf für ein Postfach. Rückgabe: Zahl neu erfasster Mails (ohne Doppelte).
	 *
	 * @throws MailFehler
	 */
	public function lauf(Postfach $pf): int {
		if (!$this->lizenz->hat('mail')) {
			return 0;
		}
		$schluessel = self::sperrSchluessel($pf);
		try {
			$this->sperren->acquireLock($schluessel, ILockingProvider::LOCK_EXCLUSIVE, 'E-Rechnung Postfach ' . $pf->getId());
		} catch (LockedException) {
			throw new MailFehler('laeuft');
		}
		try {
			// frisch laden: ein Lauf, der gerade fertig wurde, hat letzte_uid weitergezählt
			$pf = $this->postfaecher->finde($pf->getId()) ?? $pf;
			$vorher = $pf->getFehlerZaehler();
			try {
				$neu = $this->abrufen($pf);
			} catch (MailFehler $e) {
				$this->fehlschlag($pf, $e->fehler);
				throw $e;
			}
			$pf->setLetzterAbruf($this->zeit->getTime());
			$pf->setFehlerZaehler(0);
			$pf->setLetzterFehler(null);
			$this->postfaecher->update($pf);
			if ($vorher >= self::FEHLER_MELDEN) {
				$this->melder->entferne('postfach', (string)$pf->getId(), 'abruf_fehler');
			}
			return $neu;
		} finally {
			$this->sperren->releaseLock($schluessel, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	private function fehlschlag(Postfach $pf, string $code): void {
		$pf->setFehlerZaehler($pf->getFehlerZaehler() + 1);
		$pf->setLetzterFehler($code);
		$this->postfaecher->update($pf);
		$this->log->info('E-Rechnung: Mail-Abruf Postfach {id}: {code}', ['id' => $pf->getId(), 'code' => $code]);
		if ($pf->getFehlerZaehler() === self::FEHLER_MELDEN) {
			$this->melder->anAdmins('abruf_fehler', ['postfach' => $pf->getId(), 'fehler' => $code], 'postfach', (string)$pf->getId());
		}
	}

	/** @throws MailFehler */
	private function abrufen(Postfach $pf): int {
		$a = $this->ablagen->finde($pf->getAblageId());
		if ($a === null) {
			// Ablage gelöscht: Postfach ruht (kein Abruf alle 5 Minuten ins Leere)
			$pf->setAktiv(0);
			throw new MailFehler('ablage_fehlt');
		}
		if (!$this->nutzer->userExists($a->getBesitzerUid())) {
			// Besitzer gelöscht (vor dem Listener aus Sicherheit-2 Nr. 41): Postfach ruht, Passwort weg
			$pf->setAktiv(0);
			$pf->setPasswortEnc(null);
			throw new MailFehler('besitzer_fehlt');
		}
		try {
			// Ohne Eingangsordner keine Mail anfassen (sonst stünden alle auf „fehler“)
			$this->ordner->eingang($a);
		} catch (NotFoundException) {
			throw new MailFehler('ablage_fehlt');
		}
		$z = $this->fabrik->oeffne($pf);
		try {
			$uidvalidity = $z->waehle($pf->getOrdner());
			if ($pf->getUidvalidity() !== $uidvalidity) {
				// Ordner neu aufgebaut: UIDs gelten nicht mehr → von vorn, Doppelte fängt der Message-ID-Hash ab
				$alteGueltigkeit = $pf->getUidvalidity();
				$pf->setUidvalidity($uidvalidity);
				$pf->setLetzteUid(0);
				$this->postfaecher->update($pf);
				// Merker gehören zu den alten UIDs (Sicherheit-5 Nr. 123): Sonst zählten sie weiter als „abgebrochen“
				// und „Erneut versuchen“ setzte die letzte UID nach alten Nummern zurück. Nicht verarbeitete Mails
				// (Sicherheit-6 Nr. 133) kommen beim Neubeginn ohnehin wieder; ihr Eintrag hielte sie sonst für doppelt.
				if ($alteGueltigkeit !== null && $this->mails->loescheMerker($pf->getId(), [self::IN_ARBEIT, self::IN_ARBEIT_2, self::ABGEBROCHEN, self::FEHLER]) > 0) {
					$this->melder->entferne('postfach', (string)$pf->getId(), 'mail_abgebrochen');
					$this->melder->entferne('postfach', (string)$pf->getId(), 'mail_fehler');
				}
			}
			$uids = array_slice($z->uidsAb($pf->getLetzteUid() + 1), 0, self::MAX_MAILS);
			$groessen = $z->groessen($uids);
			$neu = 0;
			$grenze = $this->einstellungen->mailTagesgrenze();
			$verbrauch = $this->einstellungen->mailVerbrauch($pf->getId(), gmdate('Y-m-d', $this->zeit->getTime()));
			foreach ($uids as $uid) {
				$bytes = isset($groessen[$uid]) && $groessen[$uid] <= self::MAX_GROESSE ? $groessen[$uid] : 0;
				if (self::grenzeErreicht($grenze, $verbrauch, $bytes)) {
					// Sicherheit-6 Nr. 133: Rest bleibt im Postfach (letzte UID bleibt davor) und kommt am nächsten Tag
					$this->grenzeMelden($a, $pf, $grenze, $verbrauch);
					break;
				}
				if (isset($groessen[$uid]) && $this->eineMail($a, $pf, $z, $uid, $groessen[$uid])) {
					$neu++;
				}
				$verbrauch['anzahl']++;
				$verbrauch['bytes'] += $bytes;
				$this->einstellungen->mailVerbrauchSetzen($pf->getId(), $verbrauch);
				$pf->setLetzteUid($uid);
				$this->postfaecher->update($pf);
			}
			return $neu;
		} finally {
			$z->abmelden();
		}
	}

	/**
	 * Tagesgrenze erreicht? Die erste Mail des Tages geht immer (auch wenn sie allein über der MB-Grenze liegt).
	 *
	 * @param array{anzahl: int, mb: int} $grenze
	 * @param array{tag: string, anzahl: int, bytes: int, gemeldet: bool} $verbrauch
	 */
	public static function grenzeErreicht(array $grenze, array $verbrauch, int $bytes): bool {
		if ($verbrauch['anzahl'] === 0) {
			return false;
		}
		return ($grenze['anzahl'] > 0 && $verbrauch['anzahl'] >= $grenze['anzahl'])
			|| ($grenze['mb'] > 0 && $verbrauch['bytes'] + $bytes > $grenze['mb'] * 1048576);
	}

	/**
	 * Einmal am Tag je Postfach: Verlauf und Admins.
	 *
	 * @param array{anzahl: int, mb: int} $grenze
	 * @param array{tag: string, anzahl: int, bytes: int, gemeldet: bool} $verbrauch
	 */
	private function grenzeMelden(Ablage $a, Postfach $pf, array $grenze, array &$verbrauch): void {
		if ($verbrauch['gemeldet']) {
			return;
		}
		$verbrauch['gemeldet'] = true;
		$this->einstellungen->mailVerbrauchSetzen($pf->getId(), $verbrauch);
		$this->log->warning('E-Rechnung: Tagesgrenze von Postfach {id} erreicht ({anzahl} Mails, {mb} MB)', ['id' => $pf->getId(), 'anzahl' => $verbrauch['anzahl'], 'mb' => intdiv($verbrauch['bytes'], 1048576)]);
		$this->verlauf->schreibe($a->getId(), null, null, 'mail_hinweis', null, null,
			sprintf('Postfach %d: Tagesgrenze erreicht (%d Mails, %d MB; Grenze %d Mails, %d MB). Weitere Mails bleiben im Postfach und werden ab dem nächsten Tag (UTC) abgerufen.',
				$pf->getId(), $verbrauch['anzahl'], intdiv($verbrauch['bytes'], 1048576), $grenze['anzahl'], $grenze['mb']));
		$this->melder->anAdmins('mail_tagesgrenze', ['postfach' => $pf->getId(), 'anzahl' => $grenze['anzahl'], 'mb' => $grenze['mb']], 'postfach', (string)$pf->getId());
	}

	/**
	 * @return bool neu erfasst (false: doppelt, verschwunden oder übersprungen)
	 * @throws MailFehler bei Verbindungsfehlern (Lauf bricht ab, die Mail kommt im nächsten Lauf wieder)
	 */
	private function eineMail(Ablage $a, Postfach $pf, PostfachZugriff $z, int $uid, int $groesse): bool {
		// Merker vor jeder Arbeit an der Mail, auch für zu große (Sicherheit-3 Nr. 71, Sicherheit-4 Nr. 100b).
		// Stirbt der Lauf an dieser Mail (Speicher, Zeitlimit, Neustart), findet der nächste Lauf den Merker:
		// - beim ersten Mal: noch ein Versuch (der Abbruch kann auch am Server gelegen haben)
		// - beim zweiten Mal: Mail überspringen, Admins benachrichtigen. „Erneut versuchen“ am Postfach holt sie zurück.
		$merkerHash = self::hash(null, 'arbeit:' . (string)$pf->getUidvalidity() . ':' . $uid);
		$merker = $this->mails->mitHash($pf->getId(), $merkerHash);
		if ($merker !== null) {
			if ($merker->getStatus() === self::IN_ARBEIT) {
				$merker->setStatus(self::IN_ARBEIT_2);
				$this->mails->update($merker);
				$this->log->warning('E-Rechnung: Mail UID {uid} aus Postfach {id} brach den letzten Abruf ab, zweiter Versuch', ['uid' => $uid, 'id' => $pf->getId()]);
			} elseif ($merker->getStatus() === self::IN_ARBEIT_2) {
				// eine Benachrichtigung je Postfach, nicht je Mail (Sicherheit-5 Nr. 123): Die Zahl steht am Postfach
				$schonGemeldet = $this->mails->mitStatus($pf->getId(), self::ABGEBROCHEN, 1) !== [];
				$merker->setStatus(self::ABGEBROCHEN);
				$this->mails->update($merker);
				$this->log->error('E-Rechnung: Mail UID {uid} aus Postfach {id} brach zwei Abrufe ab und wird übersprungen', ['uid' => $uid, 'id' => $pf->getId()]);
				$this->verlauf->schreibe($a->getId(), null, null, 'mail_hinweis', null, null,
					sprintf('Mail UID %d: Verarbeitung brach zweimal ab. Die Mail bleibt unberührt im Postfach; „Erneut versuchen“ am Postfach holt sie noch einmal.', $uid));
				if (!$schonGemeldet) {
					$this->melder->anAdmins('mail_abgebrochen', ['postfach' => $pf->getId(), 'uid' => $uid], 'postfach', (string)$pf->getId());
				}
				return false;
			} else {
				return false;
			}
		} else {
			$merker = $this->eintragen($pf, $merkerHash, $uid, new Nachricht(null, null, null, null, [], 0, 0), self::IN_ARBEIT);
		}
		try {
			if ($groesse > self::MAX_GROESSE) {
				$k = Mime::zerlege($z->kopf($uid));
				$neu = $this->eintragen($pf, self::hash($k->messageId, 'gross:' . (string)$pf->getUidvalidity() . ':' . $uid), $uid, $k, 'zu_gross') !== null;
			} else {
				$roh = $z->holen($uid, self::MAX_GROESSE);
				$neu = $roh !== null && $this->verarbeiteMail($a, $pf, $z, $uid, $roh);
			}
		} catch (\Throwable $e) {
			// normaler Fehler (Verbindung): kein Giftverdacht, die Mail kommt im nächsten Lauf wieder
			$this->merkerWeg($merker);
			throw $e;
		}
		$this->merkerWeg($merker);
		return $neu;
	}

	/**
	 * Übersprungene Mails eines Postfachs noch einmal versuchen (Sicherheit-4 Nr. 100b): Merker „abgebrochen“
	 * löschen und die letzte UID davor setzen. Schon erfasste Mails dazwischen erkennt der Abruf als doppelt.
	 * Ebenso Mails mit Status „fehler“ (Sicherheit-6 Nr. 133, z. B. Speicher voll): Ihr Eintrag wird gelöscht, damit der
	 * Abruf sie nicht mehr für doppelt hält. Anhänge, die vor dem Fehler schon abgelegt waren, landen dann in „Doppelt“.
	 *
	 * Läuft unter derselben Sperre wie lauf() (Sicherheit-5 Nr. 114c): Ein gleichzeitiger Abruf schriebe sonst seine
	 * letzte UID darüber, die Mail käme nie wieder und stünde nirgends mehr. Läuft gerade einer: MailFehler „laeuft“.
	 *
	 * @return int Anzahl Mails, die wieder versucht werden
	 * @throws MailFehler
	 */
	public function erneutVersuchen(Postfach $pf): int {
		$schluessel = self::sperrSchluessel($pf);
		try {
			$this->sperren->acquireLock($schluessel, ILockingProvider::LOCK_EXCLUSIVE, 'E-Rechnung Postfach ' . $pf->getId());
		} catch (LockedException) {
			throw new MailFehler('laeuft');
		}
		try {
			$pf = $this->postfaecher->finde($pf->getId()) ?? $pf;
			$liste = array_merge($this->mails->mitStatus($pf->getId(), self::ABGEBROCHEN), $this->mails->mitStatus($pf->getId(), self::FEHLER));
			if ($liste === []) {
				return 0;
			}
			$kleinste = min(array_map(static fn (Mail $m): int => $m->getUid(), $liste));
			foreach ($liste as $m) {
				$this->mails->delete($m);
			}
			if ($pf->getLetzteUid() >= $kleinste) {
				$pf->setLetzteUid(max(0, $kleinste - 1));
				$this->postfaecher->update($pf);
			}
			$this->melder->entferne('postfach', (string)$pf->getId(), 'mail_abgebrochen');
			$this->melder->entferne('postfach', (string)$pf->getId(), 'mail_fehler');
			return count($liste);
		} finally {
			$this->sperren->releaseLock($schluessel, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	private static function sperrSchluessel(Postfach $pf): string {
		return 'erechnung/postfach/' . $pf->getId();
	}

	/**
	 * Was an einer Mail nicht übernommen wurde, mit der richtigen Ursache (Sicherheit-5 Nr. 123: früher hieß ein
	 * aufgebrauchtes Entpack-Budget „Anhänge über der Grenze von 20“).
	 */
	public static function hinweis(Nachricht $n): ?string {
		$teile = [];
		if ($n->zip > 0) {
			$teile[] = sprintf('%d ZIP-Anhang/-Anhänge nicht entpackt', $n->zip);
		}
		if ($n->zuViele > 0) {
			$teile[] = sprintf('%d Anhänge über der Grenze von %d Anhängen', $n->zuViele, Mime::MAX_ANHAENGE);
		}
		if ($n->nichtGelesen > 0) {
			$teile[] = sprintf('%d Teile nicht gelesen (Grenze für Größe nach dem Entpacken %d MB, Verschachtelung, Teilezahl oder Zeit)', $n->nichtGelesen, intdiv(Mime::MAX_DEKODIERT, 1048576));
		}
		return $teile === [] ? null : implode(', ', $teile);
	}

	/** Grobe Ursache für den Verlauf (keine Fehlertexte von außen). */
	private static function fehlerArt(\Throwable $e): string {
		return $e instanceof NotEnoughSpaceException ? 'Speicher voll' : 'Fehler beim Ablegen, etwa Speicher voll oder fehlende Schreibrechte';
	}

	private function merkerWeg(?Mail $merker): void {
		if ($merker !== null) {
			$this->mails->delete($merker);
		}
	}

	/**
	 * @return bool neu erfasst (false: doppelt)
	 * @throws MailFehler bei Verbindungsfehlern
	 */
	private function verarbeiteMail(Ablage $a, Postfach $pf, PostfachZugriff $z, int $uid, string $roh): bool {
		$n = Mime::zerlege($roh);
		// Doppelt nur bei gleicher Message-ID UND gleichen Anhängen (Sicherheit-2 Nr. 44): Wer die Message-ID einer
		// erwarteten Rechnungsmail kennt und vorher eine eigene Mail damit schickt, lässt die echte nicht mehr verschwinden.
		$hash = self::hash($n->messageId, 'roh:' . hash('sha256', $roh), self::inhalt($n));
		$m = $this->mails->mitHash($pf->getId(), $hash);
		if ($m !== null && $m->getStatus() !== 'neu') {
			// doppelt (gleiche Message-ID schon erfasst): unberührt lassen
			return false;
		}
		// Status „neu“ übrig = ein früherer Lauf brach mitten in dieser Mail ab → noch einmal
		$m ??= $this->eintragen($pf, $hash, $uid, $n, $n->anhaenge === [] ? 'ohne_anhang' : 'neu');
		if ($m === null) {
			return false;
		}
		$hinweis = self::hinweis($n);
		if ($hinweis !== null) {
			$this->verlauf->schreibe($a->getId(), null, null, 'mail_hinweis', null, null, sprintf('Mail %d: %s', $m->getId(), $hinweis));
		}
		if ($n->anhaenge === []) {
			return true;
		}
		try {
			if ($pf->getEmlAblegen() === 1) {
				$m->setEmlFileId($this->emlAblegen($a, $n, $roh));
			}
			foreach ($n->anhaenge as $anhang) {
				$this->verarbeitung->ablegenUndVerarbeiten($a, $anhang->name, $anhang->bytes, 'mail', $m->getId(), null);
			}
			$m->setAnhaenge(count($n->anhaenge));
			$m->setStatus('verarbeitet');
			$this->mails->update($m);
		} catch (\Throwable $e) {
			// Mail bleibt unberührt im Postfach; der Eintrag verhindert eine Endlosschleife. Sicherheit-6 Nr. 133: nicht
			// mehr still – gezählt (Postfach-Liste), gemeldet (einmal je Postfach) und über „Erneut versuchen“ wiederholbar.
			$this->log->warning('E-Rechnung: Mail {mail} aus Postfach {id} nicht verarbeitet', ['mail' => $m->getId(), 'id' => $pf->getId(), 'exception' => $e]);
			$schonGemeldet = $this->mails->mitStatus($pf->getId(), self::FEHLER, 1) !== [];
			$m->setStatus(self::FEHLER);
			$this->mails->update($m);
			$this->verlauf->schreibe($a->getId(), null, null, 'mail_hinweis', null, null,
				sprintf('Mail UID %d: nicht verarbeitet (%s). Die Mail bleibt unberührt im Postfach; „Erneut versuchen“ am Postfach holt sie noch einmal.', $uid, self::fehlerArt($e)));
			if (!$schonGemeldet) {
				$this->melder->anAdmins('mail_fehler', ['postfach' => $pf->getId(), 'uid' => $uid], 'postfach', (string)$pf->getId());
			}
			return true;
		}
		$this->nachAbruf($pf, $z, $uid);
		return true;
	}

	/** @throws MailFehler */
	private function nachAbruf(Postfach $pf, PostfachZugriff $z, int $uid): void {
		$ziel = (string)$pf->getZielOrdner();
		if ($pf->getNachAbruf() === 'verschieben' && $ziel !== '' && $z->kannVerschieben()) {
			try {
				$z->verschieben($uid, $ziel);
				return;
			} catch (MailFehler $e) {
				if ($e->fehler !== 'ordner_fehlt') {
					throw $e;
				}
				$this->log->warning('E-Rechnung: Zielordner von Postfach {id} fehlt, Mail nur markiert', ['id' => $pf->getId()]);
			}
		}
		$z->markieren($uid);
	}

	private function eintragen(Postfach $pf, string $hash, int $uid, Nachricht $n, string $status): ?Mail {
		$m = new Mail();
		$m->setPostfachId($pf->getId());
		$m->setMsgidHash($hash);
		$m->setUid($uid);
		$m->setAbsender($n->absender);
		$m->setBetreff($n->betreff);
		$m->setDatum($n->datum);
		$m->setAnhaenge(0);
		$m->setStatus($status);
		$m->setErstellt($this->zeit->getTime());
		try {
			return $this->mails->insert($m);
		} catch (DbFehler $e) {
			if ($e->getReason() === DbFehler::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return null;
			}
			throw $e;
		}
	}

	/** .eml in „Eingang/_Mail“ (Unterordner: wird nicht selbst als Rechnung verarbeitet). Rückgabe: Datei-ID. */
	private function emlAblegen(Ablage $a, Nachricht $n, string $roh): int {
		$ordner = $this->ordner->unterordner($this->ordner->eingang($a), [Ordner::MAIL]);
		$betreff = Ablagepfad::bereinige(mb_substr((string)$n->betreff, 0, 60, 'UTF-8'));
		$name = gmdate('Y-m-d', $n->datum ?? $this->zeit->getTime()) . ($betreff === '' ? '' : '_' . $betreff) . '.eml';
		return $ordner->newFile($this->ordner->freierName($ordner, $name), $roh)->getId();
	}

	/** Schlüssel gegen Doppelte: Hash der Message-ID, ohne Message-ID ein Ersatz (Inhalt bzw. Ort). */
	/**
	 * Schlüssel gegen Doppelte: Message-ID (mit Prüfsumme der Anhänge, wenn bekannt), ohne Message-ID der Ersatzwert.
	 */
	public static function hash(?string $messageId, string $ersatz, string $inhalt = ''): string {
		if ($messageId === null) {
			return hash('sha256', 'ohne:' . $ersatz);
		}
		return hash('sha256', 'mid:' . $messageId . ($inhalt !== '' ? "\ninhalt:" . $inhalt : ''));
	}

	/** Prüfsumme über die Inhalte der Anhänge (Namen zählen nicht, Reihenfolge auch nicht); '' ohne Anhang. */
	public static function inhalt(Nachricht $n): string {
		$h = array_map(static fn (Anhang $a): string => hash('sha256', $a->bytes), $n->anhaenge);
		sort($h);
		return $h === [] ? '' : hash('sha256', implode(',', $h));
	}
}
