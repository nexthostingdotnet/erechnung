<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

// Stub der internen Nextcloud-Klasse OC\Files\Storage\Wrapper\Wrapper (nur für Psalm; Stand 35.0.3).
// Die Sperre benutzt sie wie die offiziellen Apps files_lock und files_accesscontrol.

namespace OC\Files\Storage\Wrapper;

use OCP\Files\Cache\ICache;
use OCP\Files\Storage\IStorage;

class Wrapper implements IStorage {
	protected ?IStorage $storage;

	/** @param array{storage: IStorage, ...} $parameters */
	public function __construct(array $parameters) {
	}

	public function getWrapperStorage(): IStorage {
	}

	public function getCache(string $path = '', ?IStorage $storage = null): ICache {
	}

	public function mkdir(string $path): bool {
	}

	public function rmdir(string $path): bool {
	}

	public function isUpdatable(string $path): bool {
	}

	public function isDeletable(string $path): bool {
	}

	public function getPermissions(string $path): int {
	}

	public function file_put_contents(string $path, mixed $data): int|float|false {
	}

	public function unlink(string $path): bool {
	}

	public function rename(string $source, string $target): bool {
	}

	public function copy(string $source, string $target): bool {
	}

	/** @return resource|false */
	public function fopen(string $path, string $mode) {
	}

	public function touch(string $path, ?int $mtime = null): bool {
	}

	public function copyFromStorage(IStorage $sourceStorage, string $sourceInternalPath, string $targetInternalPath): bool {
	}

	public function moveFromStorage(IStorage $sourceStorage, string $sourceInternalPath, string $targetInternalPath): bool {
	}

	/** @param resource $stream */
	public function writeStream(string $path, $stream, ?int $size = null): int {
	}

	public function instanceOfStorage(string $class): bool {
	}

	public function file_exists(string $path): bool {
	}

	public function is_dir(string $path): bool {
	}

	public function file_get_contents(string $path) {
	}

	public function filemtime(string $path) {
	}

	public function filesize(string $path) {
	}

	public function filetype(string $path) {
	}

	public function free_space(string $path) {
	}

	public function getAvailability() {
	}

	public function getDirectDownload(string $path) {
	}

	public function getETag(string $path) {
	}

	public function getId() {
	}

	public function getLocalFile(string $path) {
	}

	public function getMimeType(string $path) {
	}

	public function getOwner(string $path) {
	}

	public function getPropagator() {
	}

	public function getScanner() {
	}

	public function getUpdater() {
	}

	public function getWatcher() {
	}

	public function hasUpdated(string $path, int $time) {
	}

	public function hash(string $type, string $path, bool $raw = false) {
	}

	public function isCreatable(string $path) {
	}

	public function isLocal() {
	}

	public function isReadable(string $path) {
	}

	public function isSharable(string $path) {
	}

	public function is_file(string $path) {
	}

	public function needsPartFile() {
	}

	public function opendir(string $path) {
	}

	public function setAvailability(bool $isAvailable) {
	}

	public function stat(string $path) {
	}

	public function test() {
	}

	public function verifyPath(string $path, string $fileName) {
	}

	public function getDirectDownloadById(string $fileId): array|false {
	}

	public function setOwner(?string $user): void {
	}
}
