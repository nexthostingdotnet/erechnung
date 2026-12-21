<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Ergebnis des lokalen Schnellchecks (gratis, ohne Kontakt nach außen). Heißt nie „gültig“. Darunter der Regelstand
  - (eingebaut oder Paket vom Lizenzserver) mit Datum.
-->
<template>
	<section class="schnellcheck" :aria-labelledby="kopfId">
		<h3 :id="kopfId">
			{{ t('erechnung', 'Quick check') }}
		</h3>
		<p class="schnellcheck__hinweis">
			{{ t('erechnung', 'Local plausibility check, not a standard validation.') }}
		</p>
		<p v-if="regelstand" class="schnellcheck__hinweis" data-test="regelstand">
			{{ regelstandZeile(regelstand, plus ?? false) }}
		</p>
		<p v-if="auffaellig.length === 0" data-test="schnellcheck-leer">
			{{ t('erechnung', 'No issues found.') }}
		</p>
		<ul v-else data-test="schnellcheck-liste">
			<li v-for="(a, i) in auffaellig" :key="i" :class="'schnellcheck__' + a.stufe">
				<span class="schnellcheck__stufe">{{ a.stufe === 'warnung' ? t('erechnung', 'Warning') : t('erechnung', 'Note') }}</span>
				{{ auffaelligText(a, waehrung) }}
				<span v-if="nummern && a.feld" class="schnellcheck__nr">{{ a.feld }}</span>
			</li>
		</ul>
	</section>
</template>

<script setup lang="ts">
import type { Auffaelligkeit, RegelstandInfo } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { useId } from 'vue'
import { useFeldnummern } from './feldnummern.ts'
import { auffaelligText } from '../dienste/texte.ts'
import { regelstandZeile } from '../dienste/regelstand.ts'

defineProps<{
	auffaellig: Auffaelligkeit[]
	waehrung: string | null
	/** Herkunft und Datum der Regeln (fehlt bei gespeicherten Ergebnissen) */
	regelstand?: RegelstandInfo | null
	/** Plus mit Prüfdienst vorhanden: dann kommt der aktuelle Stand im Hintergrund */
	plus?: boolean
}>()

const kopfId = useId()
const nummern = useFeldnummern()
</script>

<style scoped lang="scss">
.schnellcheck {
	h3 {
		font-size: 1.05em;
		font-weight: bold;
		margin: 0;
	}

	&__hinweis {
		color: var(--color-text-maxcontrast);
		margin-bottom: 8px;
	}

	ul {
		margin: 0;
		padding: 0;
		list-style: none;
	}

	li {
		padding: 4px 0 4px 8px;
		border-inline-start: 4px solid var(--color-border-dark);
		margin-bottom: 4px;
	}

	li.schnellcheck__warnung {
		border-inline-start-color: var(--color-element-warning, var(--color-warning));
	}

	&__stufe {
		font-weight: bold;
		margin-inline-end: 4px;
	}

	&__nr {
		font-family: var(--font-face-monospace, monospace);
		font-size: 0.85em;
		color: var(--color-text-maxcontrast);
		margin-inline-start: 4px;
	}
}
</style>
