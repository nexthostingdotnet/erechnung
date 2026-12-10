// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Codelisten der EN 16931 als übersetzbare Tabellen: Belegtypen (UNTDID 1001), Zahlungsarten (UNTDID 4461),
// Steuerkategorien (UNTDID 5305), Befreiungsgründe (VATEX) und die häufigen Einheiten (UN/ECE Rec 20/21).
// Unbekannter Code → der Code selbst im Klartext. Die Tabellen werden erst beim Aufruf gebaut, damit t() die
// Sprache des Nutzers trifft.
import { t } from './l10n.ts'

type Tabelle = Record<string, string>

function nachschlagen(tabelle: () => Tabelle, code: string | null | undefined): string {
	if (code === null || code === undefined) {
		return ''
	}
	const c = code.trim()
	return tabelle()[c] ?? tabelle()[c.toUpperCase()] ?? c
}

/** UNTDID 1001: die in der EN 16931 zugelassenen Belegtypen (BT-3). */
function belegtypen(): Tabelle {
	return {
		71: t('erechnung', 'Request for payment'),
		80: t('erechnung', 'Debit note related to goods or services'),
		82: t('erechnung', 'Metered services invoice'),
		84: t('erechnung', 'Debit note related to financial adjustments'),
		102: t('erechnung', 'Tax notification'),
		218: t('erechnung', 'Final payment request based on completion of work'),
		219: t('erechnung', 'Payment request for completed units'),
		261: t('erechnung', 'Self billed credit note'),
		262: t('erechnung', 'Consolidated credit note'),
		295: t('erechnung', 'Price variation invoice'),
		296: t('erechnung', 'Credit note for price variation'),
		308: t('erechnung', 'Delcredere credit note'),
		325: t('erechnung', 'Proforma invoice'),
		326: t('erechnung', 'Partial invoice'),
		331: t('erechnung', 'Commercial invoice which includes a packing list'),
		380: t('erechnung', 'Invoice'),
		381: t('erechnung', 'Credit note'),
		382: t('erechnung', 'Commission note'),
		383: t('erechnung', 'Debit note'),
		384: t('erechnung', 'Corrected invoice'),
		385: t('erechnung', 'Consolidated invoice'),
		386: t('erechnung', 'Prepayment invoice'),
		387: t('erechnung', 'Hire invoice'),
		388: t('erechnung', 'Tax invoice'),
		389: t('erechnung', 'Self-billed invoice'),
		390: t('erechnung', 'Delcredere invoice'),
		393: t('erechnung', 'Factored invoice'),
		394: t('erechnung', 'Lease invoice'),
		395: t('erechnung', 'Consignment invoice'),
		396: t('erechnung', 'Factored credit note'),
		420: t('erechnung', 'Optical character reading (OCR) payment credit note'),
		456: t('erechnung', 'Debit advice'),
		457: t('erechnung', 'Reversal of debit'),
		458: t('erechnung', 'Reversal of credit'),
		527: t('erechnung', 'Self billed debit note'),
		532: t('erechnung', 'Forwarder\'s credit note'),
		553: t('erechnung', 'Forwarder\'s invoice discrepancy report'),
		575: t('erechnung', 'Insurer\'s invoice'),
		623: t('erechnung', 'Forwarder\'s invoice'),
		633: t('erechnung', 'Port charges document'),
		751: t('erechnung', 'Invoice information for accounting purposes'),
		780: t('erechnung', 'Freight invoice'),
		817: t('erechnung', 'Claim notification'),
		870: t('erechnung', 'Consular invoice'),
		875: t('erechnung', 'Partial construction invoice'),
		876: t('erechnung', 'Partial final construction invoice'),
		877: t('erechnung', 'Final construction invoice'),
		935: t('erechnung', 'Customs invoice'),
	}
}

/** UNTDID 4461: Zahlungsarten (BT-81). */
function zahlungsarten(): Tabelle {
	return {
		1: t('erechnung', 'Not defined'),
		10: t('erechnung', 'Cash'),
		20: t('erechnung', 'Cheque'),
		30: t('erechnung', 'Credit transfer'),
		31: t('erechnung', 'Debit transfer'),
		42: t('erechnung', 'Payment to bank account'),
		48: t('erechnung', 'Bank card'),
		49: t('erechnung', 'Direct debit'),
		54: t('erechnung', 'Credit card'),
		55: t('erechnung', 'Debit card'),
		57: t('erechnung', 'Standing agreement'),
		58: t('erechnung', 'SEPA credit transfer'),
		59: t('erechnung', 'SEPA direct debit'),
		68: t('erechnung', 'Online payment service'),
		97: t('erechnung', 'Clearing between partners'),
		ZZZ: t('erechnung', 'Mutually defined'),
	}
}

/** UNTDID 5305: Umsatzsteuerkategorien (BT-118, BT-151). */
function steuerkategorien(): Tabelle {
	return {
		S: t('erechnung', 'Standard rate'),
		Z: t('erechnung', 'Zero rated goods'),
		E: t('erechnung', 'Exempt from tax'),
		AE: t('erechnung', 'Reverse charge'),
		K: t('erechnung', 'Intra-community supply (VAT exempt)'),
		G: t('erechnung', 'Export outside the EU (tax not charged)'),
		O: t('erechnung', 'Not subject to VAT'),
		L: t('erechnung', 'Canary Islands general indirect tax (IGIC)'),
		M: t('erechnung', 'Tax for production, services and importation in Ceuta and Melilla (IPSI)'),
		B: t('erechnung', 'Transferred VAT (Italy)'),
	}
}

/** VATEX: Befreiungsgründe (BT-121). Artikel-Codes (VATEX-EU-132-1A …) baut befreiung() aus dem Muster. */
function befreiungen(): Tabelle {
	return {
		'VATEX-EU-AE': t('erechnung', 'Reverse charge'),
		'VATEX-EU-D': t('erechnung', 'Intra-community acquisition of second hand means of transport'),
		'VATEX-EU-F': t('erechnung', 'Intra-community acquisition of second hand goods'),
		'VATEX-EU-G': t('erechnung', 'Export outside the EU'),
		'VATEX-EU-I': t('erechnung', 'Intra-community acquisition of works of art'),
		'VATEX-EU-IC': t('erechnung', 'Intra-community supply'),
		'VATEX-EU-J': t('erechnung', 'Intra-community acquisition of collectors items and antiques'),
		'VATEX-EU-O': t('erechnung', 'Not subject to VAT'),
		'VATEX-FR-FRANCHISE': t('erechnung', 'France: VAT exemption for small businesses'),
		'VATEX-FR-CNWVAT': t('erechnung', 'France: domestic credit note without VAT'),
	}
}

/** UN/ECE Rec 20 und Rec 21: die häufigsten Einheiten (BT-130). */
function einheiten(): Tabelle {
	return {
		C62: t('erechnung', 'piece'),
		H87: t('erechnung', 'piece'),
		EA: t('erechnung', 'each'),
		NAR: t('erechnung', 'number of articles'),
		NPR: t('erechnung', 'number of pairs'),
		PR: t('erechnung', 'pair'),
		SET: t('erechnung', 'set'),
		DZN: t('erechnung', 'dozen'),
		LS: t('erechnung', 'lump sum'),
		E48: t('erechnung', 'service unit'),
		P1: t('erechnung', 'percent'),
		ZZ: t('erechnung', 'mutually defined'),
		SEC: t('erechnung', 'second'),
		MIN: t('erechnung', 'minute'),
		HUR: t('erechnung', 'hour'),
		DAY: t('erechnung', 'day'),
		E49: t('erechnung', 'working day'),
		WEE: t('erechnung', 'week'),
		MON: t('erechnung', 'month'),
		QAN: t('erechnung', 'quarter'),
		ANN: t('erechnung', 'year'),
		MGM: t('erechnung', 'milligram'),
		GRM: t('erechnung', 'gram'),
		KGM: t('erechnung', 'kilogram'),
		TNE: t('erechnung', 'tonne'),
		LBR: t('erechnung', 'pound'),
		ONZ: t('erechnung', 'ounce'),
		MMT: t('erechnung', 'millimetre'),
		CMT: t('erechnung', 'centimetre'),
		DMT: t('erechnung', 'decimetre'),
		MTR: t('erechnung', 'metre'),
		KMT: t('erechnung', 'kilometre'),
		INH: t('erechnung', 'inch'),
		FOT: t('erechnung', 'foot'),
		SMI: t('erechnung', 'mile'),
		CMK: t('erechnung', 'square centimetre'),
		MTK: t('erechnung', 'square metre'),
		KMK: t('erechnung', 'square kilometre'),
		HAR: t('erechnung', 'hectare'),
		CMQ: t('erechnung', 'cubic centimetre'),
		MTQ: t('erechnung', 'cubic metre'),
		MLT: t('erechnung', 'millilitre'),
		CLT: t('erechnung', 'centilitre'),
		LTR: t('erechnung', 'litre'),
		HLT: t('erechnung', 'hectolitre'),
		GLL: t('erechnung', 'gallon (US)'),
		WHR: t('erechnung', 'watt hour'),
		KWH: t('erechnung', 'kilowatt hour'),
		MWH: t('erechnung', 'megawatt hour'),
		KWT: t('erechnung', 'kilowatt'),
		AD: t('erechnung', 'byte'),
		'2P': t('erechnung', 'kilobyte'),
		'4L': t('erechnung', 'megabyte'),
		E34: t('erechnung', 'gigabyte'),
		E35: t('erechnung', 'terabyte'),
		TKM: t('erechnung', 'tonne kilometre'),
		XBX: t('erechnung', 'box'),
		XCT: t('erechnung', 'carton'),
		XPK: t('erechnung', 'package'),
		XPA: t('erechnung', 'packet'),
		XPX: t('erechnung', 'pallet'),
		XBO: t('erechnung', 'bottle'),
		XBG: t('erechnung', 'bag'),
		XSA: t('erechnung', 'sack'),
		XCR: t('erechnung', 'crate'),
		XRO: t('erechnung', 'roll'),
		XPC: t('erechnung', 'parcel'),
		XCN: t('erechnung', 'container'),
		XTU: t('erechnung', 'tube'),
		XBE: t('erechnung', 'bundle'),
		XCA: t('erechnung', 'can'),
		XDR: t('erechnung', 'drum'),
		XKG: t('erechnung', 'keg'),
		XST: t('erechnung', 'sheet'),
		XRL: t('erechnung', 'reel'),
		XUN: t('erechnung', 'unit'),
	}
}

export function belegtyp(code: string | null | undefined): string {
	return nachschlagen(belegtypen, code)
}

export function zahlungsart(code: string | null | undefined): string {
	return nachschlagen(zahlungsarten, code)
}

export function steuerkategorie(code: string | null | undefined): string {
	return nachschlagen(steuerkategorien, code)
}

export function einheit(code: string | null | undefined): string {
	return nachschlagen(einheiten, code)
}

/** Befreiungsgrund; Artikel-Codes der Richtlinie 2006/112/EG werden zu einem Satz mit der Artikelnummer. */
export function befreiung(code: string | null | undefined): string {
	if (code === null || code === undefined) {
		return ''
	}
	const c = code.trim().toUpperCase()
	const fest = befreiungen()[c]
	if (fest !== undefined) {
		return fest
	}
	const m = /^VATEX-EU-(\d{2,3})(?:-(\d+)?([A-Z]+)?)?$/.exec(c)
	if (m !== null) {
		const artikel = m[1] + (m[2] !== undefined ? ' (' + m[2] + ')' : '') + (m[3] !== undefined ? ' (' + m[3].toLowerCase() + ')' : '')
		return t('erechnung', 'Exempt under article {artikel} of the VAT Directive 2006/112/EC', { artikel })
	}
	return code.trim()
}

/** Ist der Belegtyp eine Gutschrift (Beträge mit umgekehrtem Vorzeichen zu lesen)? */
export function istGutschrift(code: string | null | undefined): boolean {
	return ['81', '83', '261', '262', '296', '308', '381', '396', '420', '458', '532'].includes((code ?? '').trim())
}
