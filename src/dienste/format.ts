// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Zahlen, Geld, Daten und Ländernamen in der Sprache des Nutzers (nicht der Rechnung), alles über Intl.
// Beträge kommen vom Server als Dezimaltext („1234.50“); ungültige Werte werden unverändert gezeigt.
import { getCanonicalLocale, getLanguage } from '@nextcloud/l10n'

/** Gebietsschema des Nutzers für Zahlen und Daten (z. B. „de-DE“). */
export function gebietsschema(): string {
	try {
		const l = getCanonicalLocale()
		return Intl.NumberFormat.supportedLocalesOf([l]).length > 0 ? l : 'en'
	} catch {
		return 'en'
	}
}

function sprache(): string {
	try {
		const s = getLanguage().replace('_', '-')
		return Intl.DisplayNames.supportedLocalesOf([s]).length > 0 ? s : 'en'
	} catch {
		return 'en'
	}
}

const DEZIMAL = /^[+-]?\d{1,18}(?:\.\d{0,12})?$/

/** Anzahl Nachkommastellen eines Dezimaltexts. */
function stellen(text: string): number {
	const i = text.indexOf('.')
	return i < 0 ? 0 : text.length - i - 1
}

/** Dezimaltext → Zahl, oder null wenn kein gültiger Betrag. */
export function alsZahl(text: string | null | undefined): number | null {
	if (text === null || text === undefined) {
		return null
	}
	const t = text.trim()
	if (!DEZIMAL.test(t)) {
		return null
	}
	const z = Number(t)
	return Number.isFinite(z) ? z : null
}

/** Zahl mit so vielen Nachkommastellen wie geliefert (mindestens min, höchstens 6). */
export function zahl(text: string | null | undefined, min = 0): string {
	if (text === null || text === undefined || text === '') {
		return ''
	}
	const z = alsZahl(text)
	if (z === null) {
		return text
	}
	const max = Math.min(6, Math.max(min, stellen(text.trim())))
	return new Intl.NumberFormat(gebietsschema(), { minimumFractionDigits: min, maximumFractionDigits: max }).format(z)
}

/** Geldbetrag mit Währung (ISO 4217). Unbekannte Währung: Zahl und Code. Einzelpreise behalten ihre Stellen. */
export function geld(text: string | null | undefined, waehrung: string | null | undefined): string {
	if (text === null || text === undefined || text === '') {
		return ''
	}
	const z = alsZahl(text)
	if (z === null) {
		return text
	}
	const max = Math.min(6, Math.max(2, stellen(text.trim())))
	const code = (waehrung ?? '').trim().toUpperCase()
	if (/^[A-Z]{3}$/.test(code)) {
		try {
			return new Intl.NumberFormat(gebietsschema(), { style: 'currency', currency: code, minimumFractionDigits: 2, maximumFractionDigits: max }).format(z)
		} catch {
			// unbekannte Währung: unten als Zahl + Code
		}
	}
	const betrag = new Intl.NumberFormat(gebietsschema(), { minimumFractionDigits: 2, maximumFractionDigits: max }).format(z)
	return code === '' ? betrag : betrag + ' ' + code
}

/** Steuersatz „19“ → „19 %“ (in der Schreibweise der Sprache). */
export function prozent(text: string | null | undefined): string {
	if (text === null || text === undefined || text === '') {
		return ''
	}
	const z = alsZahl(text)
	if (z === null) {
		return text
	}
	return new Intl.NumberFormat(gebietsschema(), { style: 'percent', maximumFractionDigits: 4 }).format(z / 100)
}

/** ISO-Datum „2026-12-09“ → Datum in der Sprache des Nutzers. Anderes bleibt, wie es ist. */
export function datum(text: string | null | undefined): string {
	if (text === null || text === undefined || text === '') {
		return ''
	}
	const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text.trim())
	if (m === null) {
		return text
	}
	const d = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])))
	if (d.getUTCMonth() !== Number(m[2]) - 1) {
		return text
	}
	return new Intl.DateTimeFormat(gebietsschema(), { dateStyle: 'medium', timeZone: 'UTC' }).format(d)
}

/** Unix-Zeit (Sekunden) → Datum und Uhrzeit in der Zeitzone des Browsers. */
export function zeitpunkt(sekunden: number | null | undefined): string {
	if (sekunden === null || sekunden === undefined || sekunden <= 0) {
		return ''
	}
	return new Intl.DateTimeFormat(gebietsschema(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(sekunden * 1000))
}

/** Unix-Zeit (Sekunden) → nur das Datum. */
export function tagAusZeit(sekunden: number | null | undefined): string {
	if (sekunden === null || sekunden === undefined || sekunden <= 0) {
		return ''
	}
	return new Intl.DateTimeFormat(gebietsschema(), { dateStyle: 'medium' }).format(new Date(sekunden * 1000))
}

/** Heute als ISO-Datum in der Zeitzone des Browsers. */
export function heuteIso(): string {
	const d = new Date()
	return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')
}

/** ISO-Zeitpunkt (z. B. „2026-12-09T22:28:53Z“) → Datum und Uhrzeit. */
export function isoZeitpunkt(text: string | null | undefined): string {
	if (text === null || text === undefined || text === '') {
		return ''
	}
	const ms = Date.parse(text)
	return Number.isNaN(ms) ? text : zeitpunkt(Math.floor(ms / 1000))
}

/** Ländercode (ISO 3166-1 alpha-2) → Ländername in der Sprache des Nutzers; Unbekanntes bleibt der Code. */
export function land(code: string | null | undefined): string {
	if (code === null || code === undefined || code === '') {
		return ''
	}
	const c = code.trim().toUpperCase()
	if (!/^[A-Z]{2}$/.test(c)) {
		return code
	}
	try {
		const name = new Intl.DisplayNames([sprache()], { type: 'region', fallback: 'none' }).of(c)
		return name === undefined || name === '' ? c : name
	} catch {
		return c
	}
}

/** IBAN in Vierergruppen zum Lesen (der Kopierknopf kopiert ohne Leerzeichen). */
export function ibanAnzeige(iban: string | null | undefined): string {
	if (iban === null || iban === undefined) {
		return ''
	}
	return iban.replace(/\s+/g, '').replace(/(.{4})(?=.)/g, '$1 ')
}

/** Dateigröße in Bytes → lesbar. */
export function groesse(bytes: number): string {
	const einheiten = ['B', 'KB', 'MB', 'GB']
	let w = bytes
	let i = 0
	while (w >= 1024 && i < einheiten.length - 1) {
		w /= 1024
		i++
	}
	return new Intl.NumberFormat(gebietsschema(), { maximumFractionDigits: i === 0 ? 0 : 1 }).format(w) + ' ' + einheiten[i]
}
