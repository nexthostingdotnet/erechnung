// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Filter der Eingangsliste. Alle Filter gehen an den Server: Status über ?status=, „Check failed“ über ?pruefung=fehler
// (Prüfergebnis fehler, dienst_fehler oder unbekannt).
import { t } from '../dienste/l10n.ts'

export type FilterId = 'alle' | 'neu' | 'geprueft' | 'freigegeben' | 'bezahlt' | 'abgelehnt' | 'dublette' | 'pruef_fehler' | 'faellig'

export interface Filter {
	id: FilterId
	name: string
	/** Wert für ?status= an GET /api/v1/belege */
	status: string | null
	/** Wert für ?pruefung= an GET /api/v1/belege */
	pruefung?: string
	/** Zähler aus „zaehlung“ (Anzahl je Status) */
	zaehler: string | null
}

export function filterListe(): Filter[] {
	return [
		{ id: 'alle', name: t('erechnung', 'All documents'), status: null, zaehler: null },
		{ id: 'neu', name: t('erechnung', 'New'), status: 'neu', zaehler: 'neu' },
		{ id: 'geprueft', name: t('erechnung', 'Checked'), status: 'geprueft', zaehler: 'geprueft' },
		{ id: 'freigegeben', name: t('erechnung', 'Approved'), status: 'freigegeben', zaehler: 'freigegeben' },
		{ id: 'bezahlt', name: t('erechnung', 'Paid'), status: 'bezahlt', zaehler: 'bezahlt' },
		{ id: 'abgelehnt', name: t('erechnung', 'Rejected'), status: 'abgelehnt', zaehler: 'abgelehnt' },
		{ id: 'dublette', name: t('erechnung', 'Duplicate'), status: 'dublette', zaehler: 'dublette' },
		{ id: 'pruef_fehler', name: t('erechnung', 'Check failed'), status: null, pruefung: 'fehler', zaehler: null },
		{ id: 'faellig', name: t('erechnung', 'Due in 7 days'), status: 'faellig', zaehler: null },
	]
}

/** Vorbelegung des Export-Dialogs (z. B. aus der Mehrfachauswahl). */
export interface ExportVorgabe {
	ablage?: number
	von?: string | null
	bis?: string | null
	status?: string[]
	anzahl?: number
}
