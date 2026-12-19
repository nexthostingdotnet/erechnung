// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Delegierte Admins: Prüfdienst einschalten bleibt echten Admins vorbehalten (Server antwortet sonst 403).
import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import PruefdienstAbschnitt from '../verwaltung/PruefdienstAbschnitt.vue'

vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('../dienste/api.ts', () => ({
	fehlerAus: () => null,
	holen: vi.fn(() => new Promise(() => {})),
	herunterladen: vi.fn(),
	senden: vi.fn(),
	sendenMitPasswort: vi.fn(),
	speichern: vi.fn(),
}))

function zeige(echterAdmin: boolean) {
	return mount(PruefdienstAbschnitt, { props: { an: false, zustimmung: null, plusPruefdienst: true, echterAdmin } })
}

describe('Prüfdienst und delegierte Admins', () => {
	it('sperrt Einschalten und Zustimmung für delegierte Admins und sagt warum', () => {
		const w = zeige(false)
		expect(w.find('[data-test="nur-admin"]').exists()).toBe(true)
		expect(w.get('[data-test="pruefdienst-an"]').attributes('disabled')).toBeDefined()
		// AVV: delegierte Admins schließen keinen Vertrag (AvvController nur für echte Admins)
		expect(w.find('[data-test="avv-oeffnen"]').exists()).toBe(false)
	})

	it('zeigt echten Admins keinen Hinweis', () => {
		const w = zeige(true)
		expect(w.find('[data-test="nur-admin"]').exists()).toBe(false)
	})
})
