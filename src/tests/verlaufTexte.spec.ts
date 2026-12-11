// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Verlauf: Quelle statt rohem Wert, Anzeigename statt ID.
import type { Verlauf } from '../dienste/typen.ts'

import { describe, expect, it } from 'vitest'
import { nutzerName, quelleText, verlaufNotiz } from '../dienste/texte.ts'

const eintrag = (aktion: string, notiz: string | null): Verlauf => ({ id: 1, uid: 'erika', aktion, alt: null, neu: null, notiz, zeit: 1796000000 })

describe('Verlauf', () => {
	it('zeigt die Quelle eines Eingangs als Text, nie den internen Wert', () => {
		for (const q of ['ordner', 'upload', 'mail']) {
			expect(quelleText(q)).not.toBe(q)
			expect(verlaufNotiz(eintrag('eingang', q))).toBe(quelleText(q))
			expect(verlaufNotiz(eintrag('dublette', q))).toBe(quelleText(q))
		}
	})

	it('lässt unbekannte Quellen und eingegebene Texte unverändert', () => {
		expect(quelleText('neu-erfunden')).toBe('neu-erfunden')
		expect(verlaufNotiz(eintrag('status_ablehnen', 'ordner'))).toBe('ordner')
		expect(verlaufNotiz(eintrag('felder', null))).toBe('')
	})

	it('nimmt den Anzeigenamen, sonst die ID', () => {
		expect(nutzerName('erika', 'Erika Mustermann')).toBe('Erika Mustermann')
		expect(nutzerName('erika', null)).toBe('erika')
		expect(nutzerName('erika')).toBe('erika')
		expect(nutzerName(null)).toBe('')
	})
})
