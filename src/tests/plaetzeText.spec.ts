// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// W08: unbegrenztes Kontingent (Grenze 0) nie als „1 von 0“.
import { describe, expect, it } from 'vitest'
import { plaetzeText } from '../dienste/texte.ts'

describe('plaetzeText', () => {
	it('Grenze 0 = unbegrenzt: kein Bruch', () => {
		expect(plaetzeText({ genutzt: 1, grenze: 0 })).toBe('Seats in use: 1 (unlimited)')
		expect(plaetzeText({ genutzt: 0, grenze: 0 })).toBe('Seats in use: 0 (unlimited)')
		expect(plaetzeText({ genutzt: 1, grenze: 0 })).not.toContain('of 0')
	})

	it('positive Grenze: „x of y“', () => {
		expect(plaetzeText({ genutzt: 3, grenze: 5 })).toBe('Seats in use: 3 of 5')
	})

	it('ohne Lizenz (null): leer, die Zeile entfällt', () => {
		expect(plaetzeText({ genutzt: 2, grenze: null })).toBe('')
	})
})
