<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Mail\Anhang;
use OCA\ERechnung\Mail\Mime;
use PHPUnit\Framework\TestCase;

/** MIME-Zerleger: Fälle aus Plan 8 (XML, PDF-Hybrid, beides, ohne, ZIP, RFC 2231, verschachtelt, kaputt). */
class MimeTest extends TestCase {
	/** @return list<string> */
	private static function namen(array $anhaenge): array {
		return array_map(static fn (Anhang $a): string => $a->name, $anhaenge);
	}

	public function testXmlAnhang(): void {
		$n = Mime::zerlege(TestMail::mit([TestMail::xml()]));
		$this->assertSame(['rechnung.xml'], self::namen($n->anhaenge));
		$this->assertSame(TestMail::XML, $n->anhaenge[0]->bytes);
		$this->assertSame('r-1@lieferant.example', $n->messageId);
		$this->assertSame('Rechnung R-1', $n->betreff);
		$this->assertSame('Lieferant GmbH <rechnung@lieferant.example>', $n->absender);
		$this->assertSame(gmmktime(9, 15, 0, 12, 9, 2026), $n->datum);
		$this->assertSame(0, $n->zip);
	}

	public function testPdfHybrid(): void {
		$pdf = TestMail::pdf();
		$n = Mime::zerlege(TestMail::mit([$pdf]));
		$this->assertSame(['rechnung.pdf'], self::namen($n->anhaenge));
		$this->assertSame($pdf[2], $n->anhaenge[0]->bytes);
	}

	public function testBeides(): void {
		$n = Mime::zerlege(TestMail::mit([TestMail::pdf('R-1.pdf'), TestMail::xml('R-1.xml'), ['image/png', 'attachment; filename="logo.png"', 'PNG']]));
		$this->assertSame(['R-1.pdf', 'R-1.xml'], self::namen($n->anhaenge));
	}

	public function testOhneAnhang(): void {
		$n = Mime::zerlege(TestMail::ohneAnhang());
		$this->assertSame([], $n->anhaenge);
		$this->assertSame('text@lieferant.example', $n->messageId);
	}

	public function testZipWirdNurGezaehlt(): void {
		$n = Mime::zerlege(TestMail::mit([TestMail::zip(), ['application/octet-stream', 'attachment; filename="alt.ZIP"', 'PK']]));
		$this->assertSame([], $n->anhaenge);
		$this->assertSame(2, $n->zip);
	}

	public function testRfc2231NameMitFortsetzungUndZeichensatz(): void {
		$n = Mime::zerlege(TestMail::mit([[
			'application/octet-stream',
			"attachment;\r\n filename*0*=iso-8859-1''Rechnung%20M%E4rz%20;\r\n filename*1*=%FCber.pdf;\r\n filename=\"falsch.pdf\"",
			'%PDF-1.7',
		]]));
		$this->assertSame(['Rechnung März über.pdf'], self::namen($n->anhaenge));
	}

	public function testRfc2231OhneFortsetzungHatVorrang(): void {
		$n = Mime::zerlege(TestMail::mit([['application/pdf', "attachment; filename=\"alt.pdf\"; filename*=UTF-8''Gr%C3%BC%C3%9Fe.pdf", '%PDF']]));
		$this->assertSame(['Grüße.pdf'], self::namen($n->anhaenge));
	}

	public function testRfc2047NameUndBetreff(): void {
		$n = Mime::zerlege(TestMail::mit(
			[['application/pdf; name="=?UTF-8?B?UmVjaG51bmdfTcOkcno=?= =?UTF-8?Q?_2026.pdf?="', 'attachment', '%PDF']],
			'<x@y>',
			'=?iso-8859-1?Q?Rechnung_f=FCr_M=E4rz?=',
		));
		$this->assertSame(['Rechnung_März 2026.pdf'], self::namen($n->anhaenge));
		$this->assertSame('Rechnung für März', $n->betreff);
	}

	public function testVerschachteltMitWeitergeleiteterMail(): void {
		$innen = TestMail::mit([TestMail::xml('innen.xml')], '<innen@x>');
		$mail = "From: a@b\r\nMessage-ID: <aussen@x>\r\nContent-Type: multipart/mixed; boundary=\"A\"\r\n\r\n"
			. "--A\r\nContent-Type: multipart/alternative; boundary=\"B\"\r\n\r\n"
			. "--B\r\nContent-Type: text/plain\r\n\r\nText\r\n"
			. "--B\r\nContent-Type: multipart/related; boundary=\"C\"\r\n\r\n"
			. "--C\r\nContent-Type: text/html\r\n\r\n<p>x</p>\r\n"
			. "--C\r\nContent-Type: application/pdf\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('%PDF-tief') . "\r\n"
			. "--C--\r\n--B--\r\n"
			. "--A\r\nContent-Type: message/rfc822\r\n\r\n" . $innen . "\r\n"
			. "--A--\r\n";
		$n = Mime::zerlege($mail);
		$this->assertSame(['anhang-1.pdf', 'innen.xml'], self::namen($n->anhaenge));
		$this->assertSame('%PDF-tief', $n->anhaenge[0]->bytes);
		$this->assertSame('aussen@x', $n->messageId);
	}

	public function testTiefeIstBegrenzt(): void {
		$mail = "Content-Type: application/pdf\r\n\r\n%PDF";
		for ($i = 0; $i < 30; $i++) {
			$mail = 'Content-Type: multipart/mixed; boundary="g' . $i . "\"\r\n\r\n--g" . $i . "\r\n" . $mail . "\r\n--g" . $i . "--\r\n";
		}
		$this->assertSame([], Mime::zerlege($mail)->anhaenge);
	}

	public function testKaputteMailWirftNie(): void {
		$faelle = [
			'',
			"\r\n\r\n",
			'ohne Doppelpunkt und ohne Leerzeile',
			"Content-Type: multipart/mixed\r\n\r\n--x\r\nkein boundary-Parameter",
			"Content-Type: multipart/mixed; boundary=\"x\"\r\n\r\n--x\r\nContent-Type: application/pdf\r\nContent-Transfer-Encoding: base64\r\n\r\n%%%kein-base64%%%",
			"Content-Type: application/pdf; name=\"\xFF\xFE.pdf\"\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n=ZZ=0",
			"Subject: =?unbekannt?B?////?=\r\nContent-Type: text/plain; charset=\"x-unbekannt\"\r\n\r\n\x80\x81",
			str_repeat("X-Kopf: a\r\n", 5000) . "\r\n",
		];
		foreach ($faelle as $roh) {
			$n = Mime::zerlege($roh);
			$this->assertLessThanOrEqual(Mime::MAX_ANHAENGE, count($n->anhaenge));
		}
		// fehlende Schlusszeile: der letzte Teil reicht bis zum Ende
		$n = Mime::zerlege("Content-Type: multipart/mixed; boundary=\"x\"\r\n\r\n--x\r\nContent-Type: application/xml\r\n\r\n<a/>");
		$this->assertSame(['anhang-1.xml'], self::namen($n->anhaenge));
		$this->assertSame('<a/>', $n->anhaenge[0]->bytes);
	}

	public function testHoechstensZwanzigAnhaenge(): void {
		$anhaenge = [];
		for ($i = 1; $i <= 23; $i++) {
			$anhaenge[] = TestMail::xml('r' . $i . '.xml');
		}
		$n = Mime::zerlege(TestMail::mit($anhaenge));
		$this->assertCount(20, $n->anhaenge);
		$this->assertSame(3, $n->zuViele);
	}

	public function testQuotedPrintableUndNurLfZeilenenden(): void {
		$mail = "Message-ID: <lf@x>\nContent-Type: multipart/mixed; boundary=b\n\n--b\nContent-Type: text/xml; name=r.xml\nContent-Transfer-Encoding: quoted-printable\n\n<a x=3D\"1\">=C3=A4</a>=\n\n--b--\n";
		$n = Mime::zerlege($mail);
		$this->assertSame(['r.xml'], self::namen($n->anhaenge));
		$this->assertSame('<a x="1">ä</a>', $n->anhaenge[0]->bytes);
	}

	public function testTrennzeileNurAmZeilenanfang(): void {
		$mail = "Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: application/xml\r\n\r\n<a>--b ist kein Trenner, --bx auch nicht</a>\r\n--bx\r\n--b--\r\n";
		$n = Mime::zerlege($mail);
		$this->assertSame("<a>--b ist kein Trenner, --bx auch nicht</a>\r\n--bx", $n->anhaenge[0]->bytes);
	}

	public function testDateinamenWerdenGesaeubert(): void {
		$this->assertSame('passwd.xml', Mime::dateiname('../../etc/passwd.xml', 'xml', 1));
		$this->assertSame('x.pdf', Mime::dateiname('C:\\Temp\\..\\x.pdf', 'pdf', 1));
		$this->assertSame('rechnungfdp.pdf', Mime::dateiname("rechnung\u{202E}fdp.pdf", 'pdf', 1));
		$this->assertSame('a b.pdf', Mime::dateiname("a\x00\x1F\x7F\r\n b.pdf", 'pdf', 1));
		$this->assertSame('a_b_.xml', Mime::dateiname('a:b?.xml', 'xml', 1));
		$this->assertSame('anhang-3.pdf', Mime::dateiname('...', 'pdf', 3));
		$this->assertSame('rechnung.exe.pdf', Mime::dateiname('rechnung.exe', 'pdf', 1));
		$this->assertSame('R.PDF.pdf', Mime::dateiname('R.PDF.pdf', 'pdf', 1));
		$lang = Mime::dateiname(str_repeat('ä', 300) . '.pdf', 'pdf', 1);
		$this->assertSame(104, mb_strlen($lang));
		$this->assertStringEndsWith('.pdf', $lang);
	}

	public function testOhneMessageIdUndMitSchmutz(): void {
		$this->assertNull(Mime::zerlege(TestMail::mit([], ''))->messageId);
		$this->assertSame('roh-ohne-klammern', Mime::zerlege("Message-ID:  roh-ohne-klammern \r\n\r\n")->messageId);
	}

	/**
	 * Sicherheit-3 Nr. 71: 20 MB kurze Kopfzeilen ohne Leerzeile (früher 256 MB Speicher) und zehnfach verschachteltes
	 * multipart um einen 20-MB-Anhang (früher 420 MB). Jetzt höchstens der Anhang selbst plus wenig.
	 */
	public function testSpeicherbombenImKopfUndVerschachtelt(): void {
		$kopf = str_repeat("a\n", 10 * 1024 * 1024);
		$start = memory_get_usage();
		memory_reset_peak_usage();
		$n = Mime::zerlege($kopf);
		$this->assertSame([], $n->anhaenge);
		$this->assertLessThan(8 * 1048576, memory_get_peak_usage() - $start, 'Kopfbombe');
		unset($kopf);

		$innen = "Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=a.pdf\r\n\r\n" . str_repeat('x', 20 * 1048576);
		for ($i = 0; $i < 10; $i++) {
			$innen = "Content-Type: multipart/mixed; boundary=g$i\r\n\r\n--g$i\r\n" . $innen . "\r\n--g$i--\r\n";
		}
		$roh = "Message-ID: <a@b>\r\n" . $innen;
		unset($innen);
		$start = memory_get_usage();
		memory_reset_peak_usage();
		$n = Mime::zerlege($roh);
		$this->assertSame(['a.pdf'], self::namen($n->anhaenge));
		$this->assertSame(20 * 1048576, strlen($n->anhaenge[0]->bytes));
		$this->assertLessThan(24 * 1048576, memory_get_peak_usage() - $start, 'verschachtelt');
	}

	/** Sicherheit-4 Nr. 100c: eingebettete Mails in base64 kopieren nicht mehr je Ebene den Rest der Mail. */
	public function testBase64VerschachteltHatBudget(): void {
		$innen = self::zeilen('Content-Type: application/pdf', 'Content-Disposition: attachment; filename=a.pdf', '') . str_repeat('x', 4 * 1048576);
		for ($i = 0; $i < 6; $i++) {
			$innen = self::zeilen('Content-Type: message/rfc822', 'Content-Transfer-Encoding: base64', '')
				. chunk_split(base64_encode(self::zeilen('Message-ID: <i' . $i . '@b>') . $innen));
		}
		$roh = self::zeilen('Message-ID: <a@b>') . $innen;
		unset($innen);
		$this->assertGreaterThan(20 * 1048576, strlen($roh));
		$start = memory_get_usage();
		memory_reset_peak_usage();
		$n = Mime::zerlege($roh);
		$this->assertSame([], $n->anhaenge, 'Budget aufgebraucht, bevor die innerste Ebene dekodiert wird');
		// Sicherheit-5 Nr. 123: als „nicht gelesen“ gezählt, nicht als „Anhänge über der Grenze“ (falscher Verlaufstext)
		$this->assertSame(0, $n->zuViele);
		$this->assertSame(1, $n->nichtGelesen);
		$this->assertLessThan(48 * 1048576, memory_get_peak_usage() - $start, 'vorher über 70 MB');
	}

	/** Sicherheit-4 Nr. 100c: sehr lange Kopfwerte (Folgezeilen) werden gekürzt und kosten weder Speicher noch Zeit. */
	public function testLangeKopfwerteGekuerzt(): void {
		$typ = 'Content-Type: multipart/mixed; boundary=g' . str_repeat("\r\n ;a=\"b;c\"", 40000);
		$roh = self::zeilen('Message-ID: <a@b>', 'Subject: =?utf-8?B?' . str_repeat('QUJD', 100000) . '?=', $typ, '', '--g',
			'Content-Type: application/xml', 'Content-Disposition: attachment; filename=r.xml', '', '<r/>', '--g--');
		$this->assertLessThan(1048576, strlen($roh));
		$t = hrtime(true);
		$start = memory_get_usage();
		memory_reset_peak_usage();
		$n = Mime::zerlege($roh);
		$this->assertLessThan(1.0, (hrtime(true) - $t) / 1e9, 'Zeit');
		$this->assertLessThan(4 * 1048576, memory_get_peak_usage() - $start, 'Speicher');
		$this->assertLessThanOrEqual(255, mb_strlen((string)$n->betreff));
		$this->assertSame(['r.xml'], self::namen($n->anhaenge), 'Grenze steht am Anfang und bleibt lesbar');
	}

	private static function zeilen(string ...$z): string {
		return implode("\r\n", $z) . "\r\n";
	}
}
