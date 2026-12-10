<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Eingang;

use OCA\ERechnung\Db\Ablage;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\Storage\ISharedStorage;

/**
 * Ordner einer Ablage im Konto des Besitzers. Unterordner im Eingang: Doppelt, Nicht erkannt, Ohne E-Rechnung.
 */
class Ordner {
	public const DOPPELT = 'Doppelt';
	public const NICHT_ERKANNT = 'Nicht erkannt';
	public const OHNE_XML = 'Ohne E-Rechnung';
	public const EXPORT = '_Export';
	public const MAIL = '_Mail';

	public function __construct(
		private IRootFolder $root,
	) {
	}

	/** @throws NotFoundException */
	public function eingang(Ablage $a): Folder {
		return $this->ordnerMitId($a->getBesitzerUid(), $a->getEingangFileId());
	}

	/** @throws NotFoundException */
	public function ablage(Ablage $a): Folder {
		return $this->ordnerMitId($a->getBesitzerUid(), $a->getAblageFileId());
	}

	/** @throws NotFoundException */
	public function ordnerMitId(string $uid, int $id): Folder {
		$n = $this->root->getUserFolder($uid)->getFirstNodeById($id);
		if (!$n instanceof Folder) {
			throw new NotFoundException('Ordner ' . $id);
		}
		return $n;
	}

	/**
	 * Datei im Konto des Besitzers der Ablage, aber nur unter dem Eingangs- oder Ablageordner (sonst null). Eine
	 * Rolle in der Ablage gibt so keinen Zugriff auf andere Dateien des Besitzers, auch wenn eine Datei-ID in der
	 * Datenbank auf eine fremde Datei zeigt.
	 */
	public function datei(Ablage $a, int $fileId): ?File {
		$home = $this->root->getUserFolder($a->getBesitzerUid());
		$n = $home->getFirstNodeById($fileId);
		if (!$n instanceof File) {
			return null;
		}
		foreach ([$a->getEingangFileId(), $a->getAblageFileId()] as $ordnerId) {
			$o = $home->getFirstNodeById($ordnerId);
			if ($o instanceof Folder && str_starts_with($n->getPath(), rtrim($o->getPath(), '/') . '/')) {
				return $n;
			}
		}
		return null;
	}

	/**
	 * Unterordner anlegen bzw. holen.
	 *
	 * @param list<string> $teile
	 */
	public function unterordner(Folder $basis, array $teile): Folder {
		$o = $basis;
		foreach ($teile as $t) {
			if ($t === '' || $t === '.' || $t === '..') {
				continue;
			}
			if ($o->nodeExists($t)) {
				$n = $o->get($t);
				if (!$n instanceof Folder) {
					$t = $this->freierName($o, $t);
					$o = $o->newFolder($t);
					continue;
				}
				$o = $n;
			} else {
				$o = $o->newFolder($t);
			}
		}
		return $o;
	}

	/** Freier Name im Ordner: name.ext, name_2.ext, name_3.ext … */
	public function freierName(Folder $o, string $name): string {
		if (!$o->nodeExists($name)) {
			return $name;
		}
		$punkt = strrpos($name, '.');
		$stamm = $punkt === false || $punkt === 0 ? $name : substr($name, 0, $punkt);
		$endung = $punkt === false || $punkt === 0 ? '' : substr($name, $punkt);
		for ($i = 2; $i < 10000; $i++) {
			$kandidat = $stamm . '_' . $i . $endung;
			if (!$o->nodeExists($kandidat)) {
				return $kandidat;
			}
		}
		return $stamm . '_' . bin2hex(random_bytes(4)) . $endung;
	}

	/** Verschiebt die Datei in den Ordner (gleiche file id, Inhalt bleibt unverändert). */
	public function verschiebe(Node $datei, Folder $ziel, ?string $name = null): Node {
		$name ??= $datei->getName();
		if ($datei->getParent()->getId() === $ziel->getId() && $datei->getName() === $name) {
			return $datei;
		}
		return $datei->move($ziel->getPath() . '/' . $this->freierName($ziel, $name));
	}

	/** Pfad im Konto des Besitzers („E-Rechnungen/Firma/Eingang“), ohne „/uid/files/“. */
	public static function relativ(Node $n): string {
		return (string)preg_replace('~^/[^/]+/files/?~', '', $n->getPath());
	}

	/** Liegt die Datei direkt im Eingangsordner (nicht in Unterordnern)? */
	/** Liegt die Datei im selben Speicher wie der Ordner (keine Freigabe eines anderen Kontos, kein fremder Mount)? */
	public static function selberSpeicher(Node $datei, Folder $ordner): bool {
		try {
			return $datei->getStorage()->getId() === $ordner->getStorage()->getId()
				&& !$datei->getStorage()->instanceOfStorage(ISharedStorage::class);
		} catch (\Throwable) {
			return false;
		}
	}

	public static function direktIn(Node $datei, Folder $ordner): bool {
		try {
			return $datei->getParent()->getId() === $ordner->getId();
		} catch (NotFoundException) {
			return false;
		}
	}
}
