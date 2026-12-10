<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Listener;

use OC\Files\Filesystem;
use OCA\ERechnung\Sperre\SperrPruefer;
use OCA\ERechnung\Sperre\StorageHuelle;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Exceptions\AbortedEventException;
use OCP\Files\Events\BeforeFileSystemSetupEvent;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\Folder;
use OCP\Files\Storage\IStorage;

/**
 * Sperre: Hülle beim Aufbau des Dateisystems einhängen (Hauptschutz) und Löschen/Umbenennen über die öffentlichen
 * Ereignisse zusätzlich abbrechen (zweites Netz).
 *
 * Priorität 0: Nextcloud wendet Hüllen absteigend nach Priorität an, 0 liegt damit ganz außen.
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api
 */
class SperreListener implements IEventListener {
	public function __construct(
		private SperrPruefer $pruefer,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof BeforeFileSystemSetupEvent) {
			$pruefer = $this->pruefer;
			$huelle = static function (string $mountPoint, IStorage $storage) use ($pruefer): IStorage {
				return new StorageHuelle(['storage' => $storage, 'pruefer' => $pruefer]);
			};
			if (method_exists($event, 'addStorageWrapper')) {
				// ab Nextcloud 35: öffentliche Schnittstelle
				$event->addStorageWrapper(StorageHuelle::class, $huelle, 0);
			} else {
				// Nextcloud 34: noch kein öffentlicher Weg; Aufruf innerhalb des Setup-Ereignisses wie vorgesehen
				Filesystem::addStorageWrapper(StorageHuelle::class, $huelle, 0);
			}
			return;
		}
		if ($event instanceof BeforeNodeDeletedEvent) {
			$node = $event->getNode();
		} elseif ($event instanceof BeforeNodeRenamedEvent) {
			$node = $event->getSource();
		} else {
			return;
		}
		$id = $node->getId();
		// Ordner: gesperrte Dateien darunter (über die fileid, damit es in Freigaben und Team-Ordnern genauso greift)
		if ($this->pruefer->gesperrt($id) || ($node instanceof Folder && $this->pruefer->gesperrtUnter($id))) {
			throw new AbortedEventException($this->pruefer->meldung());
		}
	}
}
