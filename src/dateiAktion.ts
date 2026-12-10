// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Wann welche Dateiaktion gilt (ohne Nextcloud-Abhängigkeiten, damit sie sich testen lässt):
// - XML mit Metadatum „erechnung-format“: Standard-Aktion (Klick öffnet die Rechnungsansicht)
// - PDF mit Metadatum: normale Aktion „Als E-Rechnung anzeigen“ (Klick öffnet weiter den PDF-Betrachter)
// - XML/PDF ohne Metadatum: nachrangige Aktion „Als E-Rechnung öffnen“ (prüft erst beim Klick)
// Wir kapern nicht jede XML-Datei: ohne erkannte Rechnung bleibt die Standard-Aktion der anderen Apps.

/** Name des Datei-Attributs aus der DAV-Eigenschaft nc:metadata-erechnung-format. */
export const FORMAT_ATTRIBUT = 'metadata-erechnung-format'
/** DAV-Eigenschaft, die die Dateiliste mitladen soll (lib/Listener/MetadatenListener::FORMAT). */
export const DAV_EIGENSCHAFT = 'nc:' + FORMAT_ATTRIBUT

/** Das Lese-Recht in Nextcloud-Berechtigungen (Permission.READ). */
const LESEN = 1

export interface KnotenInfo {
	mime?: string
	basename?: string
	permissions?: number
	attributes?: Record<string, unknown>
}

export type Dateiart = 'xml' | 'pdf' | null

export function dateiart(k: KnotenInfo): Dateiart {
	const mime = (k.mime ?? '').toLowerCase()
	const name = (k.basename ?? '').toLowerCase()
	if (mime === 'application/pdf' || name.endsWith('.pdf')) {
		return 'pdf'
	}
	if (mime === 'application/xml' || mime === 'text/xml' || mime.endsWith('+xml') || name.endsWith('.xml')) {
		return 'xml'
	}
	return null
}

/** Wert des Metadatums, wenn die Datei als E-Rechnung erkannt wurde. */
export function erkanntesFormat(k: KnotenInfo): string | null {
	const w = k.attributes?.[FORMAT_ATTRIBUT]
	if (typeof w === 'string' && w.trim() !== '') {
		return w.trim()
	}
	return null
}

function lesbar(k: KnotenInfo): boolean {
	return k.permissions === undefined || (k.permissions & LESEN) !== 0
}

function einzeln(knoten: KnotenInfo[], ansicht?: string): KnotenInfo | null {
	if (knoten.length !== 1 || ansicht === 'trashbin') {
		return null
	}
	const k = knoten[0]
	return lesbar(k) ? k : null
}

/** Standard-Aktion: nur erkannte XML-Rechnungen. */
export function standardAktiv(knoten: KnotenInfo[], ansicht?: string): boolean {
	const k = einzeln(knoten, ansicht)
	return k !== null && dateiart(k) === 'xml' && erkanntesFormat(k) !== null
}

/** „Als E-Rechnung anzeigen“ für PDF mit eingebetteter, erkannter Rechnung. */
export function pdfAktiv(knoten: KnotenInfo[], ansicht?: string): boolean {
	const k = einzeln(knoten, ansicht)
	return k !== null && dateiart(k) === 'pdf' && erkanntesFormat(k) !== null
}

/** „Als E-Rechnung öffnen“ für XML/PDF ohne Metadatum (z. B. vor dem ersten Scan). */
export function versuchAktiv(knoten: KnotenInfo[], ansicht?: string): boolean {
	const k = einzeln(knoten, ansicht)
	return k !== null && dateiart(k) !== null && erkanntesFormat(k) === null
}
