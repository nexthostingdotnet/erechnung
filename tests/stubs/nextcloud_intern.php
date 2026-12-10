<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

// Stubs für Klassen, die nicht im Paket nextcloud/ocp liegen (nur für Psalm; Stand Nextcloud 35.0.3).

namespace OC\Hooks {
	interface Emitter {
		/** @param callable $callback */
		public function listen(string $scope, string $method, callable $callback);

		/** @param ?callable $callback */
		public function removeListener(?string $scope = null, ?string $method = null, ?callable $callback = null);
	}
}

namespace OC\Files {
	use OCP\Files\Storage\IStorage;

	class Filesystem {
		/**
		 * @param string $wrapperName
		 * @param callable(string, IStorage): IStorage $wrapper
		 * @param int $priority
		 */
		public static function addStorageWrapper($wrapperName, $wrapper, $priority = 50): void {
		}
	}
}

namespace OCA\Files\Event {
	class LoadAdditionalScriptsEvent extends \OCP\EventDispatcher\Event {
	}
}

namespace Doctrine\DBAL\Schema {
	class Column {
	}

	class Table {
		/** @param array<string, mixed> $options */
		public function addColumn(string $name, string $typeName, array $options = []): Column {
			return new Column();
		}

		/** @param list<string> $columnNames */
		public function setPrimaryKey(array $columnNames, string|false $indexName = false): self {
			return $this;
		}

		/**
		 * @param list<string> $columnNames
		 * @param list<string> $flags
		 * @param array<string, mixed> $options
		 */
		public function addIndex(array $columnNames, ?string $indexName = null, array $flags = [], array $options = []): self {
			return $this;
		}

		/**
		 * @param list<string> $columnNames
		 * @param array<string, mixed> $options
		 */
		public function addUniqueIndex(array $columnNames, ?string $indexName = null, array $options = []): self {
			return $this;
		}
	}
}
