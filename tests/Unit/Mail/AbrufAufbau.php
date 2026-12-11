<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Mail;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Db\Mail;
use OCA\ERechnung\Db\MailMapper;
use OCA\ERechnung\Db\Postfach;
use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Mail\Abruf;
use OCA\ERechnung\Mail\Fabrik;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\VerlaufService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\NullLogger;

/**
 * Abruf mit Datenbank, Dateien, Verarbeitung und Benachrichtigungen im Speicher (für Unit- und Dovecot-Tests).
 * Echte Teile: Abruf, Mime und – je nach Test – Fabrik/ImapZugriff.
 */
trait AbrufAufbau {
	protected Postfach $pf;
	/** @var array<int, Mail> */
	protected array $mailZeilen = [];
	/** @var list<array{0: string, 1: string, 2: int|null}> Name, Inhalt, mail_id */
	protected array $abgelegt = [];
	/** @var list<array{0: string, 1: string}> */
	protected array $emls = [];
	/** @var list<array{0: string, 1: array<string, scalar|null>}> */
	protected array $meldungen = [];
	/** @var list<string> */
	protected array $entfernt = [];
	/** @var list<array{0: string, 1: string|null}> */
	protected array $verlaufEintraege = [];
	protected bool $plus = true;
	protected bool $gesperrt = false;
	protected bool $verarbeitungWirft = false;
	protected bool $besitzerGeloescht = false;
	protected int $mailId = 0;
	protected int $merkerId = 0;
	/** @var array{anzahl: int, mb: int} */
	protected array $tagesgrenze = ['anzahl' => Einstellungen::MAIL_TAGESGRENZE_ANZAHL, 'mb' => Einstellungen::MAIL_TAGESGRENZE_MB];
	/** @var array<int, array{tag: string, anzahl: int, bytes: int, gemeldet: bool}> */
	protected array $verbrauch = [];

	protected function postfach(array $werte = []): Postfach {
		$pf = new Postfach();
		$pf->setId(5);
		$pf->setAblageId(2);
		$pf->setName('Eingang');
		$pf->setHost('imap.example.com');
		$pf->setPort(993);
		$pf->setTls('ssl');
		$pf->setBenutzer('rechnung@firma.example');
		$pf->setPasswortEnc('enc');
		$pf->setOrdner('INBOX');
		$pf->setNachAbruf('gelesen');
		$pf->setZielOrdner(null);
		$pf->setEmlAblegen(0);
		foreach ($werte as $k => $v) {
			$pf->{'set' . ucfirst($k)}($v);
		}
		return $pf;
	}

	protected function abruf(Fabrik $fabrik): Abruf {
		$pm = $this->createMock(PostfachMapper::class);
		$pm->method('finde')->willReturnCallback(fn (int $id): ?Postfach => $id === $this->pf->getId() ? $this->pf : null);
		$pm->method('alle')->willReturnCallback(fn (): array => [$this->pf]);
		$pm->method('update')->willReturnArgument(0);

		$mm = $this->createMock(MailMapper::class);
		$mm->method('insert')->willReturnCallback(function (Mail $m): Mail {
			// Merker (Sicherheit-3 Nr. 71) bekommen eigene Nummern, damit die Nummern der Mails gleich bleiben
			$m->setId($m->getStatus() === 'in_arbeit' ? 1000 + (++$this->merkerId) : ++$this->mailId);
			$this->mailZeilen[$m->getId()] = $m;
			return $m;
		});
		$mm->method('update')->willReturnArgument(0);
		$mm->method('delete')->willReturnCallback(function (Mail $m): Mail {
			unset($this->mailZeilen[$m->getId()]);
			return $m;
		});
		$mm->method('mitHash')->willReturnCallback(function (int $pfId, string $hash): ?Mail {
			foreach ($this->mailZeilen as $m) {
				if ($m->getPostfachId() === $pfId && $m->getMsgidHash() === $hash) {
					return $m;
				}
			}
			return null;
		});
		$mm->method('mitStatus')->willReturnCallback(fn (int $pfId, string $status): array => array_values(array_filter(
			$this->mailZeilen, static fn (Mail $m): bool => $m->getPostfachId() === $pfId && $m->getStatus() === $status)));
		$mm->method('loescheMerker')->willReturnCallback(function (int $pfId, array $stati): int {
			$n = 0;
			foreach ($this->mailZeilen as $id => $m) {
				if ($m->getPostfachId() === $pfId && in_array($m->getStatus(), $stati, true)) {
					unset($this->mailZeilen[$id]);
					$n++;
				}
			}
			return $n;
		});

		$ablage = new Ablage();
		$ablage->setId(2);
		$ablage->setBesitzerUid('buchhaltung');
		$nutzer = $this->createMock(IUserManager::class);
		$nutzer->method('userExists')->willReturnCallback(fn (string $uid): bool => $uid === 'buchhaltung' && !$this->besitzerGeloescht);
		$am = $this->createMock(AblageMapper::class);
		$am->method('finde')->willReturnCallback(static fn (int $id): ?Ablage => $id === 2 ? $ablage : null);

		$v = $this->createMock(Verarbeitung::class);
		$v->method('ablegenUndVerarbeiten')->willReturnCallback(function (Ablage $a, string $name, string $bytes, string $quelle, ?int $mailId) {
			if ($this->verarbeitungWirft) {
				throw new \RuntimeException('Platte voll');
			}
			$this->abgelegt[] = [$name, $bytes, $mailId];
			return null;
		});

		$emlOrdner = $this->createMock(Folder::class);
		$emlOrdner->method('newFile')->willReturnCallback(function (string $name, $inhalt): File {
			$this->emls[] = [$name, (string)$inhalt];
			$f = $this->createMock(File::class);
			$f->method('getId')->willReturn(900 + count($this->emls));
			return $f;
		});
		$o = $this->createMock(Ordner::class);
		$o->method('eingang')->willReturn($this->createMock(Folder::class));
		$o->method('unterordner')->willReturn($emlOrdner);
		$o->method('freierName')->willReturnArgument(1);

		$sperren = $this->createMock(ILockingProvider::class);
		$sperren->method('acquireLock')->willReturnCallback(function (): void {
			if ($this->gesperrt) {
				throw new LockedException('erechnung/postfach/5');
			}
		});

		$lizenz = $this->createMock(Lizenz::class);
		$lizenz->method('hat')->willReturnCallback(fn (string $f): bool => $this->plus && $f === 'mail');

		$melder = $this->createMock(Melder::class);
		$melder->method('anAdmins')->willReturnCallback(function (string $b, array $d): void {
			$this->meldungen[] = [$b, $d];
		});
		$melder->method('entferne')->willReturnCallback(function (string $typ, string $id, ?string $betreff = null): void {
			$this->entfernt[] = $typ . ':' . $id . ($betreff === null ? '' : ':' . $betreff);
		});

		$verlauf = $this->createMock(VerlaufService::class);
		$verlauf->method('schreibe')->willReturnCallback(function (int $a, ?int $b, ?string $uid, string $aktion, ?string $alt = null, ?string $neu = null, ?string $notiz = null): void {
			$this->verlaufEintraege[] = [$aktion, $notiz];
		});

		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(1765400000);

		$einstellungen = $this->createMock(Einstellungen::class);
		$einstellungen->method('mailTagesgrenze')->willReturnCallback(fn (): array => $this->tagesgrenze);
		$einstellungen->method('mailVerbrauch')->willReturnCallback(fn (int $pfId, string $tag): array => ($this->verbrauch[$pfId]['tag'] ?? null) === $tag
			? $this->verbrauch[$pfId] : ['tag' => $tag, 'anzahl' => 0, 'bytes' => 0, 'gemeldet' => false]);
		$einstellungen->method('mailVerbrauchSetzen')->willReturnCallback(function (int $pfId, array $v): void {
			$this->verbrauch[$pfId] = $v;
		});

		return new Abruf($pm, $mm, $am, $v, $o, $fabrik, $sperren, $lizenz, $melder, $verlauf, $zeit, new NullLogger(), $nutzer, $einstellungen);
	}

	/** @return array<string, int> Status => Anzahl */
	protected function stati(): array {
		$aus = [];
		foreach ($this->mailZeilen as $m) {
			$aus[$m->getStatus()] = ($aus[$m->getStatus()] ?? 0) + 1;
		}
		ksort($aus);
		return $aus;
	}
}
