// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Recht (RECHTSTEXTE-APPS.md, Restrisiko 2): Im kostenlosen Test gibt es den externen Prüfdienst nicht. Die Oberfläche
// sagt das ehrlich und bietet das Einschalten nicht an, auch wenn die Funktionsliste „pruefdienst“ meldet.
import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PruefdienstAbschnitt from '../verwaltung/PruefdienstAbschnitt.vue'
import { usePruefdienstImTest } from '../dienste/pruefdienstTest.ts'
import { plusZuruecksetzen } from '../lizenz/usePlus.ts'

const lizenz = vi.hoisted(() => ({ wert: {} as Record<string, unknown> }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: () => lizenz.wert }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('../dienste/api.ts', () => ({
	fehlerAus: () => null,
	// AVV-Stand bleibt offen: die Tests prüfen den Zustand aus den Props
	holen: vi.fn(() => new Promise(() => {})),
	herunterladen: vi.fn(),
	senden: vi.fn(),
	sendenMitPasswort: vi.fn(),
	speichern: vi.fn(),
}))

function stand(zustand: string, art: string | null, stufe: string | null) {
	return { zustand, art, stufe, plaetze: 0, funktionen: ['pruefdienst'], frist_bis: null }
}

describe('Prüfdienst im Test', () => {
	beforeEach(() => plusZuruecksetzen())

	it('erkennt den Test an Zustand, Art oder Stufe', () => {
		for (const [z, a, s, erwartet] of [
			['test', 'test', 'test', true],
			['aktiv', 'test', 'e1', true],
			['aktiv', 'abo', 'test', true],
			['aktiv', 'abo', 'e1', false],
			['keine', null, null, false],
		] as const) {
			plusZuruecksetzen()
			lizenz.wert = stand(z, a, s)
			expect(usePruefdienstImTest().value, `${z}/${a}/${s}`).toBe(erwartet)
		}
	})

	it('Verwaltung: ehrlicher Hinweis, Einschalten gesperrt, auch wenn Plus „pruefdienst“ meldet', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true, imTest: true } })
		expect(w.find('[data-test="test-nur-lokal"]').text()).toContain('only checked locally')
		expect(w.get('[data-test="pruefdienst-an"]').attributes('disabled')).toBeDefined()
		expect(w.find('[data-test="nur-admin"]').exists()).toBe(false)
	})

	it('J1: mit Freigabe des Lizenzservers (pruefdienst_test) kein Testhinweis', () => {
		lizenz.wert = { ...stand('test', 'test', 'test'), funktionen: ['pruefdienst', 'pruefdienst_test'] }
		expect(usePruefdienstImTest().value).toBe(false)
	})

	it('AVV: Test mit Freigabe zeigt den Vertrag statt Link und Häkchen; ohne Vertrag kein Einschalten', async () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true, testFreigabe: true, testJeTag: 20, avvNoetig: true, avvGrund: 'avv_fehlt', avvLaeuft: false } })
		expect(w.get('[data-test="test-freigabe"]').text()).toContain('up to 20 checks per day')
		expect(w.get('[data-test="avv-noetig"]').text()).toContain('needs a data processing agreement')
		expect(w.find('[data-test="avv-oeffnen"]').exists()).toBe(true)
		expect(w.find('a[href*="nexthosting.net/avv"]').exists()).toBe(false)
		expect(w.html()).not.toContain('nexthosting.net/avv')
		expect(w.find('[data-test="zustimmung"]').exists()).toBe(false)
		expect(w.get('[data-test="pruefdienst-an"]').attributes('disabled')).toBeDefined()
		expect(w.find('[data-test="test-nur-lokal"]').exists()).toBe(false)
	})

	it('AVV: Vertrag läuft, Adresse unbestätigt – Hinweis, Einschalten gesperrt', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true, testFreigabe: true, avvNoetig: true, avvGrund: 'avv_email_offen', avvLaeuft: true } })
		expect(w.find('[data-test="avv-email-offen"]').exists()).toBe(true)
		expect(w.find('[data-test="avv-ende"]').exists()).toBe(true)
		expect(w.get('[data-test="pruefdienst-an"]').attributes('disabled')).toBeDefined()
	})

	it('AVV: Vertrag gültig – Einschalten möglich, ohne Häkchen', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true, testFreigabe: true, avvNoetig: true, avvGrund: null, avvLaeuft: true } })
		expect(w.find('[data-test="zustimmung"]').exists()).toBe(false)
		expect(w.get('[data-test="pruefdienst-an"]').attributes('disabled')).toBeUndefined()
	})

	it('AVV: delegierter Admin sieht keinen Knopf zum Abschließen', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: false, testFreigabe: true, avvNoetig: true, avvGrund: 'avv_fehlt' } })
		expect(w.find('[data-test="avv-oeffnen"]').exists()).toBe(false)
		expect(w.find('[data-test="avv-dialog"]').exists()).toBe(false)
	})

	it('Plus ohne Pflicht: Häkchen wie bisher, Vertrag freiwillig', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true, avvNoetig: false } })
		expect(w.find('[data-test="zustimmung"]').exists()).toBe(true)
		expect(w.get('[data-test="avv-noetig"]').text()).toContain('You can conclude')
	})

	it('J1: Schalter aus (keine Freigabe) – kein AVV-Text, Hinweis „nur lokal“', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true, imTest: true, testFreigabe: false } })
		expect(w.find('[data-test="avv-text"]').exists()).toBe(false)
		expect(w.find('[data-test="test-freigabe"]').exists()).toBe(false)
		expect(w.find('[data-test="test-nur-lokal"]').exists()).toBe(true)
	})

	it('Verwaltung mit Plus: kein Testhinweis', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true } })
		expect(w.find('[data-test="test-nur-lokal"]').exists()).toBe(false)
	})
})
