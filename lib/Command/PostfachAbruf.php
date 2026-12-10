<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Command;

use OCA\ERechnung\Db\PostfachMapper;
use OCA\ERechnung\Lizenz\Lizenz;
use OCA\ERechnung\Mail\Abruf;
use OCA\ERechnung\Mail\MailFehler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ erechnung:postfach:abruf [id] – Mail-Abruf jetzt (ein Postfach oder alle aktiven). Braucht Plus „mail“.
 *
 * @psalm-api
 */
class PostfachAbruf extends Command {
	public function __construct(
		private PostfachMapper $postfaecher,
		private Abruf $abruf,
		private Lizenz $lizenz,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('erechnung:postfach:abruf')
			->setDescription('Fetch mail from the configured mailboxes now (Plus feature "mail")')
			->addArgument('id', InputArgument::OPTIONAL, 'ID of one mailbox (default: all active mailboxes)');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if (!$this->lizenz->hat('mail')) {
			$output->writeln('<error>Plus feature "mail" is not active</error>');
			return 1;
		}
		/** @var mixed $id */
		$id = $input->getArgument('id');
		if ($id !== null) {
			$pf = is_string($id) && ctype_digit($id) ? $this->postfaecher->finde((int)$id) : null;
			if ($pf === null) {
				$output->writeln('<error>Mailbox not found</error>');
				return 1;
			}
			$liste = [$pf];
		} else {
			$liste = array_values(array_filter($this->postfaecher->alle(), static fn ($pf): bool => $pf->getAktiv() === 1));
		}
		$ok = true;
		foreach ($liste as $pf) {
			try {
				$neu = $this->abruf->lauf($pf);
				$output->writeln(sprintf('Postfach %d: %d neue Mails', $pf->getId(), $neu));
			} catch (MailFehler $e) {
				$ok = false;
				$output->writeln(sprintf('<error>Postfach %d: %s</error>', $pf->getId(), $e->fehler));
			}
		}
		return $ok ? 0 : 1;
	}
}
