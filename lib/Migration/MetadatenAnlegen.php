<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Migration;

use OCA\ERechnung\Listener\MetadatenListener;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IMetadataValueWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Metadaten-Schlüssel anmelden (Format indiziert, damit Dateien/Suche danach filtern können).
 *
 * @psalm-api
 */
class MetadatenAnlegen implements IRepairStep {
	public function __construct(
		private IFilesMetadataManager $metadaten,
	) {
	}

	#[\Override]
	public function getName(): string {
		return 'E-Rechnung: Metadaten-Schlüssel anmelden';
	}

	#[\Override]
	public function run(IOutput $output): void {
		$this->metadaten->initMetadata(MetadatenListener::FORMAT, IMetadataValueWrapper::TYPE_STRING, true, IMetadataValueWrapper::EDIT_FORBIDDEN);
		$this->metadaten->initMetadata(MetadatenListener::PROFIL, IMetadataValueWrapper::TYPE_STRING, false, IMetadataValueWrapper::EDIT_FORBIDDEN);
	}
}
