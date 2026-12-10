<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

// Laufzeit-Ersatz (nur Unit-Tests) für die interne Nextcloud-Klasse OC\Files\Storage\Wrapper\Wrapper: reicht jeden
// Aufruf an den umhüllten Speicher durch, wie das Original.

namespace OC\Files\Storage\Wrapper;

use OCP\Files\Cache\ICache;
use OCP\Files\Storage\IStorage;

if (!class_exists(Wrapper::class)) {
	class Wrapper implements IStorage {
		protected IStorage $storage;

		/** @param array{storage: IStorage, ...} $parameters */
		public function __construct(array $parameters) {
			$this->storage = $parameters['storage'];
		}

		public function getWrapperStorage(): IStorage {
			return $this->storage;
		}

		public function getCache(string $path = '', ?IStorage $storage = null): ICache {
			return $this->storage->getCache($path, $storage);
		}

		public function is_dir(string $path): bool {
			return $this->storage->is_dir($path);
		}

		public function file_exists(string $path): bool {
			return $this->storage->file_exists($path);
		}

		public function mkdir(string $path): bool {
			return $this->storage->mkdir($path);
		}

		public function rmdir(string $path): bool {
			return $this->storage->rmdir($path);
		}

		public function unlink(string $path): bool {
			return $this->storage->unlink($path);
		}

		public function rename(string $source, string $target): bool {
			return $this->storage->rename($source, $target);
		}

		public function copy(string $source, string $target): bool {
			return $this->storage->copy($source, $target);
		}

		public function copyFromStorage(IStorage $sourceStorage, string $sourceInternalPath, string $targetInternalPath): bool {
			return $this->storage->copyFromStorage($sourceStorage, $sourceInternalPath, $targetInternalPath);
		}

		public function moveFromStorage(IStorage $sourceStorage, string $sourceInternalPath, string $targetInternalPath): bool {
			return $this->storage->moveFromStorage($sourceStorage, $sourceInternalPath, $targetInternalPath);
		}

		public function touch(string $path, ?int $mtime = null): bool {
			return $this->storage->touch($path, $mtime);
		}

		public function file_put_contents(string $path, mixed $data): int|float|false {
			return $this->storage->file_put_contents($path, $data);
		}

		/** @return resource|false */
		public function fopen(string $path, string $mode) {
			return $this->storage->fopen($path, $mode);
		}

		/** @param resource $stream */
		public function writeStream(string $path, $stream, ?int $size = null): int {
			return 0;
		}

		public function getPermissions(string $path): int {
			return $this->storage->getPermissions($path);
		}

		public function isUpdatable(string $path): bool {
			return $this->storage->isUpdatable($path);
		}

		public function isDeletable(string $path): bool {
			return $this->storage->isDeletable($path);
		}

		// Übrige Methoden von IStorage: nur durchreichen

		public function getId() {
			return $this->storage->getId();
		}

		public function opendir(string $path) {
			return $this->storage->opendir($path);
		}

		public function is_file(string $path) {
			return $this->storage->is_file($path);
		}

		public function stat(string $path) {
			return $this->storage->stat($path);
		}

		public function filetype(string $path) {
			return $this->storage->filetype($path);
		}

		public function filesize(string $path) {
			return $this->storage->filesize($path);
		}

		public function isCreatable(string $path) {
			return $this->storage->isCreatable($path);
		}

		public function isReadable(string $path) {
			return $this->storage->isReadable($path);
		}

		public function isSharable(string $path) {
			return $this->storage->isSharable($path);
		}

		public function filemtime(string $path) {
			return $this->storage->filemtime($path);
		}

		public function file_get_contents(string $path) {
			return $this->storage->file_get_contents($path);
		}

		public function getMimeType(string $path) {
			return $this->storage->getMimeType($path);
		}

		public function hash(string $type, string $path, bool $raw = false) {
			return $this->storage->hash($type, $path, $raw);
		}

		public function free_space(string $path) {
			return $this->storage->free_space($path);
		}

		public function getLocalFile(string $path) {
			return $this->storage->getLocalFile($path);
		}

		public function hasUpdated(string $path, int $time) {
			return $this->storage->hasUpdated($path, $time);
		}

		public function getETag(string $path) {
			return $this->storage->getETag($path);
		}

		public function isLocal() {
			return $this->storage->isLocal();
		}

		public function instanceOfStorage(string $class) {
			return $this->storage->instanceOfStorage($class);
		}

		public function getDirectDownload(string $path) {
			return $this->storage->getDirectDownload($path);
		}

		public function getDirectDownloadById(string $fileId): array|false {
			return $this->storage->getDirectDownloadById($fileId);
		}

		public function verifyPath(string $path, string $fileName) {
			return $this->storage->verifyPath($path, $fileName);
		}

		public function test() {
			return $this->storage->test();
		}

		public function getAvailability() {
			return $this->storage->getAvailability();
		}

		public function setAvailability(bool $isAvailable) {
			return $this->storage->setAvailability($isAvailable);
		}

		public function needsPartFile() {
			return $this->storage->needsPartFile();
		}

		public function getOwner(string $path) {
			return $this->storage->getOwner($path);
		}

		public function getPropagator() {
			return $this->storage->getPropagator();
		}

		public function getScanner() {
			return $this->storage->getScanner();
		}

		public function getUpdater() {
			return $this->storage->getUpdater();
		}

		public function getWatcher() {
			return $this->storage->getWatcher();
		}

		public function setOwner(?string $user): void {
			$this->storage->setOwner($user);
		}
	}
}
