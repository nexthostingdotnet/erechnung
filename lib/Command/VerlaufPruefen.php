<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Command;

use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Service\VerlaufAnker;
use OCA\ERechnung\Service\VerlaufService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ erechnung:verlauf:pruefen – Prüfkette des Verlaufs je Ablage nachrechnen.
 *
 * Mit --neu-verankern=<id> --grund="…" legt ein Admin die Anker-Datei einer Ablage neu an, wenn sie verloren ging
 * (Sicherheit-5 Nr. 114a). Das geht nur, wenn die Kette selbst stimmt, und steht danach im Verlauf.
 *
 * @psalm-api
 */
class VerlaufPruefen extends Command {
	public function __construct(
		private AblageMapper $ablagen,
		private VerlaufAnker $anker,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('erechnung:verlauf:pruefen')
			->setDescription('Verify the hash chain of the history of every invoice archive')
			->addOption('neu-verankern', null, InputOption::VALUE_REQUIRED, 'Create the anchor file of this archive again after it was lost')
			->addOption('grund', null, InputOption::VALUE_REQUIRED, 'Reason, written to the history (required with --neu-verankern)');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		/** @var string|null $neu */
		$neu = $input->getOption('neu-verankern');
		if ($neu !== null && $neu !== '') {
			/** @var string|null $grund */
			$grund = $input->getOption('grund');
			return $this->neuVerankern($neu, (string)$grund, $output);
		}
		$ok = true;
		foreach ($this->ablagen->alle() as $a) {
			$r = $this->anker->pruefe($a);
			if ($r['grund'] === null) {
				$output->writeln(sprintf('Ablage %d (%s): %d Einträge, Kette in Ordnung, letzter Kettenwert %s', $a->getId(), $a->getName(), $r['geprueft'], $r['ende']));
			} else {
				$ok = false;
				$output->writeln(sprintf('<error>Ablage %d (%s): %s</error>', $a->getId(), $a->getName(), VerlaufService::ergebnisText($r)));
			}
		}
		return $ok ? 0 : 1;
	}

	private function neuVerankern(string $id, string $grund, OutputInterface $output): int {
		$a = ctype_digit($id) ? $this->ablagen->finde((int)$id) : null;
		if ($a === null) {
			$output->writeln('<error>Ablage nicht gefunden</error>');
			return 1;
		}
		if (mb_strlen(trim($grund)) < 10) {
			$output->writeln('<error>Bitte mit --grund="…" begründen (mindestens 10 Zeichen)</error>');
			return 1;
		}
		$r = $this->anker->neuVerankern($a, trim($grund));
		if ($r['grund'] !== null) {
			$output->writeln(sprintf('<error>Ablage %d: %s. Nicht neu verankert.</error>', $a->getId(), VerlaufService::ergebnisText($r)));
			return 1;
		}
		$output->writeln(sprintf('Ablage %d: neu verankert bei %d Einträgen, letzter Kettenwert %s', $a->getId(), $r['geprueft'], $r['ende']));
		return 0;
	}
}
