// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Anzeige des Regelstands der lokalen Prüfung: Herkunft und Datum, Texte aus dem Paket in der Sprache des Nutzers,
// Namen der Felder, auf die sich Regeln beziehen.
import type { MehrsprachigerText, RegelstandFormat, RegelstandFrist, RegelstandInfo, RegelstandNeuerung } from './typen.ts'

import { getLanguage } from '@nextcloud/l10n'
import { datum } from './format.ts'
import { t } from './l10n.ts'

/** Text eines Pakets in der Sprache des Nutzers, sonst Englisch. */
export function textIn(text: MehrsprachigerText | null | undefined): string {
	if (!text) {
		return ''
	}
	let sprache = 'en'
	try {
		sprache = getLanguage().split(/[_-]/)[0].toLowerCase()
	} catch {
		// Sprache unbekannt: Englisch
	}
	return text[sprache] ?? text.en ?? ''
}

/** Eine Zeile zur Herkunft: „Regelstand vom …, Quelle: Nexthosting“ oder eingebauter Stand mit Hinweis. */
export function regelstandZeile(info: RegelstandInfo, plus: boolean): string {
	const werte = { datum: datum(info.stand) }
	if (info.quelle === 'paket') {
		return t('erechnung', 'Rules as of {datum}, source: Nexthosting', werte)
	}
	if (plus) {
		return t('erechnung', 'Built-in rules as of {datum}. The current rules are fetched in the background.', werte)
	}
	return t('erechnung', 'Built-in rules as of {datum}. With Plus the rules are kept up to date.', werte)
}

export function formatStatus(f: RegelstandFormat): string {
	switch (f.status) {
	case 'gilt': return f.gilt_ab
		? t('erechnung', 'valid since {datum}', { datum: datum(f.gilt_ab) })
		: t('erechnung', 'valid')
	case 'veraltet': return t('erechnung', 'accepted until {datum}', { datum: datum(f.gilt_bis) })
	case 'kuenftig': return t('erechnung', 'valid from {datum}', { datum: datum(f.gilt_ab) })
	default: return t('erechnung', 'announced')
	}
}

export function neuerungArt(n: RegelstandNeuerung): string {
	switch (n.art) {
	case 'neu': return t('erechnung', 'New')
	case 'geaendert': return t('erechnung', 'Changed')
	case 'entfallen': return t('erechnung', 'Dropped')
	case 'angekuendigt': return t('erechnung', 'Announced')
	default: return t('erechnung', 'New release')
	}
}

export function fristArt(f: RegelstandFrist): string {
	switch (f.art) {
	case 'empfang': return t('erechnung', 'Receiving')
	case 'ausstellen': return t('erechnung', 'Issuing')
	case 'uebergang': return t('erechnung', 'Transition')
	case 'b2g': return t('erechnung', 'Public sector')
	default: return t('erechnung', 'Outlook')
	}
}

/** Land einer Frist (ISO-Code oder „EU“) */
export function fristLand(code: string): string {
	if (code === 'EU') {
		return t('erechnung', 'EU')
	}
	try {
		return new Intl.DisplayNames([getLanguage().replace('_', '-')], { type: 'region' }).of(code) ?? code
	} catch {
		return code
	}
}

/** Name eines Feldes der EN 16931, auf das sich eine Regel bezieht; unbekannte mit ihrer Nummer. */
export function feldName(feld: string | null): string {
	switch (feld) {
	case 'BT-1': return t('erechnung', 'Invoice number')
	case 'BT-2': return t('erechnung', 'Invoice date')
	case 'BT-3': return t('erechnung', 'Document type')
	case 'BT-5': return t('erechnung', 'Currency')
	case 'BT-9': return t('erechnung', 'Due date')
	case 'BT-10': return t('erechnung', 'Buyer reference (Leitweg-ID)')
	case 'BT-11': return t('erechnung', 'Project')
	case 'BT-12': return t('erechnung', 'Contract')
	case 'BT-13': return t('erechnung', 'Purchase order')
	case 'BT-14': return t('erechnung', 'Sales order')
	case 'BT-23': return t('erechnung', 'Business process')
	case 'BT-24': return t('erechnung', 'Specification')
	case 'BT-25': return t('erechnung', 'Preceding invoice')
	case 'BT-27': return t('erechnung', 'Seller')
	case 'BT-29': return t('erechnung', 'Seller identifier')
	case 'BT-31': return t('erechnung', 'Seller VAT ID')
	case 'BT-32': return t('erechnung', 'Seller tax number')
	case 'BT-34': return t('erechnung', 'Seller electronic address')
	case 'BT-35': return t('erechnung', 'Seller street')
	case 'BT-37': return t('erechnung', 'Seller city')
	case 'BT-38': return t('erechnung', 'Seller post code')
	case 'BT-40': return t('erechnung', 'Seller country')
	case 'BG-6': return t('erechnung', 'Seller contact')
	case 'BT-41': return t('erechnung', 'Seller contact person')
	case 'BT-42': return t('erechnung', 'Seller phone number')
	case 'BT-43': return t('erechnung', 'Seller email address')
	case 'BT-44': return t('erechnung', 'Buyer')
	case 'BT-46': return t('erechnung', 'Buyer identifier')
	case 'BT-48': return t('erechnung', 'Buyer VAT ID')
	case 'BT-49': return t('erechnung', 'Buyer electronic address')
	case 'BT-50': return t('erechnung', 'Buyer street')
	case 'BT-52': return t('erechnung', 'Buyer city')
	case 'BT-53': return t('erechnung', 'Buyer post code')
	case 'BT-55': return t('erechnung', 'Buyer country')
	case 'BT-63': return t('erechnung', 'VAT ID of the tax representative')
	case 'BT-72': return t('erechnung', 'Delivery date')
	case 'BG-14': return t('erechnung', 'Invoicing period')
	case 'BG-15': return t('erechnung', 'Delivery address')
	case 'BT-77': return t('erechnung', 'Delivery city')
	case 'BT-78': return t('erechnung', 'Delivery post code')
	case 'BT-80': return t('erechnung', 'Delivery country')
	case 'BG-16': return t('erechnung', 'Payment instructions')
	case 'BT-81': return t('erechnung', 'Payment means')
	case 'BT-83': return t('erechnung', 'Payment reference')
	case 'BG-17': return t('erechnung', 'Bank account for the transfer')
	case 'BT-84': return t('erechnung', 'IBAN')
	case 'BG-18':
	case 'BT-87': return t('erechnung', 'Card')
	case 'BG-19': return t('erechnung', 'Direct debit')
	case 'BT-89': return t('erechnung', 'Mandate reference')
	case 'BT-90': return t('erechnung', 'Creditor ID')
	case 'BT-91': return t('erechnung', 'Debited account')
	case 'BG-23': return t('erechnung', 'VAT breakdown')
	case 'BT-118': return t('erechnung', 'VAT category')
	case 'BT-119': return t('erechnung', 'VAT rate')
	case 'BG-25': return t('erechnung', 'Line items')
	case 'BG-26': return t('erechnung', 'Line period')
	case 'BT-130': return t('erechnung', 'Unit')
	case 'BT-151': return t('erechnung', 'VAT category of a line')
	default: return feld ?? ''
	}
}
