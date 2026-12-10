<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Service;

use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Eingang\Ordner;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;

/** Ordner::datei gibt nur Dateien unter dem Eingangs- oder Ablageordner heraus. */
class OrdnerDateiTest extends TestCase {
	private function ordner(): Ordner {
		$knoten = [
			10 => $this->knoten(Folder::class, '/chef/files/E-Rechnungen/Firma/Eingang'),
			11 => $this->knoten(Folder::class, '/chef/files/E-Rechnungen/Firma/Ablage'),
			20 => $this->knoten(File::class, '/chef/files/E-Rechnungen/Firma/Eingang/r.xml'),
			21 => $this->knoten(File::class, '/chef/files/E-Rechnungen/Firma/Ablage/2026/r.xml'),
			22 => $this->knoten(File::class, '/chef/files/Privat/gehalt.pdf'),
			23 => $this->knoten(File::class, '/chef/files/E-Rechnungen/Firma/Eingang-alt/x.xml'),
		];
		$home = $this->createMock(Folder::class);
		$home->method('getFirstNodeById')->willReturnCallback(static fn (int $id): ?Node => $knoten[$id] ?? null);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('chef')->willReturn($home);
		return new Ordner($root);
	}

	/** @param class-string<Node> $typ */
	private function knoten(string $typ, string $pfad): Node {
		$n = $this->createMock($typ);
		$n->method('getPath')->willReturn($pfad);
		return $n;
	}

	public function testNurUnterEingangOderAblage(): void {
		$a = new Ablage();
		$a->setBesitzerUid('chef');
		$a->setEingangFileId(10);
		$a->setAblageFileId(11);
		$o = $this->ordner();
		self::assertNotNull($o->datei($a, 20));
		self::assertNotNull($o->datei($a, 21));
		self::assertNull($o->datei($a, 22), 'andere Datei des Besitzers');
		self::assertNull($o->datei($a, 23), 'Nachbarordner mit gleichem Namensanfang');
		self::assertNull($o->datei($a, 10), 'Ordner ist keine Datei');
		self::assertNull($o->datei($a, 99));
	}
}
