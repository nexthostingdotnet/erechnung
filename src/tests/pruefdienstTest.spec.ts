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
	holen: vi.fn(),
	senden: vi.fn(),
	sendenMitPasswort: vi.fn(),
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

	it('Verwaltung mit Plus: kein Testhinweis', () => {
		const w = mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin: true } })
		expect(w.find('[data-test="test-nur-lokal"]').exists()).toBe(false)
	})
})
