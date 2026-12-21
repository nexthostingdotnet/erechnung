<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Leser;

use OCA\ERechnung\Modell\Betrag;
use OCA\ERechnung\Modell\Rechnung;

/**
 * Liest UBL 2.1 Invoice und CreditNote (XRechnung, Peppol BIS 3.0, EN 16931) in das Modell.
 *
 * @psalm-import-type Partei from Rechnung
 * @psalm-import-type Anschrift from Rechnung
 */
final class UblLeser extends LeserBasis {
	public function lies(\DOMDocument $doc): Rechnung {
		$r = new Rechnung();
		$w = $doc->documentElement;
		if ($w === null) {
			return $r;
		}
		$gs = $w->localName === 'CreditNote';
		$r->nummer = $this->t('cbc:ID', $w, 200);
		$r->datum = self::isoDatum($this->x->text('cbc:IssueDate', $w));
		$r->belegtyp = $this->t($gs ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode', $w, 10);
		$r->faellig = self::isoDatum($this->x->text('cbc:DueDate', $w) ?? $this->x->text('cac:PaymentMeans/cbc:PaymentDueDate', $w));
		$r->waehrung = $this->t('cbc:DocumentCurrencyCode', $w, 10);
		$r->steuerwaehrung = $this->t('cbc:TaxCurrencyCode', $w, 10);
		$r->kaeuferReferenz = $this->t('cbc:BuyerReference', $w, 200);
		$r->bestellnr = $this->t('cac:OrderReference/cbc:ID', $w, 200);
		$r->auftragsnr = $this->t('cac:OrderReference/cbc:SalesOrderID', $w, 200);
		$r->vertragsnr = $this->t('cac:ContractDocumentReference/cbc:ID', $w, 200);
		$r->projekt = $this->t('cac:ProjectReference/cbc:ID', $w, 200);
		$r->vorherigeRechnung = $this->t('cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID', $w, 200);
		$r->vorherigeDatum = self::isoDatum($this->x->text('cac:BillingReference/cac:InvoiceDocumentReference/cbc:IssueDate', $w));
		$r->prozess = $this->t('cbc:ProfileID', $w, 300);
		$r->kennung = $this->t('cbc:CustomizationID', $w, 300);
		foreach ($this->x->texte('cbc:Note', $w) as $n) {
			$r->bemerkungen[] = (string)self::kuerze($n, 10000);
			if (count($r->bemerkungen) >= 50) {
				break;
			}
		}
		$r->leistungsdatum = self::isoDatum($this->x->text('cac:Delivery/cbc:ActualDeliveryDate', $w));
		$r->zeitraumVon = self::isoDatum($this->x->text('cac:InvoicePeriod/cbc:StartDate', $w));
		$r->zeitraumBis = self::isoDatum($this->x->text('cac:InvoicePeriod/cbc:EndDate', $w));

		$v = $this->x->element('cac:AccountingSupplierParty/cac:Party', $w);
		if ($v !== null) {
			$r->verkaeufer = $this->partei($v);
			$r->zahlung['glaeubiger_id'] = $this->t('cac:PartyIdentification/cbc:ID[@schemeID="SEPA"]', $v, 100);
		}
		$k = $this->x->element('cac:AccountingCustomerParty/cac:Party', $w);
		if ($k !== null) {
			$r->kaeufer = $this->partei($k);
		}
		$ze = $this->x->element('cac:PayeeParty', $w);
		if ($ze !== null) {
			$r->zahlungsempfaenger = $this->partei($ze);
		}
		$sv = $this->x->element('cac:TaxRepresentativeParty', $w);
		if ($sv !== null) {
			$r->steuervertreter = $this->partei($sv);
		}
		$lf = $this->x->element('cac:Delivery', $w);
		if ($lf !== null) {
			$r->lieferung = [
				'name' => $this->t('cac:DeliveryParty/cac:PartyName/cbc:Name', $lf),
				'ort_kennung' => $this->t('cac:DeliveryLocation/cbc:ID', $lf, 200),
				'anschrift' => $this->anschrift($this->x->element('cac:DeliveryLocation/cac:Address', $lf)),
			];
		}

		// Zahlung (BG-16 … BG-19)
		$pm = $this->x->element('cac:PaymentMeans', $w);
		if ($pm !== null) {
			$r->zahlung['art_code'] = $this->t('cbc:PaymentMeansCode', $pm, 10);
			$r->zahlung['art_text'] = $this->x->attr('cbc:PaymentMeansCode', 'name', $pm);
			$r->zahlung['verwendungszweck'] = $this->t('cbc:PaymentID', $pm, 300);
			$r->zahlung['karte'] = $this->t('cac:CardAccount/cbc:PrimaryAccountNumberID', $pm, 40);
			$r->zahlung['mandat'] = $this->t('cac:PaymentMandate/cbc:ID', $pm, 100);
			$r->zahlung['belastetes_konto'] = $this->t('cac:PaymentMandate/cac:PayerFinancialAccount/cbc:ID', $pm, 60);
		}
		foreach ($this->x->elemente('cac:PaymentMeans/cac:PayeeFinancialAccount', $w) as $konto) {
			$r->zahlung['konten'][] = [
				'iban' => $this->t('cbc:ID', $konto, 60),
				'name' => $this->t('cbc:Name', $konto, 200),
				'bic' => $this->t('cac:FinancialInstitutionBranch/cbc:ID', $konto, 20),
			];
			if (count($r->zahlung['konten']) >= 10) {
				break;
			}
		}
		$r->zahlung['bedingungen'] = $this->t('cac:PaymentTerms/cbc:Note', $w, 5000);

		foreach ($this->x->elemente('cac:AllowanceCharge', $w) as $ac) {
			$r->zuabschlaege[] = [
				'zuschlag' => strtolower((string)$this->x->text('cbc:ChargeIndicator', $ac)) === 'true',
				'betrag' => $this->b('cbc:Amount', $ac),
				'basis' => $this->b('cbc:BaseAmount', $ac),
				'prozent' => $this->t('cbc:MultiplierFactorNumeric', $ac, 20),
				'grund' => $this->t('cbc:AllowanceChargeReason', $ac),
				'grund_code' => $this->t('cbc:AllowanceChargeReasonCode', $ac, 10),
				'steuerkategorie' => $this->t('cac:TaxCategory/cbc:ID', $ac, 10),
				'steuersatz' => $this->t('cac:TaxCategory/cbc:Percent', $ac, 20),
			];
		}

		// Steuern: TaxTotal in Rechnungswährung (mit Aufschlüsselung) und ggf. in Steuerwährung
		foreach ($this->x->elemente('cac:TaxTotal', $w) as $tt) {
			$betrag = $this->b('cbc:TaxAmount', $tt);
			$waehrung = $this->x->attr('cbc:TaxAmount', 'currencyID', $tt);
			if ($r->steuerwaehrung !== null && $waehrung === $r->steuerwaehrung && $waehrung !== $r->waehrung) {
				$r->summen['steuer_steuerwaehrung'] = $betrag;
				continue;
			}
			$r->summen['steuer'] = $betrag;
			foreach ($this->x->elemente('cac:TaxSubtotal', $tt) as $st) {
				$r->steuern[] = [
					'kategorie' => $this->t('cac:TaxCategory/cbc:ID', $st, 10),
					'satz' => $this->t('cac:TaxCategory/cbc:Percent', $st, 20),
					'basis' => $this->b('cbc:TaxableAmount', $st),
					'betrag' => $this->b('cbc:TaxAmount', $st),
					'befreiungsgrund' => $this->t('cac:TaxCategory/cbc:TaxExemptionReason', $st),
					'befreiungs_code' => $this->t('cac:TaxCategory/cbc:TaxExemptionReasonCode', $st, 40),
				];
			}
		}

		$s = $this->x->element('cac:LegalMonetaryTotal', $w);
		if ($s !== null) {
			$r->summen['positionen'] = $this->b('cbc:LineExtensionAmount', $s);
			$r->summen['abschlaege'] = $this->b('cbc:AllowanceTotalAmount', $s);
			$r->summen['zuschlaege'] = $this->b('cbc:ChargeTotalAmount', $s);
			$r->summen['netto'] = $this->b('cbc:TaxExclusiveAmount', $s);
			$r->summen['brutto'] = $this->b('cbc:TaxInclusiveAmount', $s);
			$r->summen['vorausbezahlt'] = $this->b('cbc:PrepaidAmount', $s);
			$r->summen['rundung'] = $this->b('cbc:PayableRoundingAmount', $s);
			$r->summen['zahlbetrag'] = $this->b('cbc:PayableAmount', $s);
		}
		// XRechnung Extension, BG-DEX-09: Zahlungen an Dritte (BT-DEX-002) sind im Zahlbetrag enthalten
		foreach ($this->x->elemente('cac:PrepaidPayment', $w) as $pp) {
			$r->drittzahlungen += Betrag::lies($this->b('cbc:PaidAmount', $pp)) ?? 0;
			if (abs($r->drittzahlungen) > Betrag::SUMME_MAX) {
				$r->drittzahlungen = 0;
				break;
			}
		}

		$zeilen = $this->x->elemente($gs ? 'cac:CreditNoteLine' : 'cac:InvoiceLine', $w);
		foreach ($zeilen as $z) {
			if (count($r->positionen) >= Rechnung::MAX_POSITIONEN) {
				$r->positionenGekuerzt = true;
				break;
			}
			$r->positionen[] = [
				'id' => $this->t('cbc:ID', $z, 100),
				'notiz' => $this->t('cbc:Note', $z),
				'menge' => $this->t($gs ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', $z, 40),
				'einheit' => $this->x->attr($gs ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', 'unitCode', $z),
				'netto' => $this->b('cbc:LineExtensionAmount', $z),
				'preis' => $this->b('cac:Price/cbc:PriceAmount', $z),
				'preisbasis' => $this->t('cac:Price/cbc:BaseQuantity', $z, 40),
				'name' => $this->t('cac:Item/cbc:Name', $z),
				'beschreibung' => $this->t('cac:Item/cbc:Description', $z, 5000),
				'artikelnr' => $this->t('cac:Item/cac:SellersItemIdentification/cbc:ID', $z, 200),
				'kaeufer_artikelnr' => $this->t('cac:Item/cac:BuyersItemIdentification/cbc:ID', $z, 200),
				'steuerkategorie' => $this->t('cac:Item/cac:ClassifiedTaxCategory/cbc:ID', $z, 10),
				'steuersatz' => $this->t('cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', $z, 20),
				'von' => self::isoDatum($this->x->text('cac:InvoicePeriod/cbc:StartDate', $z)),
				'bis' => self::isoDatum($this->x->text('cac:InvoicePeriod/cbc:EndDate', $z)),
				'bestellposition' => $this->t('cac:OrderLineReference/cbc:LineID', $z, 100),
				'art' => null,
				'eltern' => null,
			];
		}

		$nr = 0;
		foreach ($this->x->elemente('cac:AdditionalDocumentReference', $w) as $ad) {
			$nr++;
			$bin = $this->x->element('cac:Attachment/cbc:EmbeddedDocumentBinaryObject', $ad);
			$url = $this->t('cac:Attachment/cac:ExternalReference/cbc:URI', $ad, 1000);
			if ($bin === null && $url === null) {
				continue;
			}
			$r->anhaenge[] = [
				'nr' => $nr,
				'id' => $this->t('cbc:ID', $ad, 200),
				'beschreibung' => $this->t('cbc:DocumentDescription', $ad),
				'url' => $url,
				'dateiname' => $bin === null ? null : self::kuerze($bin->getAttribute('filename'), 200),
				'mime' => $bin === null ? null : self::kuerze($bin->getAttribute('mimeCode'), 100),
				'groesse' => $bin === null ? 0 : self::base64Groesse($bin),
			];
		}
		return $r;
	}

	/** @return array{dateiname: string, mime: string, bytes: string}|null */
	public function anhang(\DOMDocument $doc, int $nr): ?array {
		$w = $doc->documentElement;
		if ($w === null || $nr < 1) {
			return null;
		}
		$ad = $this->x->elemente('cac:AdditionalDocumentReference', $w)[$nr - 1] ?? null;
		if ($ad === null) {
			return null;
		}
		$bin = $this->x->element('cac:Attachment/cbc:EmbeddedDocumentBinaryObject', $ad);
		return $bin === null ? null : self::dekodiere($bin, $this->x->text('cbc:ID', $ad));
	}

	/** @return Partei */
	private function partei(\DOMElement $p): array {
		$ustId = null;
		$steuernr = null;
		foreach ($this->x->elemente('cac:PartyTaxScheme', $p) as $ts) {
			$id = $this->t('cbc:CompanyID', $ts, 60);
			if (strtoupper((string)$this->x->text('cac:TaxScheme/cbc:ID', $ts)) === 'VAT') {
				$ustId ??= $id;
			} else {
				$steuernr ??= $id;
			}
		}
		$name = $this->t('cac:PartyLegalEntity/cbc:RegistrationName', $p) ?? $this->t('cac:PartyName/cbc:Name', $p);
		return [
			'name' => $name,
			'handelsname' => $this->t('cac:PartyName/cbc:Name', $p),
			'kennung' => $this->t('cac:PartyIdentification/cbc:ID[not(@schemeID="SEPA")]', $p, 200),
			'register' => $this->t('cac:PartyLegalEntity/cbc:CompanyID', $p, 200),
			'ust_id' => $ustId,
			'steuernr' => $steuernr,
			'e_adresse' => $this->t('cbc:EndpointID', $p, 300),
			'anschrift' => $this->anschrift($this->x->element('cac:PostalAddress', $p)),
			'kontakt' => [
				'name' => $this->t('cac:Contact/cbc:Name', $p, 300),
				'telefon' => $this->t('cac:Contact/cbc:Telephone', $p, 100),
				'email' => $this->t('cac:Contact/cbc:ElectronicMail', $p, 300),
			],
		];
	}

	/** @return Anschrift */
	private function anschrift(?\DOMElement $a): array {
		if ($a === null) {
			return Rechnung::leereAnschrift();
		}
		return [
			'strasse' => $this->t('cbc:StreetName', $a, 300),
			'zusatz' => $this->t('cbc:AdditionalStreetName', $a, 300) ?? $this->t('cac:AddressLine/cbc:Line', $a, 300),
			'plz' => $this->t('cbc:PostalZone', $a, 40),
			'ort' => $this->t('cbc:CityName', $a, 200),
			'region' => $this->t('cbc:CountrySubentity', $a, 200),
			'land' => $this->t('cac:Country/cbc:IdentificationCode', $a, 10),
		];
	}
}
