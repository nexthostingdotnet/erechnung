<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Hilfe;

/**
 * Baut kleine PDFs mit eingebetteten Dateien für die Tests (Aufbau wie Factur-X: Names/EmbeddedFiles, Filespec, /EF).
 */
final class TestPdf {
	/**
	 * @param array<string, string> $dateien Name => Inhalt
	 * @param bool $objektStrom Filespecs in einem Objektstrom (PDF 1.5) statt als einzelne Objekte
	 */
	public static function mit(array $dateien, bool $flate = true, bool $objektStrom = false, string $extraTrailer = ''): string {
		$objekte = [];
		$objekte[1] = '<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [%NAMES%] >> >> >>';
		$objekte[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
		$objekte[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>';
		$nr = 4;
		$namen = [];
		$fsObjekte = [];
		foreach ($dateien as $name => $inhalt) {
			$strom = $flate ? (string)gzcompress($inhalt) : $inhalt;
			$filter = $flate ? ' /Filter /FlateDecode' : '';
			$objekte[$nr] = '<< /Type /EmbeddedFile /Subtype /text#2Fxml' . $filter . ' /Length ' . strlen($strom) . " >>\nstream\n" . $strom . "\nendstream";
			$fs = '<< /Type /Filespec /F (' . $name . ') /UF (' . $name . ') /AFRelationship /Alternative /EF << /F ' . $nr . ' 0 R /UF ' . $nr . ' 0 R >> >>';
			$nr++;
			$fsObjekte[$nr] = $fs;
			$namen[] = '(' . $name . ') ' . $nr . ' 0 R';
			$nr++;
		}
		$objekte[1] = str_replace('%NAMES%', implode(' ', $namen), $objekte[1]);
		if ($objektStrom) {
			$kopf = [];
			$koerper = '';
			foreach ($fsObjekte as $n => $fs) {
				$kopf[] = $n . ' ' . strlen($koerper);
				$koerper .= $fs . "\n";
			}
			$kopfText = implode(' ', $kopf) . ' ';
			$roh = $kopfText . $koerper;
			$strom = $flate ? (string)gzcompress($roh) : $roh;
			$objekte[$nr] = '<< /Type /ObjStm /N ' . count($fsObjekte) . ' /First ' . strlen($kopfText) . ($flate ? ' /Filter /FlateDecode' : '') . ' /Length ' . strlen($strom) . " >>\nstream\n" . $strom . "\nendstream";
		} else {
			foreach ($fsObjekte as $n => $fs) {
				$objekte[$n] = $fs;
			}
		}
		ksort($objekte);
		$pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$xref = [];
		foreach ($objekte as $n => $o) {
			$xref[$n] = strlen($pdf);
			$pdf .= $n . " 0 obj\n" . $o . "\nendobj\n";
		}
		$start = strlen($pdf);
		$pdf .= "xref\n0 " . (max(array_keys($objekte)) + 1) . "\n0000000000 65535 f \n";
		for ($i = 1; $i <= max(array_keys($objekte)); $i++) {
			$pdf .= sprintf("%010d 00000 n \n", $xref[$i] ?? 0);
		}
		$pdf .= 'trailer << /Size ' . (max(array_keys($objekte)) + 1) . ' /Root 1 0 R' . $extraTrailer . " >>\nstartxref\n" . $start . "\n%%EOF\n";
		return $pdf;
	}
}
