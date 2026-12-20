<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Ein Feld der Rechnung (Begriff + Wert) in einer <dl>. Leere Werte werden nicht gezeigt.
-->
<template>
	<div v-if="sichtbar" class="feld">
		<dt>
			{{ name }}
			<span v-if="nummern && nr" class="feld__nr">{{ nr }}</span>
		</dt>
		<dd>
			<slot>{{ wert }}</slot>
		</dd>
	</div>
</template>

<script setup lang="ts">
import { computed, useSlots } from 'vue'
import { useFeldnummern } from './feldnummern.ts'

const props = defineProps<{
	name: string
	/** BT-/BG-Nummer der EN 16931 */
	nr?: string
	wert?: string | null
	/** Auch ohne Wert zeigen (wenn der Inhalt über den Slot kommt). */
	immer?: boolean
}>()

const slots = useSlots()
const nummern = useFeldnummern()
const sichtbar = computed(() => props.immer || (slots.default !== undefined) || (props.wert !== null && props.wert !== undefined && props.wert !== ''))
</script>

<style scoped lang="scss">
.feld {
	display: grid;
	grid-template-columns: minmax(120px, 40%) 1fr;
	gap: 4px 12px;
	padding: 2px 0;

	// Nextcloud-Kern gibt dt/dd eigene Breite, Mindesthöhe, Innenabstand und rechtsbündigen Text; auf schmalen
	// Bildschirmen zerfiel „Rechnungsdatum“ dadurch in „Rechnungsdatu / m“ (Prüfbericht 20.12., K04). Hier zurücksetzen.
	dt,
	dd {
		width: auto;
		min-height: 0;
		padding: 0;
		float: none;
		text-align: start;
	}

	dt {
		color: var(--color-text-maxcontrast);
		// Lange deutsche Begriffe („Umsatzsteuer gesamt in Buchungswährung“) bleiben in ihrer Spalte
		// Nextcloud setzt dt global auf nowrap
		min-width: 0;
		white-space: normal;
		overflow-wrap: break-word;
		hyphens: auto;
	}

	dd {
		min-width: 0;
		margin: 0;
		overflow-wrap: anywhere;
		white-space: pre-line;
	}

	&__nr {
		font-family: var(--font-face-monospace, monospace);
		font-size: 0.85em;
		margin-inline-start: 4px;
		color: var(--color-text-maxcontrast);
	}
}

@media (max-width: 480px) {
	// Begriff und Wert als Einheit untereinander, linksbündig, ohne Lücke dazwischen
	.feld {
		grid-template-columns: minmax(0, 1fr);
		gap: 0;
		padding: 4px 0;
	}
}
</style>
