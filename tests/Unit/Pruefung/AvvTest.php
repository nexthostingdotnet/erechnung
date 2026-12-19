<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Pruefung;

use OCA\ERechnung\Controller\AdminController;
use OCA\ERechnung\Controller\AvvController;
use OCA\ERechnung\Lizenz\Client;
use OCA\ERechnung\Lizenz\Instanz;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Lizenz\Schluessel;
use OCA\ERechnung\Lizenz\Speicher;
use OCA\ERechnung\Pruefung\AvvDienst;
use OCA\ERechnung\Pruefung\AvvFehler;
use OCA\ERechnung\Pruefung\AvvSpeicher;
use OCA\ERechnung\Pruefung\DienstClient;
use OCA\ERechnung\Pruefung\Zugang;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Tests\Unit\Lizenz\LizenzTestCase;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;

/**
 * AVV Prüfdienst in der App (ANFORDERUNGEN 8, Tests 8–12 angepasst an VORSITZ-2): Abschluss gegen einen Test-Lizenzserver
 * mit Zweckzeile nh-lizenz-avv-v1, Kopie mit Werten und gültiger Signatur, ohne Vertrag geht nichts hinaus, Einschalten
 * nur mit Vertrag und bestätigter Adresse, Routen nur für echte Admins, Nachweis überlebt Updates.
 */
class AvvTest extends LizenzTestCase {
	private const VORLAGE = "# Vertrag zur Auftragsverarbeitung\n\n## § 1 Parteien\n\n**Verantwortlicher:** {{verantwortlicher_name}}\nE-Mail: {{verantwortlicher_email}}\n\n"
		. "1. Nachweis {{nachweis_id}}\n2. Abschluss {{abschluss_zeit}}\n\nLetzter Satz des vollständigen Textes.\n";

	private bool $bestaetigt = false;
	private string $zweck = 'nh-lizenz-avv-v1';
	/** @var list<array{0: string, 1: array<string, mixed>}> */
	private array $avvAufrufe = [];

	private function avvDaten(array $f, array $mehr): array {
		return ['v' => 1, 'typ' => 'avv', 'gueltig' => true, 'grund' => null, 'app' => 'erechnung', 'instanz' => $f['instanz'], 'kennung' => $f['kennung'],
			'schluessel_fp' => Schluessel::fingerabdruck((string)$f['schluessel']), 'nonce' => $f['nonce'], 'ausgestellt' => self::zeit($this->jetzt)] + $mehr;
	}

	/** Test-Lizenzserver für die AVV-Endpunkte (wie lizenz-server Avv.php). */
	private function http(?int &$posts = null): IClientService {
		$posts = 0;
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(function (string $url, array $o) use (&$posts): IResponse {
			$posts++;
			$f = json_decode((string)$o['body'], true);
			$e = basename($url);
			$this->avvAufrufe[] = [$e, $f];
			$sha = hash('sha256', self::VORLAGE);
			$d = match ($e) {
				'avvtext' => $this->avvDaten($f, ['fassung' => '1.0', 'datum' => '2026-12-19', 'sprache' => $f['sprache'], 'sha256' => $sha, 'bytes' => strlen(self::VORLAGE), 'massgeblich' => 'de']),
				'avvabschluss' => $this->avvDaten($f, ['nachweis_id' => 'AVV-ABCDEFGH2345', 'zeit' => '2026-12-19T10:00:00Z', 'fassung' => $f['fassung'], 'sprache' => $f['sprache'],
					'sha256' => $f['sha256'], 'email_bestaetigt' => false, 'ende' => null, 'name' => $f['name'], 'land' => $f['land'], 'email' => $f['email'],
					'anschrift' => $f['anschrift'], 'dsb' => $f['dsb'], 'vertreter' => $f['vertreter'], 'rolle' => $f['rolle'], 'auftraggeber' => $f['auftraggeber'], 'adresse' => $f['adresse']]),
				'avvstand' => $this->avvDaten($f, ['nachweis_id' => 'AVV-ABCDEFGH2345', 'fassung' => '1.0', 'zeit' => '2026-12-19T10:00:00Z', 'ende' => null, 'ende_grund' => null,
					'email_bestaetigt' => $this->bestaetigt, 'email_maskiert' => 'd…@muster.example', 'email_frist_bis' => '2027-01-18T10:00:00Z', 'mail_versandt' => true,
					'mail_fehler' => false, 'aktuelle_fassung' => '1.0', 'alte_fassung_bis' => null, 'pflicht' => true]),
				'avvende' => $this->avvDaten($f, ['nachweis_id' => $f['nachweis_id'], 'ende' => '2026-12-20T10:00:00Z', 'ende_grund' => 'kunde']),
				default => throw new \RuntimeException('Endpunkt ' . $e),
			};
			$json = $this->umschlag($d, $this->zweck);
			if ($e === 'avvtext') {
				$json['text'] = self::VORLAGE;
			}
			$r = $this->createMock(IResponse::class);
			$r->method('getStatusCode')->willReturn(200);
			$r->method('getBody')->willReturn((string)json_encode($json));
			return $r;
		});
		$s = $this->createMock(IClientService::class);
		$s->method('newClient')->willReturn($client);
		return $s;
	}

	/** @return array{0: AvvDienst, 1: AvvSpeicher} */
	private function avv(?IClientService $http = null): array {
		$speicher = $this->speicher();
		$this->ablage[Speicher::SCHLUESSEL] = [Schluessel::erzeugen('T'), true];
		[$dienst] = $this->dienst();
		$avvSpeicher = new AvvSpeicher($this->appConfig());
		$client = $this->createMock(Client::class);
		$client->method('basis')->willReturn('https://lizenz.nexthosting.net/api/v1/');
		return [new AvvDienst($client, $dienst, $speicher, $this->schluessel(), $http ?? $this->http(), $avvSpeicher, $this->config()), $avvSpeicher];
	}

	private function eingabe(array $mehr = []): array {
		return $mehr + ['fassung' => '1.0', 'sprache' => 'de', 'sha256' => hash('sha256', self::VORLAGE), 'name' => 'Muster GmbH', 'land' => 'DE',
			'email' => 'datenschutz@muster.example', 'anschrift' => "Musterweg 1\n01067 Dresden", 'dsb' => '', 'vertreter' => '', 'rolle' => 'verantwortlicher',
			'auftraggeber' => '', 'gelesen' => true, 'vertretung_beruflich' => true, 'genehmigung' => false];
	}

	private function testLizenz(): Lizenz {
		$l = $this->createMock(Lizenz::class);
		$l->method('hat')->willReturn(true); // pruefdienst + pruefdienst_test (J1-Freigabe)
		$l->method('art')->willReturn('test');
		$l->method('stufe')->willReturn('test');
		return $l;
	}

	private function testSpeicher(): Speicher {
		$s = $this->createMock(Speicher::class);
		$s->method('schluessel')->willReturn(Schluessel::erzeugen('T'));
		$s->method('instanz')->willReturn('instanz');
		return $s;
	}

	// ---------------------------------------------------------------- 10, 12: Abschluss, Kopie, Signatur

	public function testAbschlussKopieUndSignatur(): void {
		[$d, $s] = $this->avv();
		$t = $d->text('de');
		self::assertSame(['1.0', 'de', hash('sha256', self::VORLAGE)], [$t['fassung'], $t['sprache'], $t['sha256']]);
		$n = $d->abschluss($this->eingabe(), 'admin');
		self::assertSame('AVV-ABCDEFGH2345', $n['nachweis_id']);
		// bestaetiger ist nie die uid, passwort_bestaetigt kommt vom Attribut der Route
		$f = array_values(array_filter($this->avvAufrufe, fn (array $a): bool => $a[0] === 'avvabschluss'))[0][1];
		self::assertNotSame('admin', $f['bestaetiger']);
		self::assertStringNotContainsString('admin', $f['bestaetiger']);
		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $f['bestaetiger']);
		self::assertTrue($f['passwort_bestaetigt']);
		self::assertArrayNotHasKey('uid', $f);
		// Kopie: Nachweis-ID, Fassung, Name, E-Mail, Zeit, vollständiger Text
		$html = (string)$d->kopie();
		foreach (['AVV-ABCDEFGH2345', 'Fassung 1.0', 'Muster GmbH', 'datenschutz@muster.example', '2026-12-19T10:00:00Z', 'Letzter Satz des vollständigen Textes.', '<strong>Verantwortlicher:</strong>'] as $teil) {
			self::assertStringContainsString($teil, $html);
		}
		self::assertStringNotContainsString('{{', $html);
		self::assertTrue($d->nachweisSignaturGueltig());
		// verfälschter Nachweis: Signatur ungültig
		$n = $s->nachweis();
		$n['umschlag']['daten'] = Instanz::b64url('{"typ":"avv","app":"erechnung"}');
		$s->nachweisSetzen($n);
		self::assertFalse($d->nachweisSignaturGueltig());
	}

	public function testWerteWerdenMaskiert(): void {
		[$d] = $this->avv();
		$d->text('de');
		$d->abschluss($this->eingabe(['name' => '<script>alert(1)</script> GmbH']), 'admin');
		$html = (string)$d->kopie();
		self::assertStringNotContainsString('<script>alert', $html);
		self::assertStringContainsString('&lt;script&gt;', $html);
	}

	/** Eine Lizenzantwort (anderer Zweck) gilt nicht als AVV-Antwort; nichts wird gespeichert. */
	public function testAndereZweckzeileVerworfen(): void {
		$this->zweck = 'nh-lizenz-antwort-v1';
		[$d, $s] = $this->avv();
		try {
			$d->text('de');
			self::fail('Signatur mit falschem Zweck angenommen');
		} catch (AvvFehler $e) {
			self::assertSame('signatur', $e->grund);
		}
		self::assertNull($s->text('1.0', 'de'));
	}

	// ---------------------------------------------------------------- 9: ohne AVV geht nichts hinaus

	public function testOhneAvvSendetDerClientNichts(): void {
		[$d, $s] = $this->avv();
		$zugang = new Zugang($this->testLizenz(), $this->testSpeicher(), $s);
		self::assertTrue($zugang->avvNoetig());
		self::assertSame('avv_fehlt', $zugang->avvGrund());

		$posts = 0;
		$pd = $this->createMock(IClient::class);
		$pd->expects(self::never())->method('post');
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($pd);
		$e = $this->createMock(Einstellungen::class);
		$e->method('pruefdienstUrl')->willReturn('https://pruefung.nexthosting.net');
		$client = new DienstClient($http, $e, $this->testSpeicher(), $this->createMock(IAppManager::class), $zugang);
		self::assertSame(['avv_fehlt', false], [$client->pruefe('<Invoice/>')['fehler'] ?? null, $client->pruefe('<Invoice/>')['wiederholen'] ?? true]);

		// geschlossen, Adresse unbestätigt
		$d->text('de');
		$d->abschluss($this->eingabe(), 'admin');
		$d->stand();
		self::assertSame('avv_email_offen', $zugang->avvGrund());
		self::assertSame('avv_email_offen', $client->pruefe('<Invoice/>')['fehler'] ?? null);
		// bestätigt
		$this->bestaetigt = true;
		$d->stand();
		self::assertNull($zugang->avvGrund());
		// beendet: sofort wieder gesperrt, Kopie bleibt
		$d->ende();
		self::assertSame('avv_fehlt', $zugang->avvGrund());
		self::assertStringContainsString('Beendet am 2026-12-20T10:00:00Z', (string)$d->kopie());
	}

	/** Plus ohne Pflicht des Lizenzservers: wie bisher, kein AVV nötig. */
	public function testPlusOhnePflicht(): void {
		[, $s] = $this->avv();
		$l = $this->createMock(Lizenz::class);
		$l->method('hat')->willReturnCallback(fn (string $f): bool => $f === 'pruefdienst');
		$l->method('art')->willReturn('abo');
		$l->method('stufe')->willReturn('e1');
		$sp = $this->createMock(Speicher::class);
		$sp->method('schluessel')->willReturn(Schluessel::erzeugen('E'));
		$z = new Zugang($l, $sp, $s);
		self::assertFalse($z->avvNoetig());
		self::assertNull($z->avvGrund());
		// Server meldet die Pflicht (NH_LIZENZ_AVV_PFLICHT_PLUS): jetzt nötig
		$s->standSetzen(['pflicht' => true]);
		self::assertTrue($z->avvNoetig());
		self::assertSame('avv_fehlt', $z->avvGrund());
	}

	// ---------------------------------------------------------------- 9: Einschalten ohne Nachweis

	public function testEinschaltenOhneNachweisAvvFehlt(): void {
		[$d, $s] = $this->avv();
		$einst = $this->createMock(Einstellungen::class);
		$einst->expects(self::once())->method('pruefdienstSetzen')->with(true);
		$zugang = new Zugang($this->testLizenz(), $this->testSpeicher(), $s);
		$c = $this->admin($einst, $zugang, $s);
		$r = $c->pruefdienstAn(true);
		self::assertSame([Http::STATUS_FORBIDDEN, 'avv_fehlt'], [$r->getStatus(), $r->getData()['fehler'] ?? null], 'Häkchen allein reicht nicht');
		$d->text('de');
		$d->abschluss($this->eingabe(), 'admin');
		$d->stand();
		self::assertSame('avv_email_offen', $c->pruefdienstAn(true)->getData()['fehler'] ?? null);
		$this->bestaetigt = true;
		$d->stand();
		self::assertSame(Http::STATUS_OK, $c->pruefdienstAn(false)->getStatus(), 'mit Vertrag ohne Häkchen');
	}

	private function admin(Einstellungen $einst, Zugang $zugang, AvvSpeicher $s): AdminController {
		$args = [];
		foreach ((new \ReflectionClass(AdminController::class))->getConstructor()?->getParameters() ?? [] as $p) {
			$typ = (string)$p->getType();
			$args[] = match ($typ) {
				Einstellungen::class => $einst,
				Zugang::class => $zugang,
				AvvSpeicher::class => $s,
				default => $this->createMock($typ),
			};
		}
		return new AdminController(...$args);
	}

	// ---------------------------------------------------------------- 8: nur echte Admins, Passwort

	public function testRoutenNurFuerEchteAdmins(): void {
		$routen = 0;
		foreach ((new \ReflectionClass(AvvController::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
			if ($m->getAttributes(FrontpageRoute::class) === []) {
				continue;
			}
			$routen++;
			self::assertSame([], $m->getAttributes(AuthorizedAdminSetting::class), $m->getName() . ': nicht für delegierte Admins');
			self::assertSame([], $m->getAttributes(NoAdminRequired::class), $m->getName());
		}
		self::assertSame(6, $routen);
		foreach (['abschluss', 'ende'] as $name) {
			self::assertNotEmpty((new \ReflectionMethod(AvvController::class, $name))->getAttributes(PasswordConfirmationRequired::class), $name);
		}
		self::assertNotEmpty((new \ReflectionMethod(AdminController::class, 'pruefdienstAn'))->getAttributes(PasswordConfirmationRequired::class));
	}

	// ---------------------------------------------------------------- 11: Nachweis überlebt Updates

	public function testNachweisUeberlebtUpdates(): void {
		// Kein Update-Schritt (Migration, Reparatur, Lizenz-Aufräumen) löscht die avv_-Schlüssel
		foreach (Speicher::ALLE as $k) {
			self::assertStringStartsNotWith('avv_', $k);
		}
		$lib = __DIR__ . '/../../../lib';
		$dateien = array_merge(glob($lib . '/Migration/*.php') ?: [], [$lib . '/Lizenz/Aufraeumen.php']);
		foreach ($dateien as $datei) {
			$t = (string)file_get_contents($datei);
			self::assertStringNotContainsString('avv_', $t, basename($datei));
			self::assertDoesNotMatchRegularExpression('/getKeys\(/', $t, basename($datei) . ' räumt alle Schlüssel ab');
		}
		// gespeichert wird in appconfig (bleibt beim Versionswechsel), lazy
		[$d, $s] = $this->avv();
		$d->text('de');
		$d->abschluss($this->eingabe(), 'admin');
		self::assertArrayHasKey(AvvSpeicher::NACHWEIS, $this->ablage);
		self::assertSame('AVV-ABCDEFGH2345', (new AvvSpeicher($this->appConfig()))->nachweis()['nachweis_id'] ?? null);
		self::assertArrayHasKey('avv_text_1_0_de', $this->ablage);
	}
}
