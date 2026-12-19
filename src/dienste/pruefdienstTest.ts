// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Recht (RECHTSTEXTE-APPS.md, Restrisiko 2; Beschluss J1): Im kostenlosen Test gibt es den externen Prüfdienst nur,
// wenn der Lizenzserver ihn freigibt (Funktion „pruefdienst_test“) und ein Admin dem AV-Vertrag zugestimmt hat. Ohne
// Freigabe wird nur lokal geprüft. NUR Anzeige: Durchgesetzt wird das auf dem Server (lib/Pruefung/Zugang.php),
// im Lizenzserver und im Prüfdienst selbst.
import { computed, type ComputedRef } from 'vue'
import { usePlus } from '../lizenz/usePlus.ts'
import { t } from './l10n.ts'

/** Kennzeichen des Lizenzservers: Prüfdienst im Test freigegeben (J1). */
export const FUNKTION_TEST = 'pruefdienst_test'

/** Läuft gerade der kostenlose Test ohne Freigabe des Prüfdiensts (nur lokale Prüfung)? */
export function usePruefdienstImTest(): ComputedRef<boolean> {
	const plus = usePlus()
	return computed(() => {
		const s = plus.stand.value
		const test = s.zustand === 'test' || s.art === 'test' || s.stufe === 'test'
		return test && !s.funktionen.includes(FUNKTION_TEST)
	})
}

/** Ehrlicher Hinweis im Test: nur lokale Prüfung, die volle Prüfung kommt mit Plus. */
export function pruefdienstTestText(): string {
	return t('erechnung', 'In the free test, invoices are only checked locally (quick check). The full check against EN 16931 and XRechnung with the official rules comes with Plus.')
}
