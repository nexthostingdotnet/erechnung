// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Formatierung (Geld, Datum, Länder) und Codelisten.
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { befreiung, belegtyp, einheit, istGutschrift, steuerkategorie, zahlungsart } from '../dienste/codes.ts'
import { alsZahl, datum, geld, ibanAnzeige, land, prozent, zahl } from '../dienste/format.ts'
import { n, t } from '../dienste/l10n.ts'

function sprache(locale: string, lang: string): void {
	// @nextcloud/l10n liest Sprache und Gebietsschema aus diesen globalen Werten (im Browser setzt Nextcloud sie)
	const g = globalThis as unknown as { _nc_l10n_locale: string, _nc_l10n_language: string }
	g._nc_l10n_locale = locale
	g._nc_l10n_language = lang
}

// Intl setzt je nach ICU-Version schmale oder normale Leerzeichen; für die Vergleiche vereinheitlichen
const ohneLuecken = (s: string) => s.replace(/\s/gu, ' ')

describe('Geld und Zahlen', () => {
	beforeEach(() => sprache('de_DE', 'de'))
	afterEach(() => sprache('en', 'en'))

	it('formatiert Beträge in der Sprache des Nutzers', () => {
		expect(ohneLuecken(geld('1234.5', 'EUR'))).toBe('1.234,50 €')
		expect(ohneLuecken(geld('-0.99', 'EUR'))).toBe('-0,99 €')
	})

	it('behält mehr Nachkommastellen, wenn die Rechnung sie hat', () => {
		expect(ohneLuecken(geld('0.12345', 'EUR'))).toBe('0,12345 €')
		expect(zahl('3.000')).toBe('3')
		expect(zahl('1.5', 2)).toBe('1,50')
		expect(zahl('0.125')).toBe('0,125')
	})

	it('zeigt unbekannte Währung als Zahl mit Code', () => {
		expect(ohneLuecken(geld('10', 'XYZ1'))).toBe('10,00 XYZ1')
	})

	it('lässt ungültige Beträge unverändert', () => {
		expect(geld('12,5 Euro', 'EUR')).toBe('12,5 Euro')
		expect(alsZahl('abc')).toBeNull()
		expect(geld(null, 'EUR')).toBe('')
	})

	it('Prozent', () => {
		expect(ohneLuecken(prozent('19'))).toBe('19 %')
		expect(ohneLuecken(prozent('7.5'))).toBe('7,5 %')
	})

	it('Englisch', () => {
		sprache('en_US', 'en')
		expect(geld('1234.5', 'EUR')).toBe('€1,234.50')
	})
})

describe('Datum und Land', () => {
	beforeEach(() => sprache('de_DE', 'de'))
	afterEach(() => sprache('en', 'en'))

	it('formatiert ISO-Daten ohne Zeitzonenverschiebung', () => {
		expect(datum('2026-01-01')).toBe('01.01.2026')
		expect(datum('2026-12-31')).toBe('31.12.2026')
	})

	it('lässt ungültige Daten unverändert', () => {
		expect(datum('2026-13-45')).toBe('2026-13-45')
		expect(datum('morgen')).toBe('morgen')
		expect(datum(null)).toBe('')
	})

	it('Ländernamen über Intl.DisplayNames, unbekannte Codes bleiben', () => {
		expect(land('DE')).toBe('Deutschland')
		expect(land('AT')).toBe('Österreich')
		expect(land('ZZ9')).toBe('ZZ9')
	})

	it('IBAN in Vierergruppen', () => {
		expect(ibanAnzeige('DE02120300000000202051')).toBe('DE02 1203 0000 0000 2020 51')
	})
})

describe('Codelisten', () => {
	it('bekannte Codes werden übersetzt', () => {
		expect(belegtyp('380')).toBe('Invoice')
		expect(belegtyp('381')).toBe('Credit note')
		expect(zahlungsart('58')).toBe('SEPA credit transfer')
		expect(steuerkategorie('S')).toBe('Standard rate')
		expect(einheit('HUR')).toBe('hour')
	})

	it('unbekannte Codes bleiben der Code', () => {
		expect(belegtyp('999')).toBe('999')
		expect(zahlungsart(' 77 ')).toBe('77')
		expect(steuerkategorie('Q')).toBe('Q')
		expect(einheit('XYZ')).toBe('XYZ')
		expect(befreiung('VATEX-XX-NEU')).toBe('VATEX-XX-NEU')
	})

	it('VATEX-Artikel der Richtlinie mit Artikelnummer', () => {
		expect(befreiung('VATEX-EU-132-1A')).toContain('132')
	})

	it('Gutschrift erkennen', () => {
		expect(istGutschrift('381')).toBe(true)
		expect(istGutschrift('380')).toBe(false)
	})
})

describe('Übersetzte Texte', () => {
	it('Platzhalter-Werte werden nicht als HTML maskiert (Vue maskiert selbst)', () => {
		expect(t('erechnung', 'Open the original: {name}', { name: 'Müller & Söhne <GmbH>' })).toBe('Open the original: Müller & Söhne <GmbH>')
		expect(n('erechnung', '%n selected', '%n selected', 3)).toBe('3 selected')
	})
})
