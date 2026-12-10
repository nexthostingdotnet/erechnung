// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Schalter „Feldnummern anzeigen“: die Rechnungsansicht stellt ihn bereit, Feld.vue und die Tabellen lesen ihn.
import type { InjectionKey, Ref } from 'vue'

import { inject, ref } from 'vue'

export const FELDNUMMERN: InjectionKey<Ref<boolean>> = Symbol('erechnung-feldnummern')

export function useFeldnummern(): Ref<boolean> {
	return inject(FELDNUMMERN, ref(false))
}
