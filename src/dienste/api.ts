// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Aufrufe der App-API. @nextcloud/axios schickt das CSRF-Token selbst mit. Fehler kommen als {"fehler":"<code>"};
// fehlerAus() macht daraus immer einen Code, auch wenn der Server nicht antwortet.
import axios, { isAxiosError } from '@nextcloud/axios'
import { confirmPassword, PasswordConfirmationCancelledError } from '@nextcloud/password-confirmation'
import { generateUrl } from '@nextcloud/router'

export function apiUrl(pfad: string, parameter?: Record<string, string | number>): string {
	return generateUrl('/apps/erechnung/api/v1' + pfad, parameter)
}

/** Fehler einer Anfrage als Code (z. B. „plus_noetig“, „nicht_gefunden“, „nicht_erreichbar“). */
export class ApiFehler extends Error {

	readonly code: string
	readonly status: number
	/** Bei plus_noetig: die fehlende Plus-Funktion. */
	readonly funktion: string | null
	/** Weitere Felder der Fehlerantwort (z. B. feld, ordner). */
	readonly daten: Record<string, unknown>
	/** Bei keine_rechnung: der Grund (z. B. „pdf_ohne_xml“). */
	readonly grund: string | null

	constructor(code: string, status: number, funktion: string | null = null, grund: string | null = null, daten: Record<string, unknown> = {}) {
		super(code)
		this.name = 'ApiFehler'
		this.code = code
		this.status = status
		this.funktion = funktion
		this.grund = grund
		this.daten = daten
	}

}

export function fehlerAus(e: unknown): ApiFehler {
	if (e instanceof ApiFehler) {
		return e
	}
	if (e instanceof PasswordConfirmationCancelledError) {
		return new ApiFehler('abgebrochen', 0)
	}
	if (isAxiosError(e)) {
		const status = e.response?.status ?? 0
		const daten = e.response?.data as { fehler?: unknown, funktion?: unknown, grund?: unknown, message?: unknown } | undefined
		if (daten !== undefined && daten !== null && typeof daten.fehler === 'string' && /^[a-z0-9_]{1,40}$/.test(daten.fehler)) {
			return new ApiFehler(daten.fehler, status, typeof daten.funktion === 'string' ? daten.funktion : null, typeof daten.grund === 'string' ? daten.grund : null, daten as Record<string, unknown>)
		}
		if (status === 0) {
			return new ApiFehler('verbindung', 0)
		}
		if (status === 403 && typeof daten?.message === 'string' && daten.message.includes('Password confirmation')) {
			return new ApiFehler('passwort', 403)
		}
		if (status === 404) {
			return new ApiFehler('nicht_gefunden', 404)
		}
		if (status === 429) {
			return new ApiFehler('gedrosselt', 429)
		}
		return new ApiFehler('unbekannt', status)
	}
	return new ApiFehler('unbekannt', 0)
}

/** Fehler als ApiFehler weiterwerfen. */
async function mit<T>(p: Promise<{ data: T }>): Promise<T> {
	try {
		return (await p).data
	} catch (e) {
		throw fehlerAus(e)
	}
}

export function holen<T>(pfad: string, params?: Record<string, unknown>): Promise<T> {
	return mit(axios.get<T>(apiUrl(pfad), { params }))
}

export function senden<T>(pfad: string, daten?: unknown, methode: 'post' | 'put' | 'delete' = 'post'): Promise<T> {
	const url = apiUrl(pfad)
	if (methode === 'delete') {
		return mit(axios.delete<T>(url, { data: daten }))
	}
	return mit(axios[methode]<T>(url, daten ?? {}))
}

/** Wie senden(), vorher Passwortbestätigung (für Routen mit #[PasswordConfirmationRequired]). */
export async function sendenMitPasswort<T>(pfad: string, daten?: unknown, methode: 'post' | 'put' | 'delete' = 'post'): Promise<T> {
	try {
		await confirmPassword()
	} catch (e) {
		throw fehlerAus(e)
	}
	return senden<T>(pfad, daten, methode)
}

/** Eine Datei in den Eingang einer Ablage hochladen (multipart, Feld „datei“). */
export function hochladen<T>(ablage: number, datei: File): Promise<T> {
	const form = new FormData()
	form.append('ablage', String(ablage))
	form.append('datei', datei, datei.name)
	return mit(axios.post<T>(apiUrl('/belege/hochladen'), form))
}

/** Datei als Blob abholen (Export) und im Browser speichern. */
export async function herunterladen(pfad: string, daten: unknown, vorgabeName: string): Promise<void> {
	let antwort
	try {
		antwort = await axios.post<Blob>(apiUrl(pfad), daten, { responseType: 'blob' })
	} catch (e) {
		// Fehlerantworten kommen bei responseType blob als Blob: JSON daraus lesen
		if (isAxiosError(e) && e.response?.data instanceof Blob) {
			try {
				const j = JSON.parse(await e.response.data.text()) as { fehler?: unknown, funktion?: unknown }
				if (typeof j.fehler === 'string') {
					throw new ApiFehler(j.fehler, e.response.status, typeof j.funktion === 'string' ? j.funktion : null)
				}
			} catch (innen) {
				if (innen instanceof ApiFehler) {
					throw innen
				}
			}
		}
		throw fehlerAus(e)
	}
	const name = dateinameAus(antwort.headers['content-disposition'] as string | undefined) ?? vorgabeName
	speichern(antwort.data, name)
}

/** Dateiname aus Content-Disposition (filename*=UTF-8'' bevorzugt). */
export function dateinameAus(kopf: string | undefined): string | null {
	if (kopf === undefined) {
		return null
	}
	const stern = /filename\*=UTF-8''([^;]+)/i.exec(kopf)
	if (stern !== null) {
		try {
			return decodeURIComponent(stern[1].trim())
		} catch {
			// weiter unten
		}
	}
	const einfach = /filename="?([^";]+)"?/i.exec(kopf)
	return einfach === null ? null : einfach[1].trim()
}

export function speichern(blob: Blob, name: string): void {
	const url = URL.createObjectURL(blob)
	const a = document.createElement('a')
	a.href = url
	a.download = name
	a.rel = 'noopener'
	document.body.appendChild(a)
	a.click()
	a.remove()
	setTimeout(() => URL.revokeObjectURL(url), 10000)
}
