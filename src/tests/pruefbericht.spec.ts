// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Prüfbericht: Meldungen nach Art getrennt, Fehlercodes des Prüfdienstes verständlich.
import type { Bericht } from '../dienste/typen.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import Pruefbericht from '../ansicht/Pruefbericht.vue'
import { fehlerText, pruefFehlerText } from '../dienste/fehler.ts'

vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))

const BERICHT: Bericht = {
	id: 7,
	ergebnis: 'ungueltig',
	szenario: 'xrechnung-ubl',
	regelwerk: {
		regelwerk: { kennung: 'kosit-xrechnung', bezeichnung: 'KoSIT XRechnung 3.0.2', version: '2026-08-31', validator: 'KoSIT Validator 1.6.3' },
		hinweis: null,
		zaehlung: { fehler: 2, warnung: 1, hinweis: 0 },
		geprueft_am: '2026-12-10T10:00:00Z',
	},
	meldungen: [
		{ id: 'BR-DE-1', stufe: 'fehler', klasse: 'geschaeftsregel', ort: '/Invoice/cac:PaymentMeans', text: 'Payment instructions are missing.' },
		{ id: 'XSD', stufe: 'fehler', klasse: 'format', ort: '/Invoice/cbc:Note', text: 'Element not allowed.' },
		{ id: 'BR-DE-21', stufe: 'warnung', klasse: 'geschaeftsregel', ort: null, text: 'Specification identifier should be XRechnung.' },
	],
	xml_sha256: 'abc',
	erstellt: 1765360800,
} as unknown as Bericht

describe('Prüfbericht', () => {
	it('trennt Format- und Geschäftsregeln, zeigt Regelnummer, Stufe und Regelwerk', () => {
		const w = mount(Pruefbericht, { props: { bericht: BERICHT } })
		expect(w.find('[data-test="pruef-ergebnis"]').exists()).toBe(true)
		const format = w.get('[data-test="meldungen-format"]')
		const regeln = w.get('[data-test="meldungen-geschaeftsregel"]')
		expect(format.text()).toContain('XSD')
		expect(format.text()).not.toContain('BR-DE-1')
		expect(regeln.text()).toContain('BR-DE-1')
		expect(regeln.text()).toContain('BR-DE-21')
		// Fehler vor Warnungen
		expect(regeln.text().indexOf('BR-DE-1')).toBeLessThan(regeln.text().indexOf('BR-DE-21'))
		expect(w.text()).toContain('KoSIT XRechnung 3.0.2')
	})

	it.each([
		['keine_pruefung', 'Your Nextcloud has not checked its license for more than 48 hours. The check is being repeated now; please try again in a few minutes.'],
		['dienst_aus', 'switched off'],
		['kein_xml', 'readable'],
		['keine_rechnung', 'e-invoice'],
		['format_unbekannt', 'format'],
		['zu_gross', 'large'],
		['grenze_minute', 'minute'],
		['grenze_tag', 'midnight'],
		['nicht_berechtigt', 'license'],
	])('Fehlercode %s', (code, teil) => {
		const w = mount(Pruefbericht, { props: { fehler: code } })
		const karte = w.get('[data-test="pruef-fehler"]')
		expect(karte.attributes('data-code')).toBe(code)
		expect(karte.text()).toContain(teil)
	})

	it.each(['nicht_erreichbar', 'lizenzserver', 'ausgelastet', 'zeitlimit', 'validator', 'signatur', 'bericht_passt_nicht'])('%s (503): vorübergehend, bitte später erneut', (code) => {
		expect(pruefFehlerText(code)).toMatch(/try again/)
	})

	it('unbekannte Codes fallen auf „nicht verfügbar“ zurück', () => {
		expect(pruefFehlerText('ganz_neu')).toBe(pruefFehlerText('nicht_erreichbar'))
	})

	// Sicherheit-6 Nr. 134: Bericht gehört zur Datei-ID, nicht zum Inhalt
	it('zeigt „veraltet“, wenn der Bericht nicht mehr zum Inhalt passt', () => {
		const alt = mount(Pruefbericht, { props: { bericht: { ...BERICHT, veraltet: true } } })
		expect(alt.get('[data-test="pruef-veraltet"]').text()).toContain('Outdated')
		const aktuell = mount(Pruefbericht, { props: { bericht: { ...BERICHT, veraltet: false } } })
		expect(aktuell.find('[data-test="pruef-veraltet"]').exists()).toBe(false)
	})

	it('Statuswechsel an veränderter Datei: verständliche Meldung', () => {
		expect(fehlerText('datei_veraendert')).toContain('changed')
		expect(fehlerText('datei_veraendert')).not.toBe(fehlerText('unbekannt'))
	})

	it('plus_noetig zeigt nur die dezente Plus-Zeile', () => {
		const w = mount(Pruefbericht, { props: { fehler: 'plus_noetig' } })
		expect(w.find('[data-test="plus-hinweis"]').exists()).toBe(true)
		expect(w.find('[data-test="pruef-fehler"]').exists()).toBe(false)
	})
})
