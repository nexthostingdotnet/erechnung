<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Command;

use OCA\ERechnung\Service\Einstellungen;
use OCA\ERechnung\Service\Scanner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ erechnung:scan [--user=…] – vorhandene XML/PDF-Dateien nach E-Rechnungen durchsuchen (Metadaten).
 *
 * @psalm-api
 */
class Scan extends Command {
	public function __construct(
		private Scanner $scanner,
		private Einstellungen $einstellungen,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('erechnung:scan')
			->setDescription('Detect e-invoices among existing XML and PDF files (sets file metadata)')
			->addOption('user', 'u', InputOption::VALUE_REQUIRED, 'Only files of this user')
			->addOption('neu', null, InputOption::VALUE_NONE, 'Start from the beginning');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if ($input->getOption('neu') === true) {
			$this->einstellungen->scanStandSetzen(0);
		}
		/** @var string|null $nutzer */
		$nutzer = $input->getOption('user');
		$summe = 0;
		do {
			$r = $this->scanner->schritt(500, $nutzer);
			$summe += $r['bearbeitet'];
			$output->writeln('… bis Datei ' . $r['stand'] . ': ' . $summe);
		} while (!$r['fertig']);
		$output->writeln('<info>Fertig: ' . $summe . ' Dateien geprüft</info>');
		return 0;
	}
}
