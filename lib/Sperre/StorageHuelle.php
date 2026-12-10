<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Sperre;

use OC\Files\Storage\Wrapper\Wrapper;
use OCP\Constants;
use OCP\Files\ForbiddenException;
use OCP\Files\Storage\IStorage;

/**
 * Speicher-Hülle: verweigert Ändern, Umbenennen, Verschieben und Löschen gesperrter Dateien (und von Ordnern, unter
 * denen gesperrte Dateien liegen) auf allen Wegen (Web, WebDAV, Sync, Apps, Versionen, Papierkorb).
 *
 * Nutzt die interne Klasse OC\Files\Storage\Wrapper\Wrapper wie files_lock und files_accesscontrol; je Nextcloud-
 * Version testen. Zweites Netz: Before*-Ereignisse (SperreListener).
 *
 * @psalm-suppress PropertyNotSetInConstructor
 * @psalm-api
 */
class StorageHuelle extends Wrapper {
	private SperrPruefer $pruefer;

	/**
	 * @param array{storage: IStorage, pruefer: SperrPruefer} $parameters
	 */
	public function __construct(array $parameters) {
		parent::__construct($parameters);
		$this->pruefer = $parameters['pruefer'];
	}

	/** fileid über den Cache des Speichers (bei Jails die echte fileid des Knotens) */
	private function dateiId(string $path): int {
		if (!$this->pruefer->gibtSperren()) {
			return -1;
		}
		return $this->getCache()->getId($path);
	}

	/** @throws ForbiddenException */
	private function schuetzeDatei(string $path): void {
		if ($this->pruefer->gesperrt($this->dateiId($path))) {
			throw new ForbiddenException($this->pruefer->meldung(), false);
		}
	}

	/** Datei selbst gesperrt oder (bei Ordnern) etwas darunter. @throws ForbiddenException */
	private function schuetzeBaum(string $path): void {
		$this->schuetzeBaumIn($this, $path);
	}

	/**
	 * Wie schuetzeBaum, für einen beliebigen Speicher (Quelle beim Verschieben zwischen Speichern).
	 * Ordner werden über ihre fileid geprüft, damit es nicht auf den Pfad im (gejailten) Speicher ankommt.
	 *
	 * @throws ForbiddenException
	 */
	private function schuetzeBaumIn(IStorage $speicher, string $path): void {
		if (!$this->pruefer->gibtSperren()) {
			return;
		}
		$id = $speicher->getCache()->getId($path);
		if ($id <= 0) {
			return;
		}
		if ($this->pruefer->gesperrt($id) || ($speicher->is_dir($path) && $this->pruefer->gesperrtUnter($id))) {
			throw new ForbiddenException($this->pruefer->meldung(), false);
		}
	}

	#[\Override]
	public function unlink(string $path): bool {
		// Manche Speicher löschen über unlink auch Ordner
		$this->schuetzeBaum($path);
		return parent::unlink($path);
	}

	#[\Override]
	public function rmdir(string $path): bool {
		$this->schuetzeBaum($path);
		return parent::rmdir($path);
	}

	#[\Override]
	public function rename(string $source, string $target): bool {
		$this->schuetzeBaum($source);
		if ($this->file_exists($target)) {
			$this->schuetzeBaum($target);
		}
		return parent::rename($source, $target);
	}

	#[\Override]
	public function copy(string $source, string $target): bool {
		if ($this->file_exists($target)) {
			$this->schuetzeBaum($target);
		}
		return parent::copy($source, $target);
	}

	#[\Override]
	public function copyFromStorage(IStorage $sourceStorage, string $sourceInternalPath, string $targetInternalPath): bool {
		if ($this->file_exists($targetInternalPath)) {
			$this->schuetzeBaum($targetInternalPath);
		}
		return parent::copyFromStorage($sourceStorage, $sourceInternalPath, $targetInternalPath);
	}

	#[\Override]
	public function moveFromStorage(IStorage $sourceStorage, string $sourceInternalPath, string $targetInternalPath): bool {
		// Verschieben aus einem anderen Speicher = Kopieren + Löschen an der Quelle (oder ein direktes rename, das die
		// Hülle der Quelle nie sieht): Quelle samt allem darunter vorher prüfen, sonst wäre der Ordner weg oder es bliebe
		// eine Kopie zurück, bevor die Hülle der Quelle das Löschen verweigert.
		$this->schuetzeBaumIn($sourceStorage, $sourceInternalPath);
		if ($this->file_exists($targetInternalPath)) {
			$this->schuetzeBaum($targetInternalPath);
		}
		return parent::moveFromStorage($sourceStorage, $sourceInternalPath, $targetInternalPath);
	}

	#[\Override]
	public function touch(string $path, ?int $mtime = null): bool {
		$this->schuetzeDatei($path);
		return parent::touch($path, $mtime);
	}

	#[\Override]
	public function file_put_contents(string $path, mixed $data): int|float|false {
		$this->schuetzeDatei($path);
		return parent::file_put_contents($path, $data);
	}

	#[\Override]
	public function fopen(string $path, string $mode) {
		if (strpbrk($mode, 'waxc+') !== false) {
			$this->schuetzeDatei($path);
		}
		return parent::fopen($path, $mode);
	}

	#[\Override]
	public function writeStream(string $path, $stream, ?int $size = null): int {
		$this->schuetzeDatei($path);
		return parent::writeStream($path, $stream, $size);
	}

	#[\Override]
	public function getPermissions(string $path): int {
		$p = parent::getPermissions($path);
		$id = $this->dateiId($path);
		if ($this->pruefer->gesperrt($id)) {
			$p &= ~(Constants::PERMISSION_UPDATE | Constants::PERMISSION_DELETE);
		}
		return $p;
	}

	#[\Override]
	public function isUpdatable(string $path): bool {
		$id = $this->dateiId($path);
		return !$this->pruefer->gesperrt($id) && parent::isUpdatable($path);
	}

	#[\Override]
	public function isDeletable(string $path): bool {
		$id = $this->dateiId($path);
		return !$this->pruefer->gesperrt($id) && parent::isDeletable($path);
	}
}
