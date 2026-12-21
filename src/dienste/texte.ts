// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Anzeigetexte für Status, Rollen, Prüfergebnisse, Schnellcheck-Auffälligkeiten und Formate.
import type { Auffaelligkeit, BelegStatus, Erkennung, PruefErgebnis, Rolle, Verlauf } from './typen.ts'

import { t } from './l10n.ts'
import { datum, gebietsschema, geld } from './format.ts'
import { feldName } from './regelstand.ts'

const PROFILE: Record<string, string> = {
	xrechnung: 'XRechnung',
	'xrechnung-extension': 'XRechnung Extension',
	'xrechnung-cvd': 'XRechnung CVD',
	'facturx-xrechnung': 'ZUGFeRD XRECHNUNG',
	peppol: 'Peppol BIS Billing',
	nlcius: 'NLCIUS',
	'facturx-minimum': 'Factur-X/ZUGFeRD MINIMUM',
	'facturx-basicwl': 'Factur-X/ZUGFeRD BASIC WL',
	'facturx-basic': 'Factur-X/ZUGFeRD BASIC',
	'facturx-en16931': 'Factur-X/ZUGFeRD EN 16931',
	'facturx-extended': 'Factur-X/ZUGFeRD EXTENDED',
	en16931: 'EN 16931',
	zugferd1: 'ZUGFeRD 1.0',
}

/** Format-Schild, z. B. „XRechnung 3.0 · UBL“ oder „Factur-X/ZUGFeRD EN 16931 · PDF“. */
export function formatSchild(e: Pick<Erkennung, 'profil' | 'version' | 'syntax'>, ausPdf = false): string {
	const name = PROFILE[e.profil] ?? e.profil
	const version = e.profil.startsWith('xrechnung') && e.version !== '' ? ' ' + e.version : ''
	const syntax = ausPdf ? 'PDF' : e.syntax.toUpperCase()
	return name + version + ' · ' + syntax
}

/** Kurzname aus dem Metadatum „erechnung-format“ (z. B. „xrechnung-cii“). */
export function formatAusMetadatum(format: string | null | undefined): string {
	if (format === null || format === undefined || format === '') {
		return ''
	}
	const [familie, syntax] = format.split('-')
	const name = { xrechnung: 'XRechnung', peppol: 'Peppol', facturx: 'Factur-X/ZUGFeRD', en16931: 'EN 16931', zugferd1: 'ZUGFeRD 1.0' }[familie] ?? familie
	return syntax === undefined ? name : name + ' · ' + syntax.toUpperCase()
}

export function statusText(s: BelegStatus | string): string {
	switch (s) {
	case 'neu': return t('erechnung', 'New')
	case 'geprueft': return t('erechnung', 'Checked')
	case 'freigegeben': return t('erechnung', 'Approved')
	case 'bezahlt': return t('erechnung', 'Paid')
	case 'abgelehnt': return t('erechnung', 'Rejected')
	case 'dublette': return t('erechnung', 'Duplicate')
	case 'verworfen': return t('erechnung', 'Discarded')
	default: return s
	}
}

export function rolleText(r: Rolle | string): string {
	switch (r) {
	case 'bearbeiter': return t('erechnung', 'Clerk')
	case 'freigeber': return t('erechnung', 'Approver')
	case 'buchhaltung': return t('erechnung', 'Accounting')
	case 'leser': return t('erechnung', 'Reader')
	default: return r
	}
}

export function rolleErklaerung(r: Rolle): string {
	switch (r) {
	case 'bearbeiter': return t('erechnung', 'Uploads invoices, checks them, rejects them and decides on duplicates.')
	case 'freigeber': return t('erechnung', 'Approves checked invoices.')
	case 'buchhaltung': return t('erechnung', 'Marks invoices as paid and exports them.')
	case 'leser': return t('erechnung', 'Sees everything and can export a CSV, for example the tax advisor. Does not use a seat.')
	}
}

/** Prüf-Schild in der Liste (pruef_ergebnis des Belegs). */
export function pruefSchild(p: PruefErgebnis | string): { text: string, typ: 'ok' | 'warnung' | 'fehler' | 'neutral' } {
	switch (p) {
	case 'ok': return { text: t('erechnung', 'Valid'), typ: 'ok' }
	case 'hinweise': return { text: t('erechnung', 'Valid with notes'), typ: 'warnung' }
	case 'fehler': return { text: t('erechnung', 'Errors'), typ: 'fehler' }
	case 'unbekannt':
	case 'dienst_fehler': return { text: t('erechnung', 'Check failed'), typ: 'warnung' }
	case 'wartet': return { text: t('erechnung', 'Waiting for check'), typ: 'neutral' }
	default: return { text: t('erechnung', 'Not checked'), typ: 'neutral' }
	}
}

/** Ergebnis eines Prüfberichts des Prüfdienstes. */
export function berichtErgebnis(e: string): { text: string, typ: 'success' | 'warning' | 'error' } {
	switch (e) {
	case 'gueltig': return { text: t('erechnung', 'No errors found. The invoice meets the checked rules.'), typ: 'success' }
	case 'gueltig_mit_hinweisen': return { text: t('erechnung', 'No errors found, but there are notes.'), typ: 'warning' }
	default: return { text: t('erechnung', 'Errors found. The invoice does not meet the checked rules.'), typ: 'error' }
	}
}

/** „Lieferdatum, Abrechnungszeitraum oder Zeitraum der Position“ in der Sprache des Nutzers */
function oderListe(namen: string[]): string {
	try {
		return new Intl.ListFormat(gebietsschema(), { type: 'disjunction' }).format(namen)
	} catch {
		return namen.join(' / ')
	}
}

/** Satz zu einer Auffälligkeit des lokalen Schnellchecks. */
export function auffaelligText(a: Auffaelligkeit, waehrung: string | null): string {
	const soll = geld(a.soll ?? null, waehrung)
	const ist = a.ist ?? ''
	const istGeld = geld(a.ist ?? null, waehrung)
	switch (a.code) {
	case 'altes_format': return t('erechnung', 'Old format (ZUGFeRD 1.0). Only limited display is possible.')
	case 'nur_buchungshilfe': return t('erechnung', 'This profile is not a complete invoice in Germany. It only helps with booking.')
	case 'fehlt_nummer': return t('erechnung', 'The invoice number is missing.')
	case 'fehlt_datum': return t('erechnung', 'The invoice date is missing.')
	case 'fehlt_belegtyp': return t('erechnung', 'The document type is missing.')
	case 'fehlt_waehrung': return t('erechnung', 'The currency is missing.')
	case 'fehlt_verkaeufer': return t('erechnung', 'The seller name is missing.')
	case 'fehlt_kaeufer': return t('erechnung', 'The buyer name is missing.')
	case 'fehlt_steuerkennung': return t('erechnung', 'The seller has neither a VAT ID nor a tax number.')
	case 'fehlt_position': return t('erechnung', 'The invoice has no line items.')
	case 'datum_ungueltig': return t('erechnung', 'The invoice date is not a valid date: {ist}', { ist })
	case 'betrag_ungueltig': return t('erechnung', 'An amount cannot be read: {ist}', { ist })
	case 'summe_positionen': return t('erechnung', 'The line items add up to {soll}, but the invoice states {ist}.', { soll, ist: istGeld })
	case 'summe_netto': return t('erechnung', 'The net total should be {soll}, but the invoice states {ist}.', { soll, ist: istGeld })
	case 'summe_brutto': return t('erechnung', 'The gross total should be {soll}, but the invoice states {ist}.', { soll, ist: istGeld })
	case 'summe_zahlbetrag': return t('erechnung', 'The amount due should be {soll}, but the invoice states {ist}.', { soll, ist: istGeld })
	case 'steuer_zeile': return t('erechnung', 'A VAT amount should be {soll}, but the invoice states {ist}.', { soll, ist: istGeld })
	case 'summe_steuer': return t('erechnung', 'The VAT breakdown adds up to {soll}, but the total VAT is {ist}.', { soll, ist: istGeld })
	case 'summe_basis': return t('erechnung', 'The taxable amounts add up to {soll}, but the net total is {ist}.', { soll, ist: istGeld })
	case 'faellig_vor_datum': return t('erechnung', 'The due date is before the invoice date.')
	case 'iban_pruefziffer': return t('erechnung', 'The check digits of the IBAN {ist} are wrong.', { ist })
	case 'code_unbekannt': return t('erechnung', 'The code {ist} is not in the official code list for this field.', { ist })
	case 'version_veraltet': return a.soll
		? t('erechnung', 'This invoice uses {ist}. It was only accepted until {datum}; since then {soll} applies.', { ist, soll: a.soll, datum: datum(a.datum) })
		: t('erechnung', 'This invoice uses {ist}. It was only accepted until {datum}.', { ist, datum: datum(a.datum) })
	case 'version_neu': return a.datum
		? t('erechnung', 'This invoice uses {ist}, which only applies from {datum}.', { ist, datum: datum(a.datum) })
		: t('erechnung', 'This invoice uses {ist}, which is not in force yet.', { ist })
	case 'regel_fehlt': return t('erechnung', '{feld} is missing (rule {regel}).', { feld: oderListe((a.felder ?? [a.feld]).map((f) => feldName(f))), regel: a.regel ?? '' })
	case 'regel_wert': return t('erechnung', '{feld}: the value {ist} should not be used here (rule {regel}).', { feld: feldName(a.feld), ist, regel: a.regel ?? '' })
	case 'regel_format': return t('erechnung', '{feld} has an unexpected format: {ist} (rule {regel}).', { feld: feldName(a.feld), ist, regel: a.regel ?? '' })
	case 'regel_verboten': return t('erechnung', '{feld} should not be present here (rule {regel}).', { feld: feldName(a.feld), regel: a.regel ?? '' })
	default: return a.code
	}
}

/** Eintrag im Verlauf eines Belegs. */
export function verlaufText(v: Verlauf): string {
	if (v.aktion.startsWith('status_')) {
		switch (v.aktion.slice(7)) {
		case 'pruefen': return t('erechnung', 'Marked as checked')
		case 'freigeben': return t('erechnung', 'Approved')
		case 'bezahlt': return t('erechnung', 'Marked as paid')
		case 'ablehnen': return t('erechnung', 'Rejected')
		case 'behalten': return t('erechnung', 'Duplicate kept and filed')
		case 'verwerfen': return t('erechnung', 'Duplicate discarded')
		case 'zurueck': return t('erechnung', 'Status reset')
		}
	}
	switch (v.aktion) {
	case 'eingang': return t('erechnung', 'Received')
	case 'dublette': return t('erechnung', 'Received as possible duplicate')
	case 'felder': return t('erechnung', 'Fields entered by hand')
	case 'pruefung': return t('erechnung', 'Checked by the check service')
	case 'sperre': return t('erechnung', 'Locked against changes')
	case 'sperre_aufgehoben': return t('erechnung', 'Lock lifted')
	case 'integritaet': return t('erechnung', 'Integrity check')
	case 'export': return t('erechnung', 'Exported')
	default: return v.aktion
	}
}

/** Quelle eines Eingangs (Notiz der Verlaufseinträge „eingang“ und „dublette“): interner Wert → Text. */
export function quelleText(q: string): string {
	switch (q) {
	case 'ordner': return t('erechnung', 'Source: folder')
	case 'upload': return t('erechnung', 'Source: upload')
	case 'mail': return t('erechnung', 'Source: email')
	default: return q
	}
}

/** Notiz eines Verlaufseintrags in Worten: bei Eingängen die übersetzte Quelle, sonst der Text, den jemand eingegeben hat. */
export function verlaufNotiz(v: Verlauf): string {
	if (v.notiz === null || v.notiz === '') {
		return ''
	}
	return v.aktion === 'eingang' || v.aktion === 'dublette' ? quelleText(v.notiz) : v.notiz
}

/** Wer? Anzeigename, sonst die ID. */
export function nutzerName(uid: string | null | undefined, name?: string | null): string {
	return name !== undefined && name !== null && name !== '' ? name : (uid ?? '')
}

/** Warum eine Aktion nicht geht (aktionen[…].grund). */
export function gesperrtGrund(grund: string | null): string {
	switch (grund) {
	case 'vier_augen': return t('erechnung', 'Four-eyes rule: you checked this invoice yourself, so another person has to approve it.')
	case 'rolle': return t('erechnung', 'Your role in this inbox does not allow this action.')
	case 'status': return t('erechnung', 'Not possible in the current status.')
	case 'plus': return t('erechnung', 'This action needs Plus.')
	default: return t('erechnung', 'Not possible right now.')
	}
}

/**
 * Belegte Plätze für Verwaltung und Assistent (gleiche Formatierung an beiden Stellen). Grenze 0 heißt unbegrenzt
 * (Plaetze::ueberschritten), dann kein Bruch wie „1 von 0“ (Prüfbericht 20.12., W08); null = keine Lizenz, nichts zeigen.
 */
export function plaetzeText(p: { genutzt: number, grenze: number | null }): string {
	if (p.grenze === null) {
		return ''
	}
	if (p.grenze <= 0) {
		return t('erechnung', 'Seats in use: {used} (unlimited)', { used: p.genutzt })
	}
	return t('erechnung', 'Seats in use: {used} of {limit}', { used: p.genutzt, limit: p.grenze })
}
