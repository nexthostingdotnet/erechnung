<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Xml;

/**
 * Kleine Hülle um DOMXPath mit festen Namensräumen für UBL und CII. Liefert nur Text, nie Knoten nach außen.
 */
final class XPfad {
	public const NS = [
		'ubl' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
		'cn' => 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2',
		'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
		'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
		'rsm' => 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100',
		'ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100',
		'udt' => 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100',
		'qdt' => 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100',
	];

	private \DOMXPath $xp;

	public function __construct(\DOMDocument $doc) {
		$this->xp = new \DOMXPath($doc);
		foreach (self::NS as $p => $ns) {
			$this->xp->registerNamespace($p, $ns);
		}
	}

	/** Erster Treffer als getrimmter Text, null wenn leer oder nicht vorhanden. */
	public function text(string $ausdruck, ?\DOMNode $ctx = null): ?string {
		$liste = $this->xp->query($ausdruck, $ctx);
		if ($liste === false || $liste->length === 0) {
			return null;
		}
		$knoten = $liste->item(0);
		if ($knoten === null) {
			return null;
		}
		$t = trim($knoten->textContent);
		return $t === '' ? null : $t;
	}

	/**
	 * Alle Treffer als Text (leere ausgelassen).
	 *
	 * @return list<string>
	 */
	public function texte(string $ausdruck, ?\DOMNode $ctx = null): array {
		$liste = $this->xp->query($ausdruck, $ctx);
		$aus = [];
		if ($liste === false) {
			return $aus;
		}
		foreach ($liste as $k) {
			$t = trim((string)$k->textContent);
			if ($t !== '') {
				$aus[] = $t;
			}
		}
		return $aus;
	}

	/** @return list<\DOMElement> */
	public function elemente(string $ausdruck, ?\DOMNode $ctx = null): array {
		$liste = $this->xp->query($ausdruck, $ctx);
		$aus = [];
		if ($liste === false) {
			return $aus;
		}
		foreach ($liste as $k) {
			if ($k instanceof \DOMElement) {
				$aus[] = $k;
			}
		}
		return $aus;
	}

	public function element(string $ausdruck, ?\DOMNode $ctx = null): ?\DOMElement {
		return $this->elemente($ausdruck, $ctx)[0] ?? null;
	}

	public function attr(string $ausdruck, string $attribut, ?\DOMNode $ctx = null): ?string {
		$e = $this->element($ausdruck, $ctx);
		if ($e === null || !$e->hasAttribute($attribut)) {
			return null;
		}
		$v = trim($e->getAttribute($attribut));
		return $v === '' ? null : $v;
	}
}
