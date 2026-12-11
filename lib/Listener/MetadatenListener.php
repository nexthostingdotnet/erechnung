<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Listener;

use OCA\ERechnung\Format\Erkenner;
use OCA\ERechnung\Leser\RechnungsLeser;
use OCA\ERechnung\Pdf\PdfAnhang;
use OCA\ERechnung\Xml\SichererLader;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\File;
use OCP\FilesMetadata\Event\MetadataBackgroundEvent;
use OCP\FilesMetadata\Event\MetadataLiveEvent;
use OCP\FilesMetadata\Model\IFilesMetadata;
use Psr\Log\LoggerInterface;

/**
 * Erkennung am Inhalt (gratis): setzt die Datei-Metadaten „erechnung-format“ und „erechnung-profil“.
 * XML sofort beim Hochladen (nur die ersten 64 KB, dann sicher geparst), PDF im Hintergrund (Cron).
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api
 */
class MetadatenListener implements IEventListener {
	public const FORMAT = 'erechnung-format';
	public const PROFIL = 'erechnung-profil';
	private const MAX_XML = 20 * 1024 * 1024;
	/** Bis zu dieser Größe wird XML beim Hochladen sofort gelesen, größere Dateien im Hintergrund */
	private const MAX_XML_SOFORT = 2 * 1024 * 1024;
	private const MAX_PDF = PdfAnhang::MAX_PDF;

	public function __construct(
		private Erkenner $erkenner,
		private SichererLader $lader,
		private PdfAnhang $pdf,
		private LoggerInterface $log,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof MetadataLiveEvent && !$event instanceof MetadataBackgroundEvent) {
			return;
		}
		$node = $event->getNode();
		if (!$node instanceof File) {
			return;
		}
		$mime = $node->getMimetype();
		$endung = strtolower(pathinfo($node->getName(), PATHINFO_EXTENSION));
		$istXml = $endung === 'xml' || in_array($mime, ['application/xml', 'text/xml'], true);
		$istPdf = $endung === 'pdf' || $mime === 'application/pdf';
		if (!$istXml && !$istPdf) {
			return;
		}
		$meta = $event->getMetadata();
		try {
			if ($istXml && $event instanceof MetadataLiveEvent && $node->getSize() > self::MAX_XML_SOFORT) {
				// Sicherheit-7: große XML-Dateien nie im Web-Request lesen, sondern im Hintergrund (zweites Netz zum Vorlauf)
				$event->requestBackgroundJob();
			} elseif ($istXml) {
				$this->xml($node, $meta);
			} elseif ($event instanceof MetadataLiveEvent) {
				$event->requestBackgroundJob();
			} else {
				$this->pdf($node, $meta);
			}
		} catch (\Throwable $e) {
			// fremde Dateien: still bleiben, nur Datei-ID protokollieren
			$this->log->debug('E-Rechnung: Erkennung für Datei {id} nicht möglich', ['id' => $node->getId(), 'grund' => $e::class]);
		}
	}

	private function xml(File $datei, IFilesMetadata $meta): void {
		if ($datei->getSize() > self::MAX_XML) {
			return;
		}
		$f = $datei->fopen('r');
		if ($f === false) {
			return;
		}
		$anfang = (string)fread($f, 65536);
		fclose($f);
		if ($this->erkenner->schnell($anfang) === null) {
			$this->loesche($meta);
			return;
		}
		$e = $this->erkenner->ausDokument($this->lader->lade($datei->getContent()));
		$e === null ? $this->loesche($meta) : $this->setze($meta, $e->format(false), $e->profil);
	}

	private function pdf(File $datei, IFilesMetadata $meta): void {
		if ($datei->getSize() > self::MAX_PDF) {
			return;
		}
		$bytes = $datei->getContent();
		if (!RechnungsLeser::istPdf($bytes)) {
			return;
		}
		$x = $this->pdf->rechnungsXml($bytes);
		if ($x === null) {
			$this->loesche($meta);
			return;
		}
		$e = $this->erkenner->ausDokument($this->lader->lade($x['xml']));
		$e === null ? $this->loesche($meta) : $this->setze($meta, $e->format(true), $e->profil);
	}

	private function setze(IFilesMetadata $meta, string $format, string $profil): void {
		$meta->setString(self::FORMAT, $format, true);
		$meta->setString(self::PROFIL, $profil);
	}

	private function loesche(IFilesMetadata $meta): void {
		if ($meta->hasKey(self::FORMAT)) {
			$meta->unset(self::FORMAT);
			$meta->unset(self::PROFIL);
		}
	}
}
