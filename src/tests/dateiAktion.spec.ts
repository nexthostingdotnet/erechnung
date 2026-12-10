// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Wann die Dateiaktionen erscheinen, und welche Knöpfe die Belegansicht zeigt.
import type { KnotenInfo } from '../dateiAktion.ts'

import { describe, expect, it } from 'vitest'
import { dateiart, erkanntesFormat, FORMAT_ATTRIBUT, pdfAktiv, standardAktiv, versuchAktiv } from '../dateiAktion.ts'
import { AKTIONEN, sichtbarkeit } from '../seiten/aktionen.ts'

const xml = (format?: string, extra: Partial<KnotenInfo> = {}): KnotenInfo => ({
	mime: 'application/xml', basename: 'rechnung.xml', permissions: 1, attributes: format ? { [FORMAT_ATTRIBUT]: format } : {}, ...extra,
})
const pdf = (format?: string): KnotenInfo => ({
	mime: 'application/pdf', basename: 'rechnung.pdf', permissions: 1, attributes: format ? { [FORMAT_ATTRIBUT]: format } : {},
})

describe('Dateiaktion', () => {
	it('Standard nur bei XML mit Metadatum', () => {
		expect(standardAktiv([xml('xrechnung-ubl')])).toBe(true)
		expect(standardAktiv([xml()])).toBe(false)
		expect(standardAktiv([pdf('facturx-pdf')])).toBe(false)
	})

	it('PDF mit Metadatum: normale Aktion', () => {
		expect(pdfAktiv([pdf('facturx-pdf')])).toBe(true)
		expect(pdfAktiv([pdf()])).toBe(false)
		expect(pdfAktiv([xml('xrechnung-ubl')])).toBe(false)
	})

	it('XML/PDF ohne Metadatum: nachrangiger Versuch', () => {
		expect(versuchAktiv([xml()])).toBe(true)
		expect(versuchAktiv([pdf()])).toBe(true)
		expect(versuchAktiv([xml('xrechnung-ubl')])).toBe(false)
		expect(versuchAktiv([{ mime: 'image/png', basename: 'scan.png', permissions: 1 }])).toBe(false)
	})

	it('nicht bei mehreren Dateien, ohne Leserecht oder im Papierkorb', () => {
		expect(standardAktiv([xml('xrechnung-ubl'), xml('xrechnung-ubl')])).toBe(false)
		expect(standardAktiv([xml('xrechnung-ubl', { permissions: 0 })])).toBe(false)
		expect(standardAktiv([xml('xrechnung-ubl')], 'trashbin')).toBe(false)
		expect(versuchAktiv([])).toBe(false)
	})

	it('erkennt Dateiart auch an Endung und +xml', () => {
		expect(dateiart({ mime: 'application/octet-stream', basename: 'X.XML' })).toBe('xml')
		expect(dateiart({ mime: 'application/vnd.foo+xml' })).toBe('xml')
		expect(dateiart({ mime: 'text/plain', basename: 'a.txt' })).toBeNull()
	})

	it('leeres Metadatum zählt nicht', () => {
		expect(erkanntesFormat(xml('  '))).toBeNull()
		expect(erkanntesFormat({ attributes: { [FORMAT_ATTRIBUT]: 42 } })).toBeNull()
	})
})

describe('Aktionsknöpfe der Belegansicht', () => {
	const freigeben = AKTIONEN.find((a) => a.id === 'freigeben')!
	const bezahlt = AKTIONEN.find((a) => a.id === 'bezahlt')!

	it('erlaubt → aktiv', () => {
		expect(sichtbarkeit(freigeben, { erlaubt: true, grund: null }, 'geprueft', { freigeben: true })).toBe('aktiv')
	})

	it('Vier-Augen-Regel → gesperrt mit Erklärung', () => {
		expect(sichtbarkeit(freigeben, { erlaubt: false, grund: 'vier_augen' }, 'geprueft', { freigeben: true })).toBe('gesperrt')
	})

	it('ohne Plus nur gesperrt, wenn Rolle und Status passen', () => {
		expect(sichtbarkeit(bezahlt, { erlaubt: false, grund: 'plus' }, 'freigegeben', { bezahlt: true })).toBe('gesperrt')
		expect(sichtbarkeit(bezahlt, { erlaubt: false, grund: 'plus' }, 'neu', { bezahlt: true })).toBe('versteckt')
		expect(sichtbarkeit(bezahlt, { erlaubt: false, grund: 'plus' }, 'freigegeben', { bezahlt: false })).toBe('versteckt')
	})

	it('falsche Rolle oder falscher Status → versteckt', () => {
		expect(sichtbarkeit(freigeben, { erlaubt: false, grund: 'rolle' }, 'geprueft', {})).toBe('versteckt')
		expect(sichtbarkeit(freigeben, { erlaubt: false, grund: 'status' }, 'neu', { freigeben: true })).toBe('versteckt')
		expect(sichtbarkeit(freigeben, undefined, 'geprueft', { freigeben: true })).toBe('versteckt')
	})
})
