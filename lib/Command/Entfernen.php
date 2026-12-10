<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Command;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Service\Entfernen as EntfernenDienst;
use OCP\App\IAppManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ erechnung:entfernen --bestaetigen – Abschluss-ZIP je Ablage schreiben, dann alle Daten der App löschen und die
 * App deaktivieren. Einziger Weg, Daten zu löschen: Deaktivieren und Deinstallieren lassen sie stehen.
 *
 * @psalm-api
 */
class Entfernen extends Command {
	public function __construct(
		private EntfernenDienst $entfernen,
		private IAppManager $apps,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('erechnung:entfernen')
			->setDescription('Write a final ZIP per invoice archive, then delete all data of the app and disable it')
			->addOption('bestaetigen', null, InputOption::VALUE_NONE, 'Really delete (tables, history, locks, settings); invoice files stay');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if ($input->getOption('bestaetigen') !== true) {
			$output->writeln('Löscht alle Tabellen, den Verlauf, die Sperren und die Einstellungen der App (Lizenz bleibt).');
			$output->writeln('Vorher entsteht je Ablage erechnung-abschluss-JJJJ-MM-TT.zip im Ablage-Ordner. Die Rechnungsdateien bleiben.');
			$output->writeln('<error>Nichts geändert. Zum Ausführen: occ erechnung:entfernen --bestaetigen</error>');
			return 1;
		}
		$ok = $this->entfernen->alles(static function (string $text, bool $fehler) use ($output): void {
			$output->writeln($fehler ? '<error>' . $text . '</error>' : $text);
		});
		if (!$ok) {
			return 1;
		}
		$this->apps->disableApp(Application::APP_ID);
		$output->writeln('App deaktiviert. Dateien der App entfernen: occ app:remove ' . Application::APP_ID);
		return 0;
	}
}
