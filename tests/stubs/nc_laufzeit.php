<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

// Laufzeit-Stubs (nur Unit-Tests) für interne Nextcloud-Schnittstellen, von denen OCP-Schnittstellen erben
// (IRootFolder extends OC\Hooks\Emitter). Geladen nur, wenn es sie nicht schon gibt (bootstrap.php).

namespace OC\Hooks;

if (!interface_exists(Emitter::class)) {
	interface Emitter {
		/** @param callable $callback */
		public function listen(string $scope, string $method, callable $callback);

		/** @param ?callable $callback */
		public function removeListener(?string $scope = null, ?string $method = null, ?callable $callback = null);
	}
}
