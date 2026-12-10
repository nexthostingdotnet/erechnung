<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Listener;

use OCA\ERechnung\BackgroundJob\EingangVerarbeitenJob;
use OCA\ERechnung\Db\AblageMapper;
use OCA\ERechnung\Lizenz\Lizenz;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;

/**
 * Neue Datei direkt im Eingangsordner einer Ablage → Verarbeitung im Hintergrund (Plus „eingang“).
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api
 */
class EingangListener implements IEventListener {
	public function __construct(
		private AblageMapper $ablagen,
		private IJobList $jobs,
		private Lizenz $lizenz,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof NodeCreatedEvent && !$event instanceof NodeWrittenEvent) {
			return;
		}
		$node = $event->getNode();
		if (!$node instanceof File) {
			return;
		}
		try {
			$elternId = $node->getParent()->getId();
		} catch (\Throwable) {
			return;
		}
		$ablage = $this->ablagen->mitEingang($elternId);
		if ($ablage === null || !$this->lizenz->hat('eingang')) {
			return;
		}
		$this->jobs->add(EingangVerarbeitenJob::class, ['ablage' => $ablage->getId(), 'datei' => $node->getId()]);
	}
}
