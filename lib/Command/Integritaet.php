<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Command;

use OCA\ERechnung\Sperre\SperreService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ erechnung:integritaet – alle Sperren jetzt prüfen (Hash und Größe).
 *
 * @psalm-api
 */
class Integritaet extends Command {
	public function __construct(
		private SperreService $sperre,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('erechnung:integritaet')->setDescription('Check all locked invoice files (hash and size) now');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$nach = 0;
		$n = 0;
		$falsch = 0;
		do {
			$r = $this->sperre->integritaet($nach, 500);
			$n += $r['geprueft'];
			$falsch += $r['abweichend'];
			$fertig = $r['letzte_id'] === $nach;
			$nach = $r['letzte_id'];
		} while (!$fertig);
		$output->writeln(sprintf('%d gesperrte Dateien geprüft, %d Abweichungen', $n, $falsch));
		return $falsch === 0 ? 0 : 1;
	}
}
