<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Controller;

use OCA\ERechnung\Controller\RechnungController;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Db\Bericht;
use OCA\ERechnung\Db\BerichtMapper;
use OCA\ERechnung\Pruefung\BerichtService;
use OCA\ERechnung\Service\Freigabe;
use OCA\ERechnung\Service\Rechte;
use OCA\ERechnung\Tests\Unit\Leser\RechnungsLeserTest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IAttributes;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RechnungControllerTest extends TestCase {
	private BerichtService&MockObject $berichtService;
	private BelegMapper&MockObject $belege;
	private AblageMapper&MockObject $ablagen;
	private Rechte&MockObject $rechte;
	private BerichtMapper&MockObject $berichte;

	protected function setUp(): void {
		$this->berichtService = $this->createMock(BerichtService::class);
		$this->belege = $this->createMock(BelegMapper::class);
		$this->ablagen = $this->createMock(AblageMapper::class);
		$this->rechte = $this->createMock(Rechte::class);
		$this->berichte = $this->createMock(BerichtMapper::class);
	}

	/** @param ?bool $download null = keine Freigabe, sonst Freigabe mit permissions.download */
	private function datei(?bool $download): File&MockObject {
		if ($download === null) {
			$s = $this->createMock(IStorage::class);
			$s->method('instanceOfStorage')->willReturn(false);
		} else {
			$attr = $this->createMock(IAttributes::class);
			$attr->method('getAttribute')->willReturnCallback(static fn (string $scope, string $key): ?bool => $scope === 'permissions' && $key === 'download' ? $download : null);
			$share = $this->createMock(IShare::class);
			$share->method('getAttributes')->willReturn($attr);
			$s = $this->createMock(ISharedStorage::class);
			$s->method('instanceOfStorage')->willReturnCallback(static fn (string $k): bool => $k === ISharedStorage::class);
			$s->method('getShare')->willReturn($share);
		}
		$d = $this->createMock(File::class);
		$d->method('getId')->willReturn(9);
		$d->method('getName')->willReturn('r.xml');
		$d->method('isReadable')->willReturn(true);
		$d->method('getSize')->willReturn(100);
		$d->method('getStorage')->willReturn($s);
		$d->method('getContent')->willReturn((string)file_get_contents(__DIR__ . '/../../daten/cii-einfach.xml'));
		return $d;
	}

	private function controller(File $d): RechnungController {
		$u = $this->createMock(IUser::class);
		$u->method('getUID')->willReturn('lea');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($u);
		$ordner = $this->createMock(Folder::class);
		$ordner->method('getFirstNodeById')->willReturn($d);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($ordner);
		return new RechnungController($this->createMock(IRequest::class), $session, $root, RechnungsLeserTest::leser(),
			$this->berichte, $this->berichtService, $this->belege, $this->ablagen, $this->rechte);
	}

	public function testFreigabeHelfer(): void {
		self::assertTrue(Freigabe::downloadErlaubt($this->datei(null)));
		self::assertTrue(Freigabe::downloadErlaubt($this->datei(true)));
		self::assertFalse(Freigabe::downloadErlaubt($this->datei(false)));
	}

	/** M2: Freigabe mit „Download verhindern“ – Ansicht ja, aber kein Roh-XML, keine Anhänge, keine Prüfung. */
	public function testDownloadVerhindertGibtNichtsHeraus(): void {
		$c = $this->controller($this->datei(false));
		$z = $c->zeige(9);
		self::assertSame(Http::STATUS_OK, $z->getStatus());
		self::assertNull($z->getData()['xml']);
		self::assertFalse($z->getData()['download']);
		self::assertNotNull($z->getData()['rechnung']);
		self::assertSame(Http::STATUS_NOT_FOUND, $c->anhang(9, 0)->getStatus());
		$this->berichtService->expects(self::never())->method('pruefeDatei');
		self::assertSame(Http::STATUS_NOT_FOUND, $c->pruefen(9)->getStatus());
	}

	public function testOhneEinschraenkungMitXml(): void {
		$z = $this->controller($this->datei(true))->zeige(9);
		self::assertIsString($z->getData()['xml']);
		self::assertTrue($z->getData()['download']);
	}

	/** Sicherheit-6 Nr. 134: Der Bericht hängt an der Datei-ID; passt er nicht zum aktuellen XML, heißt er „veraltet“. */
	public function testBerichtZuAnderemInhaltIstVeraltet(): void {
		$xml = (string)file_get_contents(__DIR__ . '/../../daten/cii-einfach.xml');
		$passend = new Bericht();
		$passend->setXmlSha256(hash('sha256', $xml));
		$alt = new Bericht();
		$alt->setXmlSha256(hash('sha256', 'früherer Inhalt'));
		$this->berichte->method('letzterFuerDatei')->willReturnOnConsecutiveCalls($passend, $alt);
		$c = $this->controller($this->datei(null));
		self::assertFalse($c->zeige(9)->getData()['bericht']['veraltet']);
		self::assertTrue($c->zeige(9)->getData()['bericht']['veraltet']);
	}

	/** Prüfen über die Datei: Beleg nur mitgeben (Prüfergebnis/Verlauf ändern), wenn der Nutzer dort prüfen darf. */
	public function testPruefenHaengtBelegNurMitPruefrechtAn(): void {
		$b = new Beleg();
		$b->setAblageId(3);
		$a = new Ablage();
		$a->setId(3);
		$this->belege->method('mitDatei')->willReturn($b);
		$this->ablagen->method('finde')->willReturn($a);
		$this->rechte->method('darf')->willReturnCallback(static fn (string $uid, Ablage $x, string $aktion): bool => $aktion === 'lesen');
		$this->berichtService->expects(self::once())->method('pruefeDatei')
			->with(self::anything(), null, 'lea')
			->willReturn(['status' => 'fehler', 'fehler' => 'dienst_aus', 'wiederholen' => false]);
		$r = $this->controller($this->datei(null))->pruefen(9);
		self::assertInstanceOf(JSONResponse::class, $r);
		self::assertSame(Http::STATUS_CONFLICT, $r->getStatus());
	}

	public function testPruefenMitPruefrechtHaengtBelegAn(): void {
		$b = new Beleg();
		$b->setAblageId(3);
		$a = new Ablage();
		$a->setId(3);
		$this->belege->method('mitDatei')->willReturn($b);
		$this->ablagen->method('finde')->willReturn($a);
		$this->rechte->method('darf')->willReturn(true);
		$this->berichtService->expects(self::once())->method('pruefeDatei')
			->with(self::anything(), $b, 'lea')
			->willReturn(['status' => 'fehler', 'fehler' => 'dienst_aus', 'wiederholen' => false]);
		$this->controller($this->datei(null))->pruefen(9);
	}
}
