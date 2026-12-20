<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pruefung;

use OCA\ERechnung\Controller\AdminController;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Lizenz\Schluessel;
use OCA\ERechnung\Lizenz\Speicher;
use OCA\ERechnung\Plus\Funktionen;
use OCA\ERechnung\Pruefung\AvvSpeicher;
use OCA\ERechnung\Pruefung\BerichtService;
use OCA\ERechnung\Pruefung\DienstClient;
use OCA\ERechnung\Pruefung\Zugang;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\Plaetze;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Recht (RECHTSTEXTE-APPS.md, Restrisiko 2): Im kostenlosen Test gibt es keinen externen Prüfdienst, weil der Test
 * kein Konto und keinen AV-Vertrag hat. Die Tests stellen den Missbrauch nach: eine Testlizenz, deren Funktionsliste
 * „pruefdienst“ trotzdem enthält, ein Testschlüssel hinter einer als „abo“ gemeldeten Lizenz, der direkte Aufruf der
 * Einschalt-Route und der Prüf-Route. In keinem Fall geht eine Rechnung hinaus.
 */
class TestOhnePruefdienstTest extends TestCase {
	/** $freigabe: Lizenzserver meldet „pruefdienst_test“ (Beschluss J1, Schalter NH_LIZENZ_TEST_PRUEFDIENST an). */
	private function lizenz(?string $art, ?string $stufe, bool $hat = true, bool $freigabe = false): Lizenz {
		$l = $this->createMock(Lizenz::class);
		$l->method('hat')->willReturnCallback(fn (string $f): bool => $f === Zugang::FUNKTION_TEST ? $freigabe : $hat);
		$l->method('art')->willReturn($art);
		$l->method('stufe')->willReturn($stufe);
		return $l;
	}

	/** AVV-Stand: null = laufender Vertrag mit bestätigter Adresse, sonst der Grund. */
	private function avv(?string $grund): AvvSpeicher {
		$a = $this->createMock(AvvSpeicher::class);
		$a->method('grund')->willReturn($grund);
		$a->method('laeuft')->willReturn($grund !== 'avv_fehlt');
		return $a;
	}

	private function speicher(?string $schluessel): Speicher {
		$s = $this->createMock(Speicher::class);
		$s->method('schluessel')->willReturn($schluessel);
		$s->method('instanz')->willReturn('instanz');
		return $s;
	}

	public function testPlusLizenzDarf(): void {
		$z = new Zugang($this->lizenz('abo', 'e1'), $this->speicher(Schluessel::erzeugen('E')));
		self::assertTrue($z->erlaubt());
		self::assertFalse($z->imTest());
		self::assertFalse((new Zugang($this->lizenz('abo', 'e1', false), $this->speicher(Schluessel::erzeugen('E'))))->erlaubt(), 'ohne Plus nie');
	}

	/** Lizenzserver meldet für den Test die Funktion „pruefdienst“ (falsche Liste): trotzdem kein Zugang. */
	public function testTestlizenzMitPruefdienstInDerListe(): void {
		foreach ([['test', 'test'], ['test', 'e1'], ['abo', 'test'], [null, 'test'], ['test', null]] as [$art, $stufe]) {
			$z = new Zugang($this->lizenz($art, $stufe), $this->speicher(Schluessel::erzeugen('E')));
			self::assertTrue($z->imTest(), "Art $art, Stufe $stufe");
			self::assertFalse($z->erlaubt(), "Art $art, Stufe $stufe");
		}
	}

	/** Testschlüssel hinter einer Lizenz, die als „abo“/„e1“ gemeldet wird (gefälschter Stand): kein Zugang. */
	public function testTestschluesselHinterAboLizenz(): void {
		$t = Schluessel::erzeugen('T');
		foreach ([$t, strtolower($t), str_replace('-', ' ', $t), ' ' . $t] as $k) {
			$z = new Zugang($this->lizenz('abo', 'e1'), $this->speicher($k));
			self::assertTrue($z->imTest(), $k);
			self::assertFalse($z->erlaubt(), $k);
		}
		self::assertTrue(Zugang::testSchluessel('nht1-kaputt'), 'auch unvollständig');
		foreach (['M', 'E', 'A', 'X'] as $art) {
			self::assertFalse(Zugang::testSchluessel(Schluessel::erzeugen($art)), "Art $art");
		}
	}

	/** Letzte Sperre: Der Client schickt mit einem Testschlüssel nichts an den Prüfdienst. */
	public function testClientSendetMitTestschluesselNichts(): void {
		$c = $this->createMock(IClient::class);
		$c->expects(self::never())->method('post');
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($c);
		$e = $this->createMock(Einstellungen::class);
		$e->method('pruefdienstUrl')->willReturn('https://pruefung.nexthosting.net');
		$client = new DienstClient($http, $e, $this->speicher(Schluessel::erzeugen('T')), $this->createMock(IAppManager::class));
		$r = $client->pruefe('<Invoice/>');
		self::assertSame('test_ohne_pruefdienst', $r['fehler'] ?? null);
		self::assertFalse($r['wiederholen'] ?? true);
	}

	/** Prüf-Route (Beleg/Rechnung) und Prüfjob im Test: Datei wird nicht gelesen, Client nicht gefragt, Beleg wartet nicht mehr. */
	public function testPruefungImTestGehtNichtHinaus(): void {
		$client = $this->createMock(DienstClient::class);
		$client->expects(self::never())->method('pruefe');
		$belege = $this->createMock(BelegMapper::class);
		$belege->expects(self::once())->method('update')->willReturnArgument(0);
		$einst = $this->createMock(Einstellungen::class);
		$einst->method('pruefdienstAn')->willReturn(true);
		$lizenz = $this->lizenz('test', 'test');
		$zugang = new Zugang($lizenz, $this->speicher(Schluessel::erzeugen('T')));
		$s = $this->service($client, $belege, $einst, $lizenz, $zugang);

		self::assertFalse($s->erlaubt(), 'Prüfjob und Anzeige: aus');
		$datei = $this->createMock(File::class);
		$datei->expects(self::never())->method('getContent');
		$b = new Beleg();
		$b->setPruefErgebnis('wartet');
		$b->setPruefVersuche(0);
		$r = $s->pruefeDatei($datei, $b, 'nutzer');
		self::assertSame('test_ohne_pruefdienst', $r['fehler'] ?? null);
		self::assertSame('keine', $b->getPruefErgebnis(), 'wartet nicht weiter');

		$antwort = \OCA\ERechnung\Controller\RechnungController::pruefAntwort($r);
		self::assertSame(Http::STATUS_FORBIDDEN, $antwort->getStatus());
	}

	private function service(DienstClient $client, BelegMapper $belege, Einstellungen $einst, Lizenz $lizenz, Zugang $zugang): BerichtService {
		$args = [];
		foreach ((new \ReflectionClass(BerichtService::class))->getConstructor()?->getParameters() ?? [] as $p) {
			$typ = (string)$p->getType();
			$args[] = match ($typ) {
				DienstClient::class => $client,
				BelegMapper::class => $belege,
				Einstellungen::class => $einst,
				Lizenz::class => $lizenz,
				Zugang::class => $zugang,
				default => $this->createMock($typ),
			};
		}
		return new BerichtService(...$args);
	}

	/** J1, Schalter an: Freigabe nur im Test und nur mit Kennzeichen des Lizenzservers. */
	public function testFreigabeDesLizenzservers(): void {
		$z = new Zugang($this->lizenz('test', 'test', true, true), $this->speicher(Schluessel::erzeugen('T')));
		self::assertTrue($z->imTest());
		self::assertTrue($z->testFreigabe());
		self::assertFalse($z->gesperrt());
		self::assertTrue($z->erlaubt());
		// ohne pruefdienst in der Liste trotzdem nicht
		self::assertFalse((new Zugang($this->lizenz('test', 'test', false, true), $this->speicher(Schluessel::erzeugen('T'))))->erlaubt());
		// das Kennzeichen allein macht aus Plus keinen Test
		$plus = new Zugang($this->lizenz('abo', 'e1', true, true), $this->speicher(Schluessel::erzeugen('E')));
		self::assertFalse($plus->testFreigabe());
		self::assertTrue($plus->erlaubt());
		// Schalter aus: kein Kennzeichen, gesperrt wie bisher
		$aus = new Zugang($this->lizenz('test', 'test', true, false), $this->speicher(Schluessel::erzeugen('T')));
		self::assertTrue($aus->gesperrt());
		self::assertFalse($aus->erlaubt());
	}

	/** J1: Der Client sendet mit einem Testschlüssel nur bei Freigabe. */
	public function testClientSendetMitFreigabe(): void {
		$c = $this->createMock(IClient::class);
		$c->expects(self::once())->method('post')->willThrowException(new \RuntimeException('Netz'));
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($c);
		$e = $this->createMock(Einstellungen::class);
		$e->method('pruefdienstUrl')->willReturn('https://pruefung.nexthosting.net');
		$sp = $this->speicher(Schluessel::erzeugen('T'));
		$an = new Zugang($this->lizenz('test', 'test', true, true), $sp, $this->avv(null));
		$client = new DienstClient($http, $e, $sp, $this->createMock(IAppManager::class), $an);
		$r = $client->pruefe('<Invoice/>');
		self::assertNotSame('test_ohne_pruefdienst', $r['fehler'] ?? null);
		$aus = new Zugang($this->lizenz('test', 'test', true, false), $sp, $this->avv(null));
		$r = (new DienstClient($http, $e, $sp, $this->createMock(IAppManager::class), $aus))->pruefe('<Invoice/>');
		self::assertSame('test_ohne_pruefdienst', $r['fehler'] ?? null);
	}

	/**
	 * AVV Prüfdienst (VORSITZ-2, ersetzt das Häkchen aus J1): Einschalten im Test nur mit laufendem Vertrag und bestätigter
	 * Adresse; das Häkchen allein reicht nicht (Passwort per Attribut).
	 */
	public function testEinschaltenImTestMitFreigabe(): void {
		$einst = $this->createMock(Einstellungen::class);
		$einst->expects(self::once())->method('pruefdienstSetzen')->with(true);
		$lizenz = $this->lizenz('test', 'test', true, true);
		$ohne = $this->admin($einst, $lizenz, new Zugang($lizenz, $this->speicher(Schluessel::erzeugen('T')), $this->avv('avv_fehlt')));
		self::assertSame(Http::STATUS_FORBIDDEN, $ohne->pruefdienstAn(true)->getStatus(), 'ohne AVV nicht, auch mit Häkchen');
		$offen = $this->admin($einst, $lizenz, new Zugang($lizenz, $this->speicher(Schluessel::erzeugen('T')), $this->avv('avv_email_offen')));
		self::assertSame(Http::STATUS_FORBIDDEN, $offen->pruefdienstAn(true)->getStatus(), 'Adresse unbestätigt');
		$c = $this->admin($einst, $lizenz, new Zugang($lizenz, $this->speicher(Schluessel::erzeugen('T')), $this->avv(null)));
		self::assertSame(Http::STATUS_OK, $c->pruefdienstAn(false)->getStatus());
		$m = new \ReflectionMethod(AdminController::class, 'pruefdienstAn');
		self::assertNotEmpty($m->getAttributes(\OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired::class), 'Passwort nötig');
	}

	/** Die Zahl im Text muss zum Lizenzserver passen (lizenz-server/src/config/lizenz.php, dienste.pruefdienst.test). */
	public function testTagesgrenzeWieLizenzserver(): void {
		$datei = __DIR__ . '/../../../../../lizenz-server/src/config/lizenz.php';
		if (!is_file($datei)) {
			self::markTestSkipped('lizenz-server nicht im Arbeitsbaum');
		}
		$text = (string)file_get_contents($datei);
		self::assertSame(1, preg_match("/'dienste' => \\['pruefdienst' => \\[[^\\]]*'test' => (\\d+)\\]/", $text, $m), 'Eintrag gefunden');
		self::assertSame(Zugang::TEST_JE_TAG, (int)$m[1]);
	}

	private function admin(Einstellungen $einst, Lizenz $lizenz, Zugang $zugang): AdminController {
		$args = [];
		foreach ((new \ReflectionClass(AdminController::class))->getConstructor()?->getParameters() ?? [] as $p) {
			$typ = (string)$p->getType();
			$args[] = match ($typ) {
				Einstellungen::class => $einst,
				Lizenz::class => $lizenz,
				Zugang::class => $zugang,
				default => $this->createMock($typ),
			};
		}
		return new AdminController(...$args);
	}

	/** Einschalten per direktem Aufruf der Route im Test: 403, nichts gespeichert, keine Zustimmung vermerkt. */
	public function testEinschaltenImTestAbgelehnt(): void {
		$einst = $this->createMock(Einstellungen::class);
		$einst->expects(self::never())->method('pruefdienstSetzen');
		$lizenz = $this->lizenz('test', 'test');
		$zugang = new Zugang($lizenz, $this->speicher(Schluessel::erzeugen('T')));
		$args = [];
		foreach ((new \ReflectionClass(AdminController::class))->getConstructor()?->getParameters() ?? [] as $p) {
			$typ = (string)$p->getType();
			$args[] = match ($typ) {
				Einstellungen::class => $einst,
				Lizenz::class => $lizenz,
				Zugang::class => $zugang,
				default => $this->createMock($typ),
			};
		}
		$c = new AdminController(...$args);
		$r = $c->pruefdienstAn(true);
		self::assertSame(Http::STATUS_FORBIDDEN, $r->getStatus());
		self::assertSame('test_ohne_pruefdienst', $r->getData()['fehler'] ?? null);
	}

	/** W07: Plus-Seite zeigt den Prüfdienst im Test ohne Freigabe als eingeschränkt, sonst normal. */
	public function testPlusSeiteZeigtPruefdienstImTestEingeschraenkt(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$f = new Funktionen($l10n, $this->createMock(Plaetze::class), $this->speicher(Schluessel::erzeugen('T')));
		self::assertSame(['pruefdienst'], array_keys($f->eingeschraenkt($this->lizenz('test', 'test'))), 'Test ohne Freigabe');
		self::assertSame([], $f->eingeschraenkt($this->lizenz('test', 'test', true, true)), 'Test mit Freigabe (J1)');
		$plus = new Funktionen($l10n, $this->createMock(Plaetze::class), $this->speicher(Schluessel::erzeugen('E')));
		self::assertSame([], $plus->eingeschraenkt($this->lizenz('abo', 'e1')), 'Plus');
	}
}
