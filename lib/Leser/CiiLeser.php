<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Leser;

use OCA\ERechnung\Modell\Rechnung;

/**
 * Liest UN/CEFACT CII D16B (XRechnung CII, ZUGFeRD 2.x / Factur-X alle Profile, EN 16931) in das Modell.
 *
 * @psalm-import-type Partei from Rechnung
 * @psalm-import-type Anschrift from Rechnung
 */
final class CiiLeser extends LeserBasis {
	public function lies(\DOMDocument $doc): Rechnung {
		$r = new Rechnung();
		$w = $doc->documentElement;
		if ($w === null) {
			return $r;
		}
		$r->kennung = $this->t('rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID', $w, 300);
		$r->prozess = $this->t('rsm:ExchangedDocumentContext/ram:BusinessProcessSpecifiedDocumentContextParameter/ram:ID', $w, 300);
		$d = $this->x->element('rsm:ExchangedDocument', $w);
		if ($d !== null) {
			$r->nummer = $this->t('ram:ID', $d, 200);
			$r->belegtyp = $this->t('ram:TypeCode', $d, 10);
			$r->datum = $this->datum('ram:IssueDateTime/udt:DateTimeString', $d);
			foreach ($this->x->elemente('ram:IncludedNote', $d) as $n) {
				$inhalt = $this->t('ram:Content', $n, 10000);
				if ($inhalt !== null) {
					$code = $this->x->text('ram:SubjectCode', $n);
					$r->bemerkungen[] = $code === null ? $inhalt : '#' . $code . '# ' . $inhalt;
				}
				if (count($r->bemerkungen) >= 50) {
					break;
				}
			}
		}
		$tx = $this->x->element('rsm:SupplyChainTradeTransaction', $w);
		if ($tx === null) {
			return $r;
		}

		$ag = $this->x->element('ram:ApplicableHeaderTradeAgreement', $tx);
		if ($ag !== null) {
			$r->kaeuferReferenz = $this->t('ram:BuyerReference', $ag, 200);
			$v = $this->x->element('ram:SellerTradeParty', $ag);
			if ($v !== null) {
				$r->verkaeufer = $this->partei($v);
			}
			$k = $this->x->element('ram:BuyerTradeParty', $ag);
			if ($k !== null) {
				$r->kaeufer = $this->partei($k);
			}
			$sv = $this->x->element('ram:SellerTaxRepresentativeTradeParty', $ag);
			if ($sv !== null) {
				$r->steuervertreter = $this->partei($sv);
			}
			$r->bestellnr = $this->t('ram:BuyerOrderReferencedDocument/ram:IssuerAssignedID', $ag, 200);
			$r->auftragsnr = $this->t('ram:SellerOrderReferencedDocument/ram:IssuerAssignedID', $ag, 200);
			$r->vertragsnr = $this->t('ram:ContractReferencedDocument/ram:IssuerAssignedID', $ag, 200);
			$r->projekt = $this->t('ram:SpecifiedProcuringProject/ram:ID', $ag, 200);
			$nr = 0;
			foreach ($this->x->elemente('ram:AdditionalReferencedDocument', $ag) as $ad) {
				$nr++;
				$bin = $this->x->element('ram:AttachmentBinaryObject', $ad);
				$url = $this->t('ram:URIID', $ad, 1000);
				if ($bin === null && $url === null) {
					continue;
				}
				$r->anhaenge[] = [
					'nr' => $nr,
					'id' => $this->t('ram:IssuerAssignedID', $ad, 200),
					'beschreibung' => $this->t('ram:Name', $ad),
					'url' => $url,
					'dateiname' => $bin === null ? null : self::kuerze($bin->getAttribute('filename'), 200),
					'mime' => $bin === null ? null : self::kuerze($bin->getAttribute('mimeCode'), 100),
					'groesse' => $bin === null ? 0 : self::base64Groesse($bin),
				];
			}
		}

		$lf = $this->x->element('ram:ApplicableHeaderTradeDelivery', $tx);
		if ($lf !== null) {
			$st = $this->x->element('ram:ShipToTradeParty', $lf);
			$r->lieferung = [
				'name' => $st === null ? null : $this->t('ram:Name', $st),
				'ort_kennung' => $st === null ? null : ($this->t('ram:ID', $st, 200) ?? $this->t('ram:GlobalID', $st, 200)),
				'anschrift' => $this->anschrift($st === null ? null : $this->x->element('ram:PostalTradeAddress', $st)),
			];
			$r->leistungsdatum = $this->datum('ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString', $lf);
		}

		$s = $this->x->element('ram:ApplicableHeaderTradeSettlement', $tx);
		if ($s !== null) {
			$r->waehrung = $this->t('ram:InvoiceCurrencyCode', $s, 10);
			$r->steuerwaehrung = $this->t('ram:TaxCurrencyCode', $s, 10);
			$r->zahlung['verwendungszweck'] = $this->t('ram:PaymentReference', $s, 300);
			$r->zahlung['glaeubiger_id'] = $this->t('ram:CreditorReferenceID', $s, 100);
			$ze = $this->x->element('ram:PayeeTradeParty', $s);
			if ($ze !== null) {
				$r->zahlungsempfaenger = $this->partei($ze);
			}
			$erste = true;
			foreach ($this->x->elemente('ram:SpecifiedTradeSettlementPaymentMeans', $s) as $pm) {
				if ($erste) {
					$r->zahlung['art_code'] = $this->t('ram:TypeCode', $pm, 10);
					$r->zahlung['art_text'] = $this->t('ram:Information', $pm, 300);
					$r->zahlung['karte'] = $this->t('ram:ApplicableTradeSettlementFinancialCard/ram:ID', $pm, 40);
					$r->zahlung['belastetes_konto'] = $this->t('ram:PayerPartyDebtorFinancialAccount/ram:IBANID', $pm, 60);
					$erste = false;
				}
				$konto = $this->x->element('ram:PayeePartyCreditorFinancialAccount', $pm);
				if ($konto !== null && count($r->zahlung['konten']) < 10) {
					$r->zahlung['konten'][] = [
						'iban' => $this->t('ram:IBANID', $konto, 60) ?? $this->t('ram:ProprietaryID', $konto, 60),
						'name' => $this->t('ram:AccountName', $konto, 200),
						'bic' => $this->t('ram:PayeeSpecifiedCreditorFinancialInstitution/ram:BICID', $pm, 20),
					];
				}
			}
			foreach ($this->x->elemente('ram:ApplicableTradeTax', $s) as $tt) {
				$r->steuern[] = [
					'kategorie' => $this->t('ram:CategoryCode', $tt, 10),
					'satz' => $this->t('ram:RateApplicablePercent', $tt, 20),
					'basis' => $this->b('ram:BasisAmount', $tt),
					'betrag' => $this->b('ram:CalculatedAmount', $tt),
					'befreiungsgrund' => $this->t('ram:ExemptionReason', $tt),
					'befreiungs_code' => $this->t('ram:ExemptionReasonCode', $tt, 40),
				];
			}
			$r->zeitraumVon = $this->datum('ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString', $s);
			$r->zeitraumBis = $this->datum('ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString', $s);
			foreach ($this->x->elemente('ram:SpecifiedTradeAllowanceCharge', $s) as $ac) {
				$r->zuabschlaege[] = [
					'zuschlag' => strtolower((string)$this->x->text('ram:ChargeIndicator/udt:Indicator', $ac)) === 'true',
					'betrag' => $this->b('ram:ActualAmount', $ac),
					'basis' => $this->b('ram:BasisAmount', $ac),
					'prozent' => $this->t('ram:CalculationPercent', $ac, 20),
					'grund' => $this->t('ram:Reason', $ac),
					'grund_code' => $this->t('ram:ReasonCode', $ac, 10),
					'steuerkategorie' => $this->t('ram:CategoryTradeTax/ram:CategoryCode', $ac, 10),
					'steuersatz' => $this->t('ram:CategoryTradeTax/ram:RateApplicablePercent', $ac, 20),
				];
			}
			$bedingungen = [];
			foreach ($this->x->elemente('ram:SpecifiedTradePaymentTerms', $s) as $pt) {
				$text = $this->t('ram:Description', $pt, 5000);
				if ($text !== null) {
					$bedingungen[] = $text;
				}
				$r->faellig ??= $this->datum('ram:DueDateDateTime/udt:DateTimeString', $pt);
				$r->zahlung['mandat'] ??= $this->t('ram:DirectDebitMandateID', $pt, 100);
			}
			$r->zahlung['bedingungen'] = $bedingungen === [] ? null : implode("\n", $bedingungen);
			$sum = $this->x->element('ram:SpecifiedTradeSettlementHeaderMonetarySummation', $s);
			if ($sum !== null) {
				$r->summen['positionen'] = $this->b('ram:LineTotalAmount', $sum);
				$r->summen['zuschlaege'] = $this->b('ram:ChargeTotalAmount', $sum);
				$r->summen['abschlaege'] = $this->b('ram:AllowanceTotalAmount', $sum);
				$r->summen['netto'] = $this->b('ram:TaxBasisTotalAmount', $sum);
				foreach ($this->x->elemente('ram:TaxTotalAmount', $sum) as $tta) {
					$wae = $tta->getAttribute('currencyID');
					$wert = $this->b('.', $tta);
					if ($wae !== '' && $r->steuerwaehrung !== null && $wae === $r->steuerwaehrung && $wae !== $r->waehrung) {
						$r->summen['steuer_steuerwaehrung'] = $wert;
					} else {
						$r->summen['steuer'] ??= $wert;
					}
				}
				$r->summen['rundung'] = $this->b('ram:RoundingAmount', $sum);
				$r->summen['brutto'] = $this->b('ram:GrandTotalAmount', $sum);
				$r->summen['vorausbezahlt'] = $this->b('ram:TotalPrepaidAmount', $sum);
				$r->summen['zahlbetrag'] = $this->b('ram:DuePayableAmount', $sum);
			}
			$r->vorherigeRechnung = $this->t('ram:InvoiceReferencedDocument/ram:IssuerAssignedID', $s, 200);
			$r->vorherigeDatum = $this->datum('ram:InvoiceReferencedDocument/ram:FormattedIssueDateTime/qdt:DateTimeString', $s);
		}

		foreach ($this->x->elemente('ram:IncludedSupplyChainTradeLineItem', $tx) as $z) {
			if (count($r->positionen) >= Rechnung::MAX_POSITIONEN) {
				$r->positionenGekuerzt = true;
				break;
			}
			$r->positionen[] = [
				'id' => $this->t('ram:AssociatedDocumentLineDocument/ram:LineID', $z, 100),
				'notiz' => $this->t('ram:AssociatedDocumentLineDocument/ram:IncludedNote/ram:Content', $z),
				'menge' => $this->t('ram:SpecifiedLineTradeDelivery/ram:BilledQuantity', $z, 40),
				'einheit' => $this->x->attr('ram:SpecifiedLineTradeDelivery/ram:BilledQuantity', 'unitCode', $z),
				'netto' => $this->b('ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount', $z),
				'preis' => $this->b('ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:ChargeAmount', $z),
				'preisbasis' => $this->t('ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:BasisQuantity', $z, 40),
				'name' => $this->t('ram:SpecifiedTradeProduct/ram:Name', $z),
				'beschreibung' => $this->t('ram:SpecifiedTradeProduct/ram:Description', $z, 5000),
				'artikelnr' => $this->t('ram:SpecifiedTradeProduct/ram:SellerAssignedID', $z, 200),
				'kaeufer_artikelnr' => $this->t('ram:SpecifiedTradeProduct/ram:BuyerAssignedID', $z, 200),
				'steuerkategorie' => $this->t('ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode', $z, 10),
				'steuersatz' => $this->t('ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent', $z, 20),
				'von' => $this->datum('ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString', $z),
				'bis' => $this->datum('ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString', $z),
				'bestellposition' => $this->t('ram:SpecifiedLineTradeAgreement/ram:BuyerOrderReferencedDocument/ram:LineID', $z, 100),
				'art' => $this->t('ram:AssociatedDocumentLineDocument/ram:LineStatusReasonCode', $z, 20),
				'eltern' => $this->t('ram:AssociatedDocumentLineDocument/ram:ParentLineID', $z, 100),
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
		$ad = $this->x->elemente('rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument', $w)[$nr - 1] ?? null;
		if ($ad === null) {
			return null;
		}
		$bin = $this->x->element('ram:AttachmentBinaryObject', $ad);
		return $bin === null ? null : self::dekodiere($bin, $this->x->text('ram:IssuerAssignedID', $ad));
	}

	private function datum(string $ausdruck, \DOMNode $ctx): ?string {
		$e = $this->x->element($ausdruck, $ctx);
		if ($e === null) {
			return null;
		}
		$f = $e->getAttribute('format');
		return self::ciiDatum($e->textContent, $f === '' ? null : $f);
	}

	/** @return Partei */
	private function partei(\DOMElement $p): array {
		$ustId = null;
		$steuernr = null;
		foreach ($this->x->elemente('ram:SpecifiedTaxRegistration/ram:ID', $p) as $id) {
			$wert = self::kuerze($id->textContent, 60);
			if ($id->getAttribute('schemeID') === 'VA') {
				$ustId ??= $wert;
			} else {
				$steuernr ??= $wert;
			}
		}
		return [
			'name' => $this->t('ram:Name', $p),
			'handelsname' => $this->t('ram:SpecifiedLegalOrganization/ram:TradingBusinessName', $p),
			'kennung' => $this->t('ram:ID', $p, 200) ?? $this->t('ram:GlobalID', $p, 200),
			'register' => $this->t('ram:SpecifiedLegalOrganization/ram:ID', $p, 200),
			'ust_id' => $ustId,
			'steuernr' => $steuernr,
			'e_adresse' => $this->t('ram:URIUniversalCommunication/ram:URIID', $p, 300),
			'anschrift' => $this->anschrift($this->x->element('ram:PostalTradeAddress', $p)),
			'kontakt' => [
				'name' => $this->t('ram:DefinedTradeContact/ram:PersonName', $p, 300) ?? $this->t('ram:DefinedTradeContact/ram:DepartmentName', $p, 300),
				'telefon' => $this->t('ram:DefinedTradeContact/ram:TelephoneUniversalCommunication/ram:CompleteNumber', $p, 100),
				'email' => $this->t('ram:DefinedTradeContact/ram:EmailURIUniversalCommunication/ram:URIID', $p, 300),
			],
		];
	}

	/** @return Anschrift */
	private function anschrift(?\DOMElement $a): array {
		if ($a === null) {
			return Rechnung::leereAnschrift();
		}
		return [
			'strasse' => $this->t('ram:LineOne', $a, 300),
			'zusatz' => $this->t('ram:LineTwo', $a, 300),
			'plz' => $this->t('ram:PostcodeCode', $a, 40),
			'ort' => $this->t('ram:CityName', $a, 200),
			'region' => $this->t('ram:CountrySubDivisionName', $a, 200),
			'land' => $this->t('ram:CountryID', $a, 10),
		];
	}
}
