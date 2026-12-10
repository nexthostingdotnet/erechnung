<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Sperre;

use OCA\ERechnung\Db\SperreMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbFehler;
use OCP\IL10N;

/**
 * Sperrabfrage für Hülle und Listener. Sperren werden nur über die fileid nachgeschlagen, nie über den Speicher:
 * Derselbe Knoten erscheint je nach Weg (eigener Ordner, Freigabe, Team-Ordner, Jail) in verschiedenen Speichern.
 * Erst eine Abfrage je Anfrage, ob es überhaupt wirksame Sperren gibt; danach je fileid eine Abfrage (gemerkt).
 * Bestehende Sperren wirken unabhängig von der Lizenz bis zum Fristende.
 *
 * @psalm-api
 */
class SperrPruefer {
	private const MERKEN = 10000;

	private ?bool $gibtSperren = null;
	/** @var array<int, bool> file_id => gesperrt */
	private array $dateien = [];
	/** @var array<int, bool> Ordner-fileid => gesperrte Datei darunter */
	private array $ordner = [];

	public function __construct(
		private SperreMapper $mapper,
		private ITimeFactory $zeit,
		private IL10N $l,
	) {
	}

	public function heute(): string {
		return $this->zeit->now()->format('Y-m-d');
	}

	/** Gibt es überhaupt eine wirksame Sperre? (sonst muss die Hülle nichts nachschlagen) */
	public function gibtSperren(): bool {
		if ($this->gibtSperren === null) {
			try {
				$this->gibtSperren = $this->mapper->gibtWirksame($this->heute());
			} catch (\Throwable $e) {
				if (!self::tabelleFehlt($e)) {
					// Sicherheit-2 Nr. 45: Bei jedem anderen Datenbankfehler NICHT offen ausfallen; nicht merken
					return true;
				}
				// Tabelle fehlt (z. B. während Installation): nichts sperren
				$this->gibtSperren = false;
			}
		}
		return $this->gibtSperren;
	}

	/** Ist die Datei mit dieser fileid gesperrt (egal in welchem Speicher sie gerade gesehen wird)? */
	public function gesperrt(int $fileId): bool {
		if ($fileId <= 0 || !$this->gibtSperren()) {
			return false;
		}
		if (!isset($this->dateien[$fileId])) {
			if (count($this->dateien) >= self::MERKEN) {
				$this->dateien = [];
			}
			try {
				$s = $this->mapper->mitDatei($fileId);
			} catch (\Throwable $e) {
				// Datenbankfehler: lieber gesperrt (Änderung scheitert) als eine gesperrte Rechnung löschbar
				return !self::tabelleFehlt($e);
			}
			$this->dateien[$fileId] = $s !== null && $s->wirkt($this->heute());
		}
		return $this->dateien[$fileId];
	}

	/** Liegt unter dem Ordner mit dieser fileid eine gesperrte Datei (auch in Unterordnern)? */
	public function gesperrtUnter(int $ordnerId): bool {
		if ($ordnerId <= 0 || !$this->gibtSperren()) {
			return false;
		}
		if (!isset($this->ordner[$ordnerId])) {
			if (count($this->ordner) >= self::MERKEN) {
				$this->ordner = [];
			}
			try {
				$this->ordner[$ordnerId] = $this->mapper->wirksameUnter($ordnerId, $this->heute());
			} catch (\Throwable $e) {
				return !self::tabelleFehlt($e);
			}
		}
		return $this->ordner[$ordnerId];
	}

	/** Nur „Tabelle fehlt“ (Installation, Entfernen) darf die Sperre auslassen. */
	private static function tabelleFehlt(\Throwable $e): bool {
		return $e instanceof DbFehler && $e->getReason() === DbFehler::REASON_DATABASE_OBJECT_NOT_FOUND;
	}

	public function vergessen(): void {
		$this->gibtSperren = null;
		$this->dateien = [];
		$this->ordner = [];
	}

	public function meldung(): string {
		return $this->l->t('This invoice is locked against changes and deletion until the end of its retention period.');
	}
}
