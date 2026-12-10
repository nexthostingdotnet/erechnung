<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Mail;

use OCA\ERechnung\Mail\Abruf;
use OCA\ERechnung\Mail\Fabrik;
use OCA\ERechnung\Mail\ImapZugriff;
use OCA\ERechnung\Mail\MailFehler;
use OCA\ERechnung\Mail\TlsLeitung;
use OCA\ERechnung\Mail\ZielPruefung;
use OCA\ERechnung\Tests\Unit\Mail\AbrufAufbau;
use OCA\ERechnung\Tests\Unit\Mail\TestMail;
use OCP\ICertificateManager;
use OCP\IConfig;
use OCP\Security\ICrypto;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\TestCase;

/**
 * Mail-Eingang gegen ein echtes Dovecot (gestartet von tests/mail/dovecot.sh). Echt: Fabrik, ZielPruefung,
 * TlsLeitung, ImapZugriff, Mime, Abruf. Im Speicher: Datenbank, Dateien, Verarbeitung (AbrufAufbau).
 * Die Test-CA wird nur hier vertraut (Attrappe des Nextcloud-Zertifikatsbündels).
 */
class DovecotTest extends TestCase {
	use AbrufAufbau;

	private const NUTZER = 'rechnung@firma.test';
	private static string $d = '';

	public static function setUpBeforeClass(): void {
		self::$d = (string)getenv('ER_DOVECOT');
	}

	protected function setUp(): void {
		parent::setUp();
		if (self::$d === '' || !is_file(self::$d . '/ca.crt')) {
			$this->markTestSkipped('nur mit tests/mail/dovecot.sh');
		}
		$this->pf = $this->postfach(['host' => 'localhost', 'port' => 8164, 'benutzer' => self::NUTZER, 'passwortEnc' => 'enc:' . getenv('ER_PW1')]);
	}

	private function fabrik(?string $ca = null, bool $lokal = true): Fabrik {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->willReturnCallback(static fn (string $s): string => substr($s, 4));
		$c = $this->createMock(IConfig::class);
		$c->method('getSystemValueBool')->willReturn($lokal);
		$v = $this->createMock(IRemoteHostValidator::class);
		$v->method('isValid')->willReturn(true);
		$z = $this->createMock(ICertificateManager::class);
		$z->method('getAbsoluteBundlePath')->willReturn($ca ?? self::$d . '/ca.crt');
		return new Fabrik($crypto, new ZielPruefung($v, $c), $z);
	}

	/** @param list<string> $args */
	private static function curl(string $pfad, array $args): string {
		$cmd = array_merge(['curl', '-sS', '--cacert', self::$d . '/ca.crt', '-u', self::NUTZER . ':' . getenv('ER_PW1'), '--url', 'imaps://localhost:8164/' . $pfad], $args);
		exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $aus, $rc);
		if ($rc !== 0) {
			throw new \RuntimeException('curl ' . $rc . ': ' . implode("\n", $aus));
		}
		return implode("\n", $aus);
	}

	private static function ordner(string $name): void {
		self::curl('', ['-X', 'CREATE ' . $name]);
	}

	private static function ablegen(string $ordner, string $mail): void {
		$f = tempnam(sys_get_temp_dir(), 'ermail');
		file_put_contents($f, $mail);
		try {
			self::curl($ordner, ['-T', $f]);
		} finally {
			unlink($f);
		}
		// curl legt mit APPEND … (\Seen) ab; ungelesen wie frisch zugestellte Mails
		self::curl($ordner, ['-X', 'UID STORE 1:* -FLAGS.SILENT (\\Seen)']);
	}

	/** @return array<int, string> UID => Kennzeichen */
	private static function flags(string $ordner): array {
		$aus = [];
		preg_match_all('/UID (\d+) FLAGS \(([^)]*)\)|FLAGS \(([^)]*)\) UID (\d+)/', self::curl($ordner, ['-X', 'UID FETCH 1:* (FLAGS)']), $m, PREG_SET_ORDER);
		foreach ($m as $t) {
			$uid = (int)($t[1] !== '' ? $t[1] : $t[4]);
			// \Recent hängt an der Sitzung, nicht an der Mail
			$aus[$uid] = trim(str_replace('\\Recent', '', $t[1] !== '' ? $t[2] : $t[3]));
		}
		ksort($aus);
		return $aus;
	}

	private function fehler(callable $f): string {
		try {
			$f();
		} catch (MailFehler $e) {
			return $e->fehler;
		}
		$this->fail('MailFehler erwartet');
	}

	public function testRechnungsfaelleMitMarkierenUndEml(): void {
		self::ordner('Faelle');
		self::ablegen('Faelle', TestMail::mit([TestMail::xml()], '<xml@lieferant.test>'));
		self::ablegen('Faelle', TestMail::mit([TestMail::pdf()], '<pdf@lieferant.test>'));
		self::ablegen('Faelle', TestMail::mit([TestMail::pdf('R-3.pdf'), TestMail::xml('R-3.xml')], '<beides@lieferant.test>'));
		self::ablegen('Faelle', TestMail::ohneAnhang('<ohne@lieferant.test>'));
		self::ablegen('Faelle', TestMail::mit([TestMail::zip()], '<zip@lieferant.test>'));
		self::ablegen('Faelle', TestMail::mit([TestMail::xml('kopie.xml')], '<xml@lieferant.test>'));
		$this->pf = $this->postfach(['host' => 'localhost', 'port' => 8164, 'benutzer' => self::NUTZER, 'passwortEnc' => 'enc:' . getenv('ER_PW1'), 'ordner' => 'Faelle', 'emlAblegen' => 1]);

		$this->assertSame(5, $this->abruf($this->fabrik())->lauf($this->pf));
		$this->assertSame(['rechnung.xml', 'rechnung.pdf', 'R-3.pdf', 'R-3.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(TestMail::xml()[2], $this->abgelegt[0][1]);
		$this->assertSame(TestMail::pdf()[2], $this->abgelegt[1][1]);
		$this->assertSame(['ohne_anhang' => 2, 'verarbeitet' => 3], $this->stati());
		$this->assertCount(3, $this->emls);
		$flags = self::flags('Faelle');
		foreach ([1, 2, 3] as $uid) {
			$this->assertStringContainsString('\\Seen', $flags[$uid]);
			$this->assertStringContainsString('$ERechnung', $flags[$uid]);
		}
		foreach ([4, 5, 6] as $uid) {
			$this->assertSame('', $flags[$uid], 'Mail ' . $uid . ' muss unberührt bleiben');
		}
		$this->assertSame('mail_hinweis', $this->verlaufEintraege[0][0]);
		$this->assertSame(6, $this->pf->getLetzteUid());
		$this->assertGreaterThan(0, (int)$this->pf->getUidvalidity());

		// zweiter Lauf: nichts Neues
		$this->assertSame(0, $this->abruf($this->fabrik())->lauf($this->pf));
		$this->assertCount(4, $this->abgelegt);
	}

	public function testVierzigMegabyteWerdenUebersprungen(): void {
		self::ordner('Gross');
		$gross = TestMail::mit([TestMail::xml(), ['application/pdf', 'attachment; filename="scan.pdf"', random_bytes(30 * 1024 * 1024)]], '<gross@lieferant.test>');
		$this->assertGreaterThan(40 * 1024 * 1024, strlen($gross));
		self::ablegen('Gross', $gross);
		unset($gross);
		self::ablegen('Gross', TestMail::mit([TestMail::xml('klein.xml')], '<klein@lieferant.test>'));
		$this->pf = $this->postfach(['host' => 'localhost', 'port' => 8164, 'benutzer' => self::NUTZER, 'passwortEnc' => 'enc:' . getenv('ER_PW1'), 'ordner' => 'Gross']);

		memory_reset_peak_usage();
		$vorher = memory_get_usage();
		$this->assertSame(2, $this->abruf($this->fabrik())->lauf($this->pf));
		$this->assertLessThan(10 * 1024 * 1024, memory_get_peak_usage() - $vorher, 'die große Mail wurde nicht geladen');
		$this->assertSame(['klein.xml'], array_column($this->abgelegt, 0));
		$this->assertSame(['verarbeitet' => 1, 'zu_gross' => 1], $this->stati());
		$this->assertSame(Abruf::hash('gross@lieferant.test', ''), $this->mailZeilen[1]->getMsgidHash());
		$this->assertSame('', self::flags('Gross')[1]);

		// Größenbremse im Client selbst: Literal über der Grenze wird verworfen, die Verbindung bleibt im Takt
		$z = $this->fabrik()->oeffne($this->pf);
		try {
			$z->waehle('Gross');
			$this->assertNull($z->holen(1, 1024 * 1024));
			$this->assertSame([2], $z->uidsAb(2));
		} finally {
			$z->abmelden();
		}
	}

	public function testVerschiebenInZielordner(): void {
		self::ordner('Verschieben');
		self::ordner('Verschieben/Erledigt');
		self::ablegen('Verschieben', TestMail::mit([TestMail::xml()], '<move@lieferant.test>'));
		self::ablegen('Verschieben', TestMail::ohneAnhang('<bleibt@lieferant.test>'));
		$this->pf = $this->postfach(['host' => 'localhost', 'port' => 8164, 'benutzer' => self::NUTZER, 'passwortEnc' => 'enc:' . getenv('ER_PW1'),
			'ordner' => 'Verschieben', 'nachAbruf' => 'verschieben', 'zielOrdner' => 'Verschieben/Erledigt']);
		$this->abruf($this->fabrik())->lauf($this->pf);
		$this->assertSame([2 => ''], self::flags('Verschieben'));
		$this->assertCount(1, self::flags('Verschieben/Erledigt'));
	}

	public function testStarttlsUndOrdnerliste(): void {
		$this->pf->setPort(8163);
		$this->pf->setTls('starttls');
		$z = $this->fabrik()->oeffne($this->pf);
		try {
			$this->assertContains('INBOX', $z->ordnerListe());
			$this->assertGreaterThanOrEqual(0, $z->waehle('INBOX'));
		} finally {
			$z->abmelden();
		}
	}

	public function testPasswortMitSonderzeichenAlsLiteral(): void {
		$this->pf->setBenutzer('sonder@firma.test');
		$this->pf->setPasswortEnc('enc:' . getenv('ER_PW2'));
		$z = $this->fabrik()->oeffne($this->pf);
		$this->assertContains('INBOX', $z->ordnerListe());
		$z->abmelden();
	}

	public function testFalschesPasswort(): void {
		$this->pf->setPasswortEnc('enc:falsch-' . getenv('ER_PW1'));
		$abruf = $this->abruf($this->fabrik());
		$this->assertSame('anmeldung', $this->fehler(fn () => $abruf->lauf($this->pf)));
		$this->assertSame(1, $this->pf->getFehlerZaehler());
		$this->assertSame('anmeldung', $this->pf->getLetzterFehler());
	}

	public function testZertifikatFuerAnderenNamen(): void {
		$this->pf->setHost('127.0.0.2');
		$this->assertSame('zertifikat', $this->fehler(fn () => $this->fabrik()->oeffne($this->pf)));
	}

	public function testAbgelaufenesZertifikat(): void {
		$this->pf->setHost('127.0.0.3');
		$this->assertSame('zertifikat', $this->fehler(fn () => $this->fabrik()->oeffne($this->pf)));
	}

	public function testUnbekannteStelleOhneTestCa(): void {
		$system = is_file('/etc/ssl/certs/ca-certificates.crt') ? '/etc/ssl/certs/ca-certificates.crt' : '/nicht/da';
		$this->assertSame('zertifikat', $this->fehler(fn () => $this->fabrik($system)->oeffne($this->pf)));
		$this->pf->setPort(8163);
		$this->pf->setTls('starttls');
		$this->assertSame('zertifikat', $this->fehler(fn () => $this->fabrik($system)->oeffne($this->pf)));
	}

	public function testTlsAufUnverschluesseltemPort(): void {
		$this->pf->setPort(8163);
		$this->assertSame('verbindung', $this->fehler(fn () => $this->fabrik()->oeffne($this->pf)));
	}

	public function testOrdnerFehlt(): void {
		$this->pf->setOrdner('GibtEsNicht');
		$this->assertSame('ordner_fehlt', $this->fehler(fn () => $this->abruf($this->fabrik())->lauf($this->pf)));
	}

	public function testUidvalidityWechsel(): void {
		self::ordner('Neuaufbau');
		self::ablegen('Neuaufbau', TestMail::mit([TestMail::xml()], '<a@lieferant.test>'));
		self::ablegen('Neuaufbau', TestMail::mit([TestMail::xml()], '<b@lieferant.test>'));
		$this->pf->setOrdner('Neuaufbau');
		$this->assertSame(2, $this->abruf($this->fabrik())->lauf($this->pf));
		$alt = $this->pf->getUidvalidity();
		// Ordner neu aufbauen (nur im Test; die App löscht nie)
		self::curl('', ['-X', 'DELETE Neuaufbau']);
		self::ordner('Neuaufbau');
		self::ablegen('Neuaufbau', TestMail::mit([TestMail::xml()], '<a@lieferant.test>'));
		self::ablegen('Neuaufbau', TestMail::mit([TestMail::xml()], '<b@lieferant.test>'));
		self::ablegen('Neuaufbau', TestMail::mit([TestMail::xml('neu.xml')], '<c@lieferant.test>'));
		$this->assertSame(1, $this->abruf($this->fabrik())->lauf($this->pf));
		$this->assertNotSame($alt, $this->pf->getUidvalidity());
		$this->assertSame(['rechnung.xml', 'rechnung.xml', 'neu.xml'], array_column($this->abgelegt, 0));
	}

	public function testLokalesZielOhneFreigabe(): void {
		$this->assertSame('ziel', $this->fehler(fn () => $this->fabrik(null, false)->oeffne($this->pf)));
	}

	public function testRoheLeitungPrueftNamenAuchMitIp(): void {
		// gleiche Adresse, aber Name passt nicht zum Zertifikat
		$this->assertSame('zertifikat', $this->fehler(static fn () => TlsLeitung::oeffne('127.0.0.1', 8164, 'mail.anderer-name.test', true, self::$d . '/ca.crt')));
		$l = TlsLeitung::oeffne('127.0.0.1', 8164, '127.0.0.1', true, self::$d . '/ca.crt');
		$z = new ImapZugriff($l);
		$z->anmelden(false, self::NUTZER, (string)getenv('ER_PW1'));
		$z->abmelden();
		$this->assertTrue(true);
	}
}
