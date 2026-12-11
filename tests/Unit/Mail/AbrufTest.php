<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Mail\Abruf;
use OCA\ERechnung\Mail\Fabrik;
use OCA\ERechnung\Mail\MailFehler;
use PHPUnit\Framework\TestCase;

/** Abruf-Ablauf gegen ein Postfach im Speicher (FakePostfach). */
class AbrufTest extends TestCase {
	use AbrufAufbau;

	private FakePostfach $box;
	private ?string $verbindungsFehler = null;

	protected function setUp(): void {
		parent::setUp();
		$this->box = new FakePostfach();
		$this->pf = $this->postfach();
	}

	private function lauf(): int {
		$fabrik = $this->createMock(Fabrik::class);
		$fabrik->method('oeffne')->willReturnCallback(function (Postfach $pf): FakePostfach {
			if ($this->verbindungsFehler !== null) {
				throw new MailFehler($this->verbindungsFehler);
			}
			return $this->box;
		});
		return $this->abruf($fabrik)->lauf($this->pf);
	}

	public function testRechnungenAblegenUndMarkieren(): void {
		$xml = $this->box->neu(TestMail::mit([TestMail::xml()], '<a@x>'));
		$beide = $this->box->neu(TestMail::mit([TestMail::pdf('R-2.pdf'), TestMail::xml('R-2.xml')], '<b@x>'));
		$ohne = $this->box->neu(TestMail::ohneAnhang('<c@x>'));
		$zip = $this->box->neu(TestMail::mit([TestMail::zip()], '<d@x>'));

		$this->assertSame(4, $this->lauf());
		$this->assertSame(['rechnung.xml', 'R-2.pdf', 'R-2.xml'], array_column($this->abgelegt, 0));
		$this->assertSame([1, 2, 2], array_column($this->abgelegt, 2));
		$this->assertSame(['ohne_anhang' => 2, 'verarbeitet' => 2], $this->stati());
		$this->assertSame([$xml, $beide], array_keys($this->box->flags));
		$this->assertArrayNotHasKey($ohne, $this->box->flags);
		$this->assertArrayNotHasKey($zip, $this->box->flags);
		$this->assertSame('mail_hinweis', $this->verlaufEintraege[0][0]);
		$this->assertStringContainsString('1 ZIP', (string)$this->verlaufEintraege[0][1]);
		$this->assertSame(4, $this->pf->getLetzteUid());
		$this->assertSame(100, $this->pf->getUidvalidity());
		$this->assertSame(1765400000, $this->pf->getLetzterAbruf());
		$this->assertSame(1, $this->box->abgemeldet);
		$this->assertSame(2, $this->mailZeilen[2]->getAnhaenge());
		$this->assertSame('Rechnung R-1', $this->mailZeilen[1]->getBetreff());

		// zweiter Lauf: nichts Neues, nichts doppelt
		$this->assertSame(0, $this->lauf());
		$this->assertCount(3, $this->abgelegt);
	}

	public function testVerschiebenUndEml(): void {
		$this->pf = $this->postfach(['nachAbruf' => 'verschieben', 'zielOrdner' => 'Erledigt', 'emlAblegen' => 1]);
		$uid = $this->box->neu($roh = TestMail::mit([TestMail::xml()], '<a@x>'));
		$this->lauf();
		$this->assertSame([$uid => 'Erledigt'], $this->box->verschoben);
		$this->assertSame([], $this->box->flags);
		$this->assertSame([['2026-12-09_Rechnung R-1.eml', $roh]], $this->emls);
		$this->assertSame(901, $this->mailZeilen[1]->getEmlFileId());
	}

	public function testOhneMoveNurMarkieren(): void {
		$this->pf = $this->postfach(['nachAbruf' => 'verschieben', 'zielOrdner' => 'Erledigt']);
		$this->box->move = false;
		$uid = $this->box->neu(TestMail::mit([TestMail::xml()]));
		$this->lauf();
		$this->assertSame([], $this->box->verschoben);
		$this->assertSame(['\\Seen', '$ERechnung'], $this->box->flags[$uid]);
	}

	public function testZielordnerFehltDannMarkieren(): void {
		$this->pf = $this->postfach(['nachAbruf' => 'verschieben', 'zielOrdner' => 'Weg']);
		$uid = $this->box->neu(TestMail::mit([TestMail::xml()]));
		$this->lauf();
		$this->assertSame([], $this->box->verschoben);
		$this->assertArrayHasKey($uid, $this->box->flags);
	}

	public function testZuGrossWirdNichtGeholt(): void {
		$uid = $this->box->neu(TestMail::mit([TestMail::xml()], '<gross@x>'), 40 * 1024 * 1024);
		$this->assertSame(1, $this->lauf());
		$this->assertSame([], $this->box->geholt);
		$this->assertSame(['zu_gross' => 1], $this->stati());
		$this->assertSame(Abruf::hash('gross@x', ''), $this->mailZeilen[1]->getMsgidHash());
		$this->assertArrayNotHasKey($uid, $this->box->flags);
		$this->assertSame([], $this->abgelegt);
	}

	public function testDoppelteMessageIdBleibtUnberuehrt(): void {
		$this->box->neu(TestMail::mit([TestMail::xml()], '<gleich@x>'));
		$zweite = $this->box->neu(TestMail::mit([TestMail::xml('anders.xml')], '<gleich@x>'));
		$this->assertSame(1, $this->lauf());
		$this->assertCount(1, $this->abgelegt);
		$this->assertArrayNotHasKey($zweite, $this->box->flags);
		$this->assertSame(2, $this->pf->getLetzteUid());
	}

	/**
	 * Sicherheit-2 Nr. 44: Ein Angreifer schickt vorab eine Mail mit der Message-ID der erwarteten Rechnungsmail.
	 * Früher wurde die echte Mail danach als doppelt übersprungen. Jetzt zählt auch der Inhalt der Anhänge.
	 */
	public function testFremdeMailMitGleicherMessageIdVerdraengtDieEchteNicht(): void {
		$this->box->neu(TestMail::mit([TestMail::pdf('koeder.pdf')], '<rechnung-4711@lieferant.example>'));
		$echt = $this->box->neu(TestMail::mit([TestMail::xml('R-4711.xml')], '<rechnung-4711@lieferant.example>'));
		$this->assertSame(2, $this->lauf());
		$this->assertSame(['koeder.pdf', 'R-4711.xml'], array_column($this->abgelegt, 0));
		$this->assertArrayHasKey($echt, $this->box->flags);
	}

	public function testOhneMessageIdZaehltDerInhalt(): void {
		$this->box->neu(TestMail::mit([TestMail::xml()], ''));
		$this->box->neu(TestMail::mit([TestMail::xml()], ''));
		$this->box->neu(TestMail::mit([TestMail::xml('b.xml')], ''));
		$this->assertSame(2, $this->lauf());
	}

	public function testUidvalidityWechselBeginntVonVornOhneDoppelte(): void {
		$this->box->neu(TestMail::mit([TestMail::xml()], '<a@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml()], '<b@x>'));
		$this->lauf();
		$this->assertCount(2, $this->abgelegt);
		// Ordner neu aufgebaut: gleiche Mails mit neuen UIDs und neuer UIDVALIDITY, dazu eine neue Mail
		$this->box = new FakePostfach();
		$this->box->uidvalidity = 200;
		$this->box->neu(TestMail::mit([TestMail::xml()], '<a@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml()], '<b@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml('neu.xml')], '<c@x>'));
		$this->assertSame(1, $this->lauf());
		$this->assertSame(['rechnung.xml', 'rechnung.xml', 'neu.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(200, $this->pf->getUidvalidity());
		$this->assertSame(3, $this->pf->getLetzteUid());
	}

	public function testHoechstensFuenfzigJeLauf(): void {
		for ($i = 1; $i <= 53; $i++) {
			$this->box->neu(TestMail::ohneAnhang('<m' . $i . '@x>'));
		}
		$this->assertSame(50, $this->lauf());
		$this->assertSame(50, $this->pf->getLetzteUid());
		$this->assertSame(3, $this->lauf());
	}

	public function testVerarbeitungsfehlerLaesstMailUnberuehrt(): void {
		$this->verarbeitungWirft = true;
		$uid = $this->box->neu(TestMail::mit([TestMail::xml()]));
		$this->assertSame(1, $this->lauf());
		$this->assertSame(['fehler' => 1], $this->stati());
		$this->assertArrayNotHasKey($uid, $this->box->flags);
		$this->assertSame(0, $this->pf->getFehlerZaehler());
	}

	/**
	 * Sicherheit-6 Nr. 133, Angriff: Ablage voll (Kontingent). Früher bekam die Mail still „fehler“, galt danach als
	 * erledigt und kam nie wieder. Jetzt: gezählt, einmal je Postfach gemeldet, über „Erneut versuchen“ wiederholbar.
	 */
	public function testNichtVerarbeiteteMailWirdGemeldetUndWiederholbar(): void {
		$this->verarbeitungWirft = true;
		$this->box->neu(TestMail::mit([TestMail::xml('a.xml')], '<a@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml('b.xml')], '<b@x>'));
		$this->assertSame(2, $this->lauf());
		$this->assertSame(['fehler' => 2], $this->stati());
		$this->assertSame([['mail_fehler', ['postfach' => 5, 'uid' => 1]]], $this->meldungen, 'eine Meldung je Postfach');
		$this->assertStringContainsString('nicht verarbeitet', (string)$this->verlaufEintraege[0][1]);
		$this->assertSame([], $this->box->flags, 'Mails bleiben unberührt');

		// zweiter Lauf ohne „Erneut versuchen“: nichts Neues (kein Endlosversuch)
		$this->verarbeitungWirft = false;
		$this->assertSame(0, $this->lauf());
		$this->assertSame([], $this->abgelegt);

		$this->assertSame(2, $this->abruf($this->createMock(Fabrik::class))->erneutVersuchen($this->pf));
		$this->assertSame(0, $this->pf->getLetzteUid());
		$this->assertContains('postfach:5:mail_fehler', $this->entfernt);
		$this->assertSame(2, $this->lauf());
		$this->assertSame(['a.xml', 'b.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(['verarbeitet' => 2], $this->stati());
	}

	/** Sicherheit-6 Nr. 133: Tagesgrenze je Postfach; der Rest bleibt im Postfach und kommt am nächsten Tag. */
	public function testTagesgrenzeHaeltRestImPostfach(): void {
		$this->tagesgrenze = ['anzahl' => 2, 'mb' => 0];
		for ($i = 0; $i < 4; $i++) {
			$this->box->neu(TestMail::mit([TestMail::xml('r' . $i . '.xml')], '<r' . $i . '@x>'));
		}
		$this->assertSame(2, $this->lauf());
		$this->assertSame(2, $this->pf->getLetzteUid(), 'Rest nicht übersprungen');
		$this->assertSame([['mail_tagesgrenze', ['postfach' => 5, 'anzahl' => 2, 'mb' => 0]]], $this->meldungen);
		$this->assertSame(0, $this->lauf(), 'am selben Tag nichts mehr');
		$this->assertCount(1, $this->meldungen, 'einmal am Tag gemeldet');
		// nächster Tag
		$this->verbrauch[5]['tag'] = '2000-01-01';
		$this->assertSame(2, $this->lauf());
		$this->assertSame(['r0.xml', 'r1.xml', 'r2.xml', 'r3.xml'], array_column($this->abgelegt, 0));
	}

	public function testTagesgrenzeNachMegabyte(): void {
		$this->assertFalse(Abruf::grenzeErreicht(['anzahl' => 0, 'mb' => 1], ['tag' => 'x', 'anzahl' => 0, 'bytes' => 0, 'gemeldet' => false], 5 * 1048576), 'erste Mail geht immer');
		$this->assertTrue(Abruf::grenzeErreicht(['anzahl' => 0, 'mb' => 1], ['tag' => 'x', 'anzahl' => 1, 'bytes' => 1000, 'gemeldet' => false], 1048576));
		$this->assertFalse(Abruf::grenzeErreicht(['anzahl' => 0, 'mb' => 0], ['tag' => 'x', 'anzahl' => 9999, 'bytes' => PHP_INT_MAX >> 1, 'gemeldet' => false], 1), '0 = ohne Grenze');
	}

	public function testAbgebrochenerLaufWirdWiederholt(): void {
		$this->box->neu(TestMail::mit([TestMail::xml()], '<a@x>'));
		$this->lauf();
		// Stand wie nach einem Absturz mitten in der Mail
		$this->mailZeilen[1]->setStatus('neu');
		$this->pf->setLetzteUid(0);
		$this->abgelegt = [];
		$this->lauf();
		$this->assertCount(1, $this->abgelegt);
		$this->assertSame(['verarbeitet' => 1], $this->stati());
	}

	/** Merker wie ihn ein abgestürzter Lauf hinterlässt (der Absturz selbst ist ein Fatal Error, nicht fangbar). */
	private function merker(int $uid, string $status, int $id = 999): void {
		$merker = new \OCA\ERechnung\Db\Mail();
		$merker->setPostfachId($this->pf->getId());
		$merker->setMsgidHash(Abruf::hash(null, 'arbeit:' . $this->box->uidvalidity . ':' . $uid));
		$merker->setUid($uid);
		$merker->setStatus($status);
		$merker->setId($id);
		$this->mailZeilen[$id] = $merker;
	}

	/**
	 * Sicherheit-5 Nr. 114c, Angriff: „Erneut versuchen“, während ein Abruf läuft. Der Abruf schriebe danach seine
	 * letzte UID darüber, die übersprungene Mail käme nie wieder. Jetzt: dieselbe Sperre, sonst „laeuft“ (409).
	 */
	public function testErneutVersuchenWartetAufLaufendenAbruf(): void {
		$gift = $this->box->neu(TestMail::mit([TestMail::xml('war-gift.xml')], '<gift@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml('echt.xml')], '<echt@x>'));
		$this->merker($gift, Abruf::IN_ARBEIT_2);
		$this->lauf();
		$this->gesperrt = true;
		try {
			$this->abruf($this->createMock(Fabrik::class))->erneutVersuchen($this->pf);
			$this->fail('erneut trotz laufendem Abruf');
		} catch (MailFehler $e) {
			$this->assertSame('laeuft', $e->fehler);
		}
		$this->assertSame(['abgebrochen' => 1, 'verarbeitet' => 1], $this->stati(), 'Merker bleibt, nichts verloren');
		$this->assertSame(2, $this->pf->getLetzteUid());
		$this->gesperrt = false;
		$this->assertSame(1, $this->abruf($this->createMock(Fabrik::class))->erneutVersuchen($this->pf));
		$this->assertSame(1, $this->lauf());
		$this->assertSame(['echt.xml', 'war-gift.xml'], array_column($this->abgelegt, 0));
	}

	/**
	 * Sicherheit-5 Nr. 123, Angriff: viele Giftmails auf einmal. Früher je Mail eine Benachrichtigung an jeden Admin,
	 * ohne Deckel. Jetzt eine je Postfach, bis „Erneut versuchen“ sie entfernt.
	 */
	public function testVieleGiftmailsEineBenachrichtigung(): void {
		$uids = [];
		for ($i = 0; $i < 5; $i++) {
			$uids[] = $this->box->neu(TestMail::mit([TestMail::xml('gift' . $i . '.xml')], '<gift' . $i . '@x>'));
		}
		foreach ($uids as $i => $uid) {
			$this->merker($uid, Abruf::IN_ARBEIT_2, 990 + $i);
		}
		$this->lauf();
		$this->assertSame(['abgebrochen' => 5], $this->stati());
		$this->assertCount(1, $this->meldungen, 'eine Benachrichtigung, nicht fünf');
		$this->assertSame('mail_abgebrochen', $this->meldungen[0][0]);
	}

	/**
	 * Sicherheit-5 Nr. 123, Angriff: Der Ordner wird neu aufgebaut (neue UIDVALIDITY). Alte Merker gehörten zu alten
	 * UIDs: „Erneut versuchen“ hätte die letzte UID nach alten Nummern zurückgesetzt, die Zahl blieb ewig stehen.
	 */
	public function testUidvalidityWechselRaeumtMerkerAuf(): void {
		$gift = $this->box->neu(TestMail::mit([TestMail::xml('gift.xml')], '<gift@x>'));
		$this->merker($gift, Abruf::IN_ARBEIT_2);
		$this->lauf();
		$this->assertSame(['abgebrochen' => 1], $this->stati());
		$this->box = new FakePostfach();
		$this->box->uidvalidity = 200;
		$this->box->neu(TestMail::mit([TestMail::xml('neu.xml')], '<neu@x>'));
		$this->entfernt = [];
		$this->assertSame(1, $this->lauf());
		$this->assertArrayNotHasKey('abgebrochen', $this->stati(), 'alte Merker weg');
		$this->assertSame(['postfach:5:mail_abgebrochen', 'postfach:5:mail_fehler'], $this->entfernt, 'Benachrichtigung weg');
		$this->assertSame(0, $this->abruf($this->createMock(Fabrik::class))->erneutVersuchen($this->pf));
		$this->assertSame(1, $this->pf->getLetzteUid());
	}

	/** Sicherheit-5 Nr. 123: Ein aufgebrauchtes Entpack-Budget heißt im Verlauf nicht mehr „Anhänge über der Grenze“. */
	public function testHinweisNenntDieRichtigeUrsache(): void {
		$n = new \OCA\ERechnung\Mail\Nachricht(null, null, null, null, [], 0, 0, 2);
		$text = (string)Abruf::hinweis($n);
		$this->assertStringContainsString('2 Teile nicht gelesen', $text);
		$this->assertStringNotContainsString('Anhänge über der Grenze', $text);
		$this->assertStringContainsString('3 Anhänge über der Grenze von 20', (string)Abruf::hinweis(new \OCA\ERechnung\Mail\Nachricht(null, null, null, null, [], 1, 3)));
		$this->assertNull(Abruf::hinweis(new \OCA\ERechnung\Mail\Nachricht(null, null, null, null, [], 0, 0)));
	}

	/**
	 * Sicherheit-4 Nr. 100b: Ein einzelner Abbruch (Zeitgrenze, Neustart) ist noch keine Giftmail. Die Mail wird ein
	 * zweites Mal versucht und kommt dann ganz normal an.
	 */
	public function testEinAbbruchIstNochKeineGiftmail(): void {
		$echt = $this->box->neu(TestMail::mit([TestMail::xml('echt.xml')], '<echt@x>'));
		$this->merker($echt, Abruf::IN_ARBEIT);
		$this->assertSame(1, $this->lauf());
		$this->assertSame(['echt.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(['verarbeitet' => 1], $this->stati(), 'Merker nach Erfolg weg');
		$this->assertSame([], $this->meldungen);
	}

	/** Sicherheit-3 Nr. 71 / Sicherheit-4 Nr. 100b: Erst nach dem zweiten Abbruch wird übersprungen, mit Meldung. */
	public function testGiftmailSchadetNurZweimal(): void {
		$gift = $this->box->neu(TestMail::mit([TestMail::xml('gift.xml')], '<gift@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml('echt.xml')], '<echt@x>'));
		$this->merker($gift, Abruf::IN_ARBEIT_2);

		$this->assertSame(1, $this->lauf());
		$this->assertSame(['echt.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(Abruf::ABGEBROCHEN, $this->mailZeilen[999]->getStatus());
		$this->assertArrayNotHasKey($gift, $this->box->flags, 'Giftmail bleibt unberührt im Postfach');
		$this->assertSame('mail_hinweis', $this->verlaufEintraege[0][0]);
		$this->assertSame([['mail_abgebrochen', ['postfach' => 5, 'uid' => $gift]]], $this->meldungen, 'Admins erfahren es');
		$this->assertSame(2, $this->pf->getLetzteUid());
		$this->assertSame(['abgebrochen' => 1, 'verarbeitet' => 1], $this->stati());
	}

	/** Sicherheit-4 Nr. 100b: „Erneut versuchen“ holt eine übersprungene Mail zurück, ohne Doppelte. */
	public function testErneutVersuchenHoltUebersprungeneMail(): void {
		$gift = $this->box->neu(TestMail::mit([TestMail::xml('war-gift.xml')], '<gift@x>'));
		$this->box->neu(TestMail::mit([TestMail::xml('echt.xml')], '<echt@x>'));
		$this->merker($gift, Abruf::IN_ARBEIT_2);
		$this->lauf();
		$this->assertSame(1, $this->abruf($this->createMock(Fabrik::class))->erneutVersuchen($this->pf));
		$this->assertSame(0, $this->pf->getLetzteUid());
		$this->assertSame(['postfach:5:mail_abgebrochen', 'postfach:5:mail_fehler'], $this->entfernt);
		$this->assertSame(1, $this->lauf());
		$this->assertSame(['echt.xml', 'war-gift.xml'], array_column($this->abgelegt, 0), 'die echte Mail nicht doppelt');
		$this->assertSame(['verarbeitet' => 2], $this->stati());
		$this->assertSame(0, $this->abruf($this->createMock(Fabrik::class))->erneutVersuchen($this->pf));
	}

	/** Sicherheit-4 Nr. 100c: Auch zu große Mails haben einen Merker; ein Absturz am Kopf blockiert das Postfach nicht. */
	public function testZuGrossMitMerker(): void {
		$gross = $this->box->neu(TestMail::mit([TestMail::xml()], '<gross@x>'), 40 * 1024 * 1024);
		$this->box->neu(TestMail::mit([TestMail::xml('echt.xml')], '<echt@x>'));
		$this->merker($gross, Abruf::IN_ARBEIT_2);
		$this->assertSame(1, $this->lauf());
		$this->assertSame(['echt.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(['abgebrochen' => 1, 'verarbeitet' => 1], $this->stati());
	}

	/** Ein Verbindungsfehler mitten in der Mail ist kein Giftverdacht: Merker weg, die Mail kommt wieder. */
	public function testVerbindungsfehlerLaesstKeinenMerker(): void {
		$this->box->neu(TestMail::mit([TestMail::xml()], '<a@x>'));
		$this->box->markierenWirft = true;
		try {
			$this->lauf();
			$this->fail('kein Fehler');
		} catch (MailFehler $e) {
			$this->assertSame('verbindung', $e->fehler);
		}
		$this->assertNotEmpty($this->mailZeilen);
		foreach ($this->mailZeilen as $m) {
			$this->assertNotSame('in_arbeit', $m->getStatus());
		}
	}

	public function testDreiFehlerInFolgeEineBenachrichtigung(): void {
		$this->verbindungsFehler = 'anmeldung';
		for ($i = 1; $i <= 5; $i++) {
			try {
				$this->lauf();
				$this->fail('kein Fehler');
			} catch (MailFehler $e) {
				$this->assertSame('anmeldung', $e->fehler);
			}
		}
		$this->assertSame(5, $this->pf->getFehlerZaehler());
		$this->assertSame('anmeldung', $this->pf->getLetzterFehler());
		$this->assertSame([['abruf_fehler', ['postfach' => 5, 'fehler' => 'anmeldung']]], $this->meldungen);
		$this->assertNull($this->pf->getLetzterAbruf());

		$this->verbindungsFehler = null;
		$this->lauf();
		$this->assertSame(0, $this->pf->getFehlerZaehler());
		$this->assertNull($this->pf->getLetzterFehler());
		$this->assertSame(['postfach:5:abruf_fehler'], $this->entfernt);
	}

	public function testVerbindungsabbruchMittendrinZaehltAlsFehler(): void {
		$this->box->neu(TestMail::mit([TestMail::xml()]));
		$this->box->fehlerBeiHolen = 'verbindung';
		try {
			$this->lauf();
			$this->fail('kein Fehler');
		} catch (MailFehler $e) {
			$this->assertSame('verbindung', $e->fehler);
		}
		$this->assertSame(1, $this->pf->getFehlerZaehler());
		$this->assertSame(0, $this->pf->getLetzteUid());
		$this->assertSame(1, $this->box->abgemeldet);
	}

	public function testOhnePlusNichts(): void {
		$this->plus = false;
		$this->box->neu(TestMail::mit([TestMail::xml()]));
		$this->assertSame(0, $this->lauf());
		$this->assertSame([], $this->box->geholt);
	}

	public function testLaeuftSchon(): void {
		$this->gesperrt = true;
		try {
			$this->lauf();
			$this->fail('Doppellauf');
		} catch (MailFehler $e) {
			$this->assertSame('laeuft', $e->fehler);
		}
		$this->assertSame(0, $this->pf->getFehlerZaehler());
	}

	public function testAblageFehlt(): void {
		$this->pf = $this->postfach(['ablageId' => 99]);
		try {
			$this->lauf();
			$this->fail('ohne Ablage');
		} catch (MailFehler $e) {
			$this->assertSame('ablage_fehlt', $e->fehler);
		}
		$this->assertSame(0, $this->pf->getAktiv());
	}

	/** Sicherheit-2 Nr. 41: Besitzer schon vor dem Update gelöscht → Postfach ruht, IMAP-Passwort ist weg, keine Verbindung. */
	public function testBesitzerGeloeschtPostfachRuht(): void {
		$this->besitzerGeloescht = true;
		$this->box->neu(TestMail::mit([TestMail::xml()], '<a@x>'));
		try {
			$this->lauf();
			$this->fail('ohne Besitzer');
		} catch (MailFehler $e) {
			$this->assertSame('besitzer_fehlt', $e->fehler);
		}
		$this->assertSame(0, $this->pf->getAktiv());
		$this->assertNull($this->pf->getPasswortEnc());
		$this->assertSame([], $this->abgelegt);
		$this->assertSame(0, $this->box->abgemeldet);
	}

	public function testAlleUeberspringtInaktive(): void {
		$this->pf = $this->postfach(['aktiv' => 0]);
		$this->box->neu(TestMail::mit([TestMail::xml()]));
		$fabrik = $this->createMock(Fabrik::class);
		$fabrik->expects($this->never())->method('oeffne');
		$this->abruf($fabrik)->alle();
	}
}
