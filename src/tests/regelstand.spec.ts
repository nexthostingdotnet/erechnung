// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Regelstand: Texte aus dem Paket in der Sprache des Nutzers, Herkunftszeile, Meldungen zu Regeln und Versionen,
// Abschnitt in den Einstellungen.
import type { RegelstandUebersicht } from '../dienste/typen.ts'

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { feldName, regelstandZeile, textIn } from '../dienste/regelstand.ts'
import { auffaelligText } from '../dienste/texte.ts'
import RegelstandAbschnitt from '../verwaltung/RegelstandAbschnitt.vue'

function sprache(locale: string, lang: string): void {
	const g = globalThis as unknown as { _nc_l10n_locale: string, _nc_l10n_language: string }
	g._nc_l10n_locale = locale
	g._nc_l10n_language = lang
}

const info = { quelle: 'paket' as const, stand: '2027-02-01', version: 4, zustand: 'aktuell', regeln: 35, uebersprungen: 0 }

describe('Regelstand', () => {
	afterEach(() => sprache('en', 'en'))

	it('nimmt den Text in der Sprache des Nutzers, sonst Englisch', () => {
		const text = { en: 'Hello', de: 'Hallo', pl: 'Cześć' }
		sprache('de_DE', 'de_DE')
		expect(textIn(text)).toBe('Hallo')
		sprache('fr_FR', 'fr')
		expect(textIn(text)).toBe('Hello')
		expect(textIn(null)).toBe('')
	})

	it('nennt Herkunft und Datum', () => {
		expect(regelstandZeile(info, true)).toContain('source: Nexthosting')
		expect(regelstandZeile({ ...info, quelle: 'eingebaut', version: null }, false)).toContain('With Plus')
		expect(regelstandZeile({ ...info, quelle: 'eingebaut', version: null }, true)).toContain('fetched in the background')
	})

	it('beschreibt Regel- und Versionsmeldungen', () => {
		expect(auffaelligText({ code: 'regel_fehlt', stufe: 'warnung', feld: 'BT-10', regel: 'BR-DE-15' }, null))
			.toBe('Buyer reference (Leitweg-ID) is missing (rule BR-DE-15).')
		expect(auffaelligText({ code: 'regel_format', stufe: 'hinweis', feld: 'BT-42', regel: 'BR-DE-27', ist: 'ab' }, null))
			.toBe('Seller phone number has an unexpected format: ab (rule BR-DE-27).')
		expect(auffaelligText({ code: 'version_veraltet', stufe: 'warnung', feld: 'BT-24', soll: 'XRechnung 3.0', ist: 'XRechnung 2.3', datum: '2024-01-31' }, null))
			.toMatch(/^This invoice uses XRechnung 2\.3\. It was only accepted until .*2024; since then XRechnung 3\.0 applies\.$/)
		expect(auffaelligText({ code: 'version_neu', stufe: 'hinweis', feld: 'BT-24', ist: 'XRechnung 4.0', datum: null }, null))
			.toBe('This invoice uses XRechnung 4.0, which is not in force yet.')
		expect(auffaelligText({ code: 'regel_fehlt', stufe: 'hinweis', feld: 'BT-72', felder: ['BT-72', 'BG-14', 'BG-26'], regel: 'BR-DE-TMP-32' }, null))
			.toBe('Delivery date, Invoicing period, or Line period is missing (rule BR-DE-TMP-32).')
		expect(feldName('BT-DEX-001')).toBe('BT-DEX-001')
	})

	it('zeigt Formate, Neuerungen und Fristen in den Einstellungen', () => {
		const stand: RegelstandUebersicht = {
			...info,
			uebersprungen: 2,
			herkunft: 'KoSIT',
			regelwerk: { xrechnung: '3.0.2' },
			formate: [
				{ familie: 'xrechnung', version: '2.3', name: 'XRechnung 2.3', gilt_ab: '2023-08-01', gilt_bis: '2024-01-31', angekuendigt: false, hinweis: null, status: 'veraltet' },
				{ familie: 'xrechnung', version: '4.0', name: 'XRechnung 4.0', gilt_ab: null, gilt_bis: null, angekuendigt: true, hinweis: { en: 'Pre-version', de: 'Vorversion' }, status: 'angekuendigt' },
			],
			neuerungen: [{ datum: '2026-09-15', art: 'angekuendigt', betrifft: 'XRechnung 4.0', regeln: ['BR-X'], text: { en: 'Pre-version published', de: 'Vorversion' } }],
			fristen: [{ land: 'DE', ab: '2028-01-01', bis: null, art: 'ausstellen', text: { en: 'All invoices', de: 'Alle' } }],
		}
		const w = mount(RegelstandAbschnitt, { props: { regelstand: stand, plus: true } })
		expect(w.find('[data-test="regelstand-zeile"]').text()).toContain('Nexthosting')
		expect(w.text()).toContain('2 more rules need a newer version of this app.')
		// abgelaufene Versionen stehen eingeklappt darunter
		expect(w.find('[data-test="regelstand-formate"]').text()).not.toContain('XRechnung 2.3')
		expect(w.find('[data-test="regelstand-alt"]').text()).toContain('Outdated versions (1)')
		expect(w.find('[data-test="regelstand-alt"]').text()).toContain('XRechnung 2.3: accepted until')
		expect(w.find('[data-test="regelstand-formate"]').text()).toContain('announced')
		expect(w.find('[data-test="regelstand-neuerungen"]').text()).toContain('Pre-version published')
		expect(w.find('[data-test="regelstand-fristen"]').text()).toContain('from')
		expect(w.text()).not.toContain('With Plus the rule status')
	})
})
