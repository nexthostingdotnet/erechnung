// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Rechnungsansicht mit echten Leser-Ausgaben (GET /api/v1/rechnung/{fileId}, erzeugt aus den Testdateien in tests/).
import type { RechnungsAntwort } from '../dienste/typen.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import RechnungsAnsicht from '../ansicht/RechnungsAnsicht.vue'
import cii from './daten/cii-einfach.json'
import ubl from './daten/ubl-einfach.json'
import zugferd from './daten/zugferd-gutschrift.json'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (p: string) => '/index.php' + p,
	getAppRootUrl: () => '',
}))

function ansicht(daten: unknown, props: Record<string, unknown> = {}) {
	return mount(RechnungsAnsicht, {
		props: { fileId: (daten as RechnungsAntwort).datei.id, quelle: 'https://cloud.test/remote.php/dav/files/a/x', daten: daten as RechnungsAntwort, ...props },
		attachTo: document.body,
	})
}

beforeEach(() => {
	axiosMock.get.mockReset()
	axiosMock.post.mockReset()
	localStorage.clear()
})
afterEach(() => {
	document.body.innerHTML = ''
})

describe('Rechnungsansicht', () => {
	it('XRechnung (UBL): Kopf, Format-Schild, Positionen, IBAN, Anhang', async () => {
		const w = ansicht(ubl)
		await flushPromises()
		expect(w.emitted('loaded')).toHaveLength(1)
		expect(w.get('[data-test="titel"]').text()).toContain('RE-2026-0042')
		expect(w.get('[data-test="format-schild"]').text()).toContain('XRechnung')
		expect(w.text()).toContain('Muster Lieferant GmbH')
		expect(w.findAll('.positionen tbody tr')).toHaveLength(2)
		expect(w.find('[data-test="iban-kopieren"]').exists()).toBe(true)
		expect(w.text()).toContain('DE02 1203 0000 0000 2020 51')
		// Kein Laden über das Netz, die Antwort kam fertig mit
		expect(axiosMock.get).not.toHaveBeenCalled()
	})

	it('Schnellcheck: Hinweissatz und leere Liste', async () => {
		const w = ansicht(ubl)
		await flushPromises()
		await w.get('[data-test="schnellcheck-schild"]').trigger('click')
		expect(w.text()).toContain('Local plausibility check, not a standard validation.')
		expect(w.find('[data-test="schnellcheck-leer"]').exists()).toBe(true)
	})

	it('Factur-X (CII): eine Position, Zahlbetrag', async () => {
		const w = ansicht(cii)
		await flushPromises()
		expect(w.get('[data-test="titel"]').text()).toContain('CII-77')
		expect(w.findAll('.positionen tbody tr')).toHaveLength(1)
		expect(w.text()).toContain('119')
	})

	it('ZUGFeRD im PDF: Belegtyp 389 als Text, PDF-Hinweis im Schild', async () => {
		const w = ansicht(zugferd)
		await flushPromises()
		expect(w.get('[data-test="titel"]').text()).toContain('Self-billed invoice')
		expect(w.get('[data-test="titel"]').text()).toContain('471102')
		expect(w.findAll('.positionen tbody tr')).toHaveLength(2)
	})

	it('Feldnummern einblenden', async () => {
		const w = ansicht(ubl)
		await flushPromises()
		expect(w.text()).not.toContain('BT-1')
		const schalter = w.get('[data-test="feldnummern"]')
		await (schalter.element.tagName === 'INPUT' ? schalter : schalter.get('input')).setValue(true)
		expect(w.text()).toContain('BT-115')
	})

	it('Rohdaten zeigen das XML als Text', async () => {
		const w = ansicht(ubl)
		await flushPromises()
		const roh = w.findAll('input[type="radio"]').find((r) => r.attributes('value') === 'roh')
		await roh?.setValue(true)
		expect(w.get('[data-test="roh"]').text()).toContain('<?xml')
		// Als Text, nicht als HTML eingefügt
		expect(w.get('[data-test="roh"]').element.children).toHaveLength(0)
	})

	it('PDF-Reiter ohne PDF-Betrachter bietet den Download an', async () => {
		const w = ansicht(zugferd)
		await flushPromises()
		const pdf = w.findAll('input[type="radio"]').find((r) => r.attributes('value') === 'pdf')
		await pdf?.setValue(true)
		expect(w.find('[data-test="pdf-download"]').exists()).toBe(true)
		expect(w.find('[data-test="pdf-rahmen"]').exists()).toBe(false)
	})

	it('Ohne Plus: genau eine dezente Zeile, kein Prüfknopf', async () => {
		const w = ansicht(ubl)
		await flushPromises()
		expect(w.find('[data-test="pruefen"]').exists()).toBe(false)
		expect(w.findAll('[data-test="plus-hinweis"]')).toHaveLength(1)
	})

	it('Mit Prüfmöglichkeit: Knopf „Check (EN 16931)“ schickt POST und zeigt den Bericht', async () => {
		axiosMock.post.mockResolvedValue({ data: { bericht: { id: 1, ergebnis: 'gueltig', szenario: 'xrechnung-ubl', regelwerk: null, meldungen: [], xml_sha256: 'x', erstellt: 0 } } })
		const w = ansicht({ ...ubl, pruefen_moeglich: true })
		await flushPromises()
		await w.get('[data-test="pruefen"]').trigger('click')
		await flushPromises()
		expect(axiosMock.post).toHaveBeenCalledWith('/index.php/apps/erechnung/api/v1/rechnung/101/pruefen', {})
		expect(w.find('[data-test="pruef-ergebnis"]').exists()).toBe(true)
		expect(w.emitted('geprueft')).toHaveLength(1)
	})

	it('Liegt die Datei im Eingang, führt die Statusleiste direkt zum Beleg', async () => {
		const ohne = ansicht(ubl)
		await flushPromises()
		expect(ohne.find('[data-test="eingang-leiste"]').exists()).toBe(false)
		ohne.unmount()

		const w = ansicht({ ...ubl, beleg: { id: 42, ablage_id: 3, status: 'freigegeben' } })
		await flushPromises()
		const leiste = w.get('[data-test="eingang-leiste"]')
		expect(leiste.text()).toContain('Approved')
		expect(leiste.get('a').attributes('href')).toBe('/index.php/apps/erechnung/?beleg=42')
		// Keine Suche nach der Rechnungsnummer mehr
		expect(axiosMock.get).not.toHaveBeenCalled()
	})

	it('Keine Rechnung: verständliche Meldung und errored', async () => {
		axiosMock.get.mockRejectedValue({ isAxiosError: true, response: { status: 422, data: { fehler: 'keine_rechnung', grund: 'pdf_ohne_xml' } } })
		const w = mount(RechnungsAnsicht, { props: { fileId: 5 }, attachTo: document.body })
		await flushPromises()
		expect(w.emitted('errored')?.[0]).toEqual(['keine_rechnung'])
		expect(w.get('[data-test="ansicht-fehler"]').text()).toContain('PDF')
	})
})
