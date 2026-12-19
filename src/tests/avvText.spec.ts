// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// AVV Prüfdienst: Vorlage → Blöcke (ohne v-html), Kopie vor dem Abschluss, Prüfung der Angaben.
import { describe, expect, it } from 'vitest'
import { angabenFehler, bloecke, kopieHtml, werteAus, type Angaben } from '../dienste/avvText.ts'

const MD = '# Vertrag\n\n## § 1\n\n**Verantwortlicher:** {{verantwortlicher_name}}\nRolle: {{rolle}}\n\n1. eins\n2. zwei\n\n- a\n- b\n\n---\n\n<!-- Kommentar -->Ende'
const A: Angaben = { name: 'Muster <b>GmbH</b>', land: 'DE', email: 'Datenschutz@Muster.example', anschrift: '', dsb: '', vertreter: '', rolle: 'verantwortlicher', auftraggeber: '' }

describe('AVV-Text', () => {
	it('zerlegt die Vorlage in Blöcke und setzt Werte als Text ein', () => {
		const b = bloecke(MD, werteAus(A, 'de'))
		expect(b.map((x) => x.typ)).toEqual(['h', 'h', 'p', 'ol', 'ul', 'hr', 'p'])
		const p = b[2]
		expect(p.typ === 'p' && p.zeilen[0]).toEqual([
			{ text: 'Verantwortlicher:', fett: true, wert: false },
			{ text: ' ', fett: false, wert: false },
			{ text: 'Muster <b>GmbH</b>', fett: false, wert: true },
		])
		expect(p.typ === 'p' && p.zeilen[1][1].text).toBe('Verantwortlicher')
	})

	it('fehlende Werte bleiben als [platzhalter] sichtbar', () => {
		const b = bloecke('{{nachweis_id}}', {})
		expect(b[0].typ === 'p' && b[0].zeilen[0][0].text).toBe('[nachweis_id]')
	})

	it('Kopie maskiert Werte und enthält den ganzen Text', () => {
		const h = kopieHtml(MD, werteAus(A, 'de'), 'de', 'Fassung 1.0')
		expect(h).toContain('Muster &lt;b&gt;GmbH&lt;/b&gt;')
		expect(h).not.toContain('<b>GmbH')
		expect(h).toContain('<ol><li>eins</li><li>zwei</li></ol>')
		expect(h).toContain('Ende')
		expect(h).not.toContain('Kommentar')
		expect(h).toContain('<footer>Fassung 1.0</footer>')
	})

	it('prüft die Angaben wie der Lizenzserver', () => {
		expect(angabenFehler(A, false)).toBeNull()
		expect(angabenFehler({ ...A, name: 'X' }, false)).toBe('name')
		expect(angabenFehler({ ...A, land: 'XX' }, false)).toBe('land')
		expect(angabenFehler({ ...A, email: 'kein-at' }, false)).toBe('email')
		expect(angabenFehler({ ...A, rolle: '' }, false)).toBe('rolle')
		expect(angabenFehler({ ...A, rolle: 'auftragsverarbeiter' }, false)).toBe('auftraggeber')
		expect(angabenFehler({ ...A, rolle: 'auftragsverarbeiter', auftraggeber: 'Kunde AG' }, false)).toBe('genehmigung')
		expect(angabenFehler({ ...A, rolle: 'auftragsverarbeiter', auftraggeber: 'Kunde AG' }, true)).toBeNull()
	})
})
