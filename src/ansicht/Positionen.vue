<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Rechnungspositionen (BG-25). Ab 200 Zeilen wird geblättert, damit auch sehr lange Rechnungen flüssig bleiben.
-->
<template>
	<div class="positionen">
		<div class="positionen__rahmen"
			tabindex="0"
			role="region"
			:aria-label="t('erechnung', 'Line items')">
			<table>
				<caption class="hidden-visually">
					{{ t('erechnung', 'Line items') }}
				</caption>
				<thead>
					<tr>
						<th scope="col">
							{{ t('erechnung', 'No.') }}<span v-if="nummern" class="nr"> BT-126</span>
						</th>
						<th scope="col">
							{{ t('erechnung', 'Item') }}<span v-if="nummern" class="nr"> BT-153</span>
						</th>
						<th scope="col" class="zahl">
							{{ t('erechnung', 'Quantity') }}<span v-if="nummern" class="nr"> BT-129</span>
						</th>
						<th scope="col" class="zahl">
							{{ t('erechnung', 'Unit price') }}<span v-if="nummern" class="nr"> BT-146</span>
						</th>
						<th scope="col" class="zahl">
							{{ t('erechnung', 'VAT') }}<span v-if="nummern" class="nr"> BT-152</span>
						</th>
						<th scope="col" class="zahl">
							{{ t('erechnung', 'Net amount') }}<span v-if="nummern" class="nr"> BT-131</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="(p, i) in sichtbar" :key="seite * SEITE + i" :class="{ 'positionen__gruppe': istGruppe(p) }">
						<td>{{ p.id }}</td>
						<td class="positionen__artikel">
							<span class="positionen__name">{{ p.name }}</span>
							<span v-if="p.beschreibung" class="positionen__klein">{{ p.beschreibung }}</span>
							<span v-if="p.artikelnr" class="positionen__klein">{{ t('erechnung', 'Item number: {nr}', { nr: p.artikelnr }) }}</span>
							<span v-if="p.kaeufer_artikelnr" class="positionen__klein">{{ t('erechnung', 'Buyer\'s item number: {nr}', { nr: p.kaeufer_artikelnr }) }}</span>
							<span v-if="p.von || p.bis" class="positionen__klein">{{ zeitraum(p.von, p.bis) }}</span>
							<span v-if="p.notiz" class="positionen__klein">{{ p.notiz }}</span>
						</td>
						<td class="zahl">
							{{ zahl(p.menge) }} {{ einheit(p.einheit) }}
						</td>
						<td class="zahl">
							{{ geld(p.preis, waehrung) }}
							<span v-if="p.preisbasis && p.preisbasis !== '1'" class="positionen__klein">{{ t('erechnung', 'per {menge}', { menge: zahl(p.preisbasis) }) }}</span>
						</td>
						<td class="zahl">
							<span v-if="p.steuersatz !== null">{{ prozent(p.steuersatz) }}</span>
							<span v-if="p.steuerkategorie" class="positionen__klein positionen__kategorie">{{ steuerkategorie(p.steuerkategorie) }}</span>
						</td>
						<td class="zahl">
							{{ geld(p.netto, waehrung) }}
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<NcNoteCard v-if="gekuerzt" type="warning">
			{{ t('erechnung', 'This invoice has very many line items. Only the first 10,000 are shown.') }}
		</NcNoteCard>
		<nav v-if="seiten > 1" class="positionen__blaettern" :aria-label="t('erechnung', 'Pages of line items')">
			<NcButton :disabled="seite === 0" @click="seite--">
				{{ t('erechnung', 'Previous') }}
			</NcButton>
			<span aria-live="polite">{{ t('erechnung', 'Rows {von} to {bis} of {gesamt}', { von: seite * SEITE + 1, bis: Math.min((seite + 1) * SEITE, positionen.length), gesamt: positionen.length }) }}</span>
			<NcButton :disabled="seite >= seiten - 1" @click="seite++">
				{{ t('erechnung', 'Next') }}
			</NcButton>
		</nav>
	</div>
</template>

<script setup lang="ts">
import type { Position } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { useFeldnummern } from './feldnummern.ts'
import { einheit, steuerkategorie } from '../dienste/codes.ts'
import { datum, geld, prozent, zahl } from '../dienste/format.ts'

const SEITE = 200

const props = defineProps<{
	positionen: Position[]
	waehrung: string | null
	gekuerzt?: boolean
}>()

const nummern = useFeldnummern()
const seite = ref(0)
const seiten = computed(() => Math.ceil(props.positionen.length / SEITE))
const sichtbar = computed(() => props.positionen.length <= SEITE ? props.positionen : props.positionen.slice(seite.value * SEITE, (seite.value + 1) * SEITE))

watch(() => props.positionen, () => {
	seite.value = 0
})

function istGruppe(p: Position): boolean {
	return p.art !== null && p.art.toUpperCase() !== 'DETAIL'
}

function zeitraum(von: string | null, bis: string | null): string {
	return t('erechnung', 'Period: {von} to {bis}', { von: datum(von) || '…', bis: datum(bis) || '…' })
}
</script>

<style scoped lang="scss">
.positionen {
	&__rahmen {
		overflow-x: auto;
		max-width: 100%;

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}
	}

	table {
		width: 100%;
		border-collapse: collapse;
		min-width: 560px;
	}

	th,
	td {
		padding: 6px 8px;
		border-bottom: 1px solid var(--color-border);
		text-align: start;
		vertical-align: top;
	}

	th {
		color: var(--color-text-maxcontrast);
		font-weight: normal;
	}

	.zahl {
		text-align: end;
		white-space: nowrap;
	}

	.nr {
		font-family: var(--font-face-monospace, monospace);
		font-size: 0.8em;
	}

	&__artikel {
		min-width: 200px;
	}

	&__name {
		display: block;
		overflow-wrap: anywhere;
	}

	&__klein {
		display: block;
		font-size: 0.9em;
		color: var(--color-text-maxcontrast);
		overflow-wrap: anywhere;
		white-space: pre-line;
	}

	// Steuerkategorie nicht mitten im Wort umbrechen (Klicktest: „Umsatzsteu-er“), lieber nach Silben
	&__kategorie {
		overflow-wrap: normal;
		hyphens: auto;
		min-width: 9em;
	}

	&__gruppe td {
		font-weight: bold;
		background-color: var(--color-background-hover);
	}

	&__blaettern {
		display: flex;
		align-items: center;
		gap: 12px;
		flex-wrap: wrap;
		margin-top: 8px;
	}
}
</style>
