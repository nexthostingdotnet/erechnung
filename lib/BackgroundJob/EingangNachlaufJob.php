<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\BackgroundJob;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Eingang\Ordner;
use OCA\ERechnung\Eingang\Verarbeitung;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Notification\Melder;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\Files\File;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Alle 15 Minuten: Dateien, die direkt im Eingang liegen geblieben sind (Ereignis verpasst, Lizenz war kurz weg,
 * Datei per Sync/externem Speicher), nachträglich verarbeiten. Höchstens 50 je Lauf und Ablage.
 *
 * Sicherheit-6 Nr. 124 (Giftmerker): Versuche je Datei werden VOR der Verarbeitung gezählt und erst nach ihrem Ende
 * wieder gelöscht. Stirbt der Prozess an einer Datei (Speicher, Zeitlimit) oder wirft die Verarbeitung, bleibt die Zahl
 * stehen. Nach MAX_ABBRUECHE Abbrüchen kommt die Datei ungelesen nach „Nicht erkannt“ und die Admins werden
 * benachrichtigt; sonst nähme jeder Lauf dieselbe Datei wieder und alle folgenden blieben liegen.
 *
 * @psalm-api
 */
class EingangNachlaufJob extends TimedJob {
	public const MAX_ABBRUECHE = 2;
	/** Merker je Ablage in den App-Einstellungen: JSON {Datei-ID: Versuche} */
	public const MERKER = 'nachlauf_versuche_';

	public function __construct(
		ITimeFactory $time,
		private AblageMapper $ablagen,
		private Ordner $ordner,
		private Verarbeitung $verarbeitung,
		private Lizenz $lizenz,
		private LoggerInterface $log,
		private IAppConfig $config,
		private Melder $melder,
	) {
		parent::__construct($time);
		$this->setInterval(900);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		if (!$this->lizenz->hat('eingang')) {
			return;
		}
		foreach ($this->ablagen->alle() as $a) {
			try {
				$this->ablage($a);
			} catch (\Throwable $e) {
				$this->log->warning('E-Rechnung: Nachlauf Ablage {id} fehlgeschlagen', ['id' => $a->getId(), 'exception' => $e]);
			}
		}
	}

	private function ablage(Ablage $a): void {
		$versuche = $this->merker($a);
		$n = 0;
		$gesehen = [];
		$eingang = $this->ordner->eingang($a);
		foreach ($eingang->getDirectoryListing() as $node) {
			// Freigaben anderer Konten: nie verarbeiten, auch nicht bei jedem Lauf neu melden (Sicherheit-3 Nr. 74)
			if (!$node instanceof File || !Ordner::selberSpeicher($node, $eingang)) {
				continue;
			}
			$id = (string)$node->getId();
			$gesehen[$id] = true;
			if ($n >= 50) {
				continue;
			}
			$n++;
			if (($versuche[$id] ?? 0) >= self::MAX_ABBRUECHE) {
				unset($versuche[$id]);
				$this->merkerSchreiben($a, $versuche);
				$this->log->error('E-Rechnung: Datei {datei} im Eingang von Ablage {id} brach die Verarbeitung {n}-mal ab und kommt nach „Nicht erkannt“', ['datei' => $id, 'id' => $a->getId(), 'n' => self::MAX_ABBRUECHE]);
				$this->verarbeitung->abgebrochen($a, $node);
				$this->melder->anAdmins('datei_abgebrochen', ['ablage' => $a->getId(), 'datei' => (int)$id], 'ablage', (string)$a->getId());
				continue;
			}
			$versuche[$id] = ($versuche[$id] ?? 0) + 1;
			$this->merkerSchreiben($a, $versuche);
			try {
				$this->verarbeitung->verarbeite($a, $node);
			} catch (\Throwable $e) {
				// zählt als Abbruch (der Merker bleibt); die übrigen Dateien kommen trotzdem dran
				$this->log->warning('E-Rechnung: Nachlauf Datei {datei} in Ablage {id} fehlgeschlagen', ['datei' => $id, 'id' => $a->getId(), 'exception' => $e]);
				continue;
			}
			unset($versuche[$id]);
			$this->merkerSchreiben($a, $versuche);
		}
		// Merker zu Dateien, die nicht mehr im Eingang liegen (verschoben, gelöscht), wegräumen
		$rest = array_intersect_key($versuche, $gesehen);
		if (count($rest) !== count($versuche)) {
			$this->merkerSchreiben($a, $rest);
		}
	}

	/** @return array<string, int> */
	private function merker(Ablage $a): array {
		/** @var mixed $j */
		$j = json_decode($this->config->getValueString(Application::APP_ID, self::MERKER . $a->getId(), ''), true);
		$aus = [];
		if (is_array($j)) {
			/** @var mixed $v */
			foreach ($j as $k => $v) {
				if (is_int($v)) {
					$aus[(string)$k] = $v;
				}
			}
		}
		return $aus;
	}

	/** @param array<string, int> $versuche */
	private function merkerSchreiben(Ablage $a, array $versuche): void {
		$schluessel = self::MERKER . $a->getId();
		if ($versuche === []) {
			$this->config->deleteKey(Application::APP_ID, $schluessel);
			return;
		}
		$this->config->setValueString(Application::APP_ID, $schluessel, (string)json_encode($versuche, JSON_FORCE_OBJECT));
	}
}
