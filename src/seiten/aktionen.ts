// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Statusaktionen eines Belegs für die Oberfläche. Entschieden wird immer im Backend (StatusService::wechsle); hier
// nur, welche Knöpfe sichtbar, gesperrt (mit Erklärung) oder ausgeblendet sind.
import type { Aktion, BelegStatus, Moeglich } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'

export interface AktionInfo {
	id: Aktion
	text: () => string
	/** Rechte-Aktion in Rechte::AKTIONEN */
	recht: string
	/** Ausgangsstatus laut StatusService (Spiegel, nur zum Ausblenden) */
	von: BelegStatus[]
	/** Dialog vor dem Absenden */
	dialog: 'grund' | 'bezahlt' | null
	variante: 'primary' | 'secondary' | 'error'
	/** Route: status oder doppel */
	route: 'status' | 'doppel'
}

export const AKTIONEN: AktionInfo[] = [
	{ id: 'pruefen', text: () => t('erechnung', 'Mark as checked'), recht: 'pruefen', von: ['neu'], dialog: null, variante: 'primary', route: 'status' },
	{ id: 'freigeben', text: () => t('erechnung', 'Approve'), recht: 'freigeben', von: ['geprueft'], dialog: null, variante: 'primary', route: 'status' },
	{ id: 'bezahlt', text: () => t('erechnung', 'Mark as paid'), recht: 'bezahlt', von: ['freigegeben'], dialog: 'bezahlt', variante: 'primary', route: 'status' },
	{ id: 'behalten', text: () => t('erechnung', 'Not a duplicate: file it'), recht: 'doppel', von: ['dublette'], dialog: null, variante: 'secondary', route: 'doppel' },
	{ id: 'verwerfen', text: () => t('erechnung', 'Discard duplicate'), recht: 'doppel', von: ['dublette'], dialog: 'grund', variante: 'error', route: 'doppel' },
	{ id: 'ablehnen', text: () => t('erechnung', 'Reject'), recht: 'ablehnen', von: ['neu', 'geprueft', 'freigegeben'], dialog: 'grund', variante: 'error', route: 'status' },
	{ id: 'zurueck', text: () => t('erechnung', 'Reset status by one step'), recht: 'zurueck', von: ['geprueft', 'freigegeben', 'bezahlt', 'abgelehnt'], dialog: 'grund', variante: 'secondary', route: 'status' },
]

export type Sichtbarkeit = 'aktiv' | 'gesperrt' | 'versteckt'

/**
 * Knopf zeigen?
 * - erlaubt → aktiv
 * - Vier-Augen-Regel → gesperrt mit Erklärung (die Person sieht, warum sie nicht freigeben kann)
 * - ohne Plus → gesperrt mit Erklärung, aber nur, wenn Status und Rolle passen würden
 * - falsche Rolle oder falscher Status → versteckt
 */
export function sichtbarkeit(a: AktionInfo, m: Moeglich | undefined, status: BelegStatus, rechte: Record<string, boolean>): Sichtbarkeit {
	if (m === undefined) {
		return 'versteckt'
	}
	if (m.erlaubt) {
		return 'aktiv'
	}
	if (m.grund === 'vier_augen') {
		return 'gesperrt'
	}
	if (m.grund === 'plus' && a.von.includes(status) && rechte[a.recht] === true) {
		return 'gesperrt'
	}
	return 'versteckt'
}
