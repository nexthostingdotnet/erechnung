// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Recht (RECHTSTEXTE-APPS.md, Restrisiko 2): Im kostenlosen Test gibt es den externen Prüfdienst nicht (kein Konto,
// kein AV-Vertrag). Geprüft wird nur lokal. NUR Anzeige: Durchgesetzt wird das auf dem Server (lib/Pruefung/Zugang.php)
// und im Prüfdienst selbst.
import { computed, type ComputedRef } from 'vue'
import { usePlus } from '../lizenz/usePlus.ts'
import { t } from './l10n.ts'

/** Läuft gerade der kostenlose Test? */
export function usePruefdienstImTest(): ComputedRef<boolean> {
	const plus = usePlus()
	return computed(() => {
		const s = plus.stand.value
		return s.zustand === 'test' || s.art === 'test' || s.stufe === 'test'
	})
}

/** Ehrlicher Hinweis im Test: nur lokale Prüfung, die volle Prüfung kommt mit Plus. */
export function pruefdienstTestText(): string {
	return t('erechnung', 'In the free test, invoices are only checked locally (quick check). The full check against EN 16931 and XRechnung with the official rules comes with Plus.')
}
