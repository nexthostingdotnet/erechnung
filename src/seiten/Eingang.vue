<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eingangsliste als Tabelle; wird der Inhaltsbereich zu schmal, wird jede Zeile zur Karte (Containerabfrage auf die
  - Breite neben der Navigation, nicht auf die Fensterbreite: Prüfbericht 20.12., K02, 707 px bei 1024 px Fenster).
-->
<template>
	<div class="eingang">
		<table class="eingang__tabelle">
			<caption class="hidden-visually">
				{{ t('erechnung', 'Incoming invoices') }}
			</caption>
			<thead>
				<tr>
					<th scope="col" class="eingang__wahl">
						<NcCheckboxRadioSwitch :model-value="alleGewaehlt"
							:indeterminate="teilweise"
							:aria-label="t('erechnung', 'Select all')"
							data-test="alle-waehlen"
							@update:model-value="alleUmschalten" />
					</th>
					<th scope="col">
						{{ t('erechnung', 'Received') }}
					</th>
					<th scope="col">
						{{ t('erechnung', 'Supplier') }}
					</th>
					<th scope="col">
						{{ t('erechnung', 'Number') }}
					</th>
					<th scope="col">
						{{ t('erechnung', 'Date') }}
					</th>
					<th scope="col">
						{{ t('erechnung', 'Due') }}
					</th>
					<th scope="col" class="zahl">
						{{ t('erechnung', 'Gross') }}
					</th>
					<!-- nicht nur „Prüfung“: Der Status heißt auch „Geprüft“ (Person), hier geht es um die Norm -->
					<th scope="col" class="eingang__umbruch">
						{{ t('erechnung', 'Check (EN 16931)') }}
					</th>
					<th scope="col">
						{{ t('erechnung', 'Status') }}
					</th>
					<th v-if="mitAblage" scope="col">
						{{ t('erechnung', 'Inbox') }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="b in belege"
					:key="b.id"
					:class="{ 'eingang__zeile--gewaehlt': auswahl.includes(b.id) }"
					data-test="zeile">
					<td class="eingang__wahl">
						<NcCheckboxRadioSwitch :model-value="auswahl.includes(b.id)"
							:aria-label="t('erechnung', 'Select {name}', { name: bezeichnung(b) })"
							@update:model-value="umschalten(b.id, $event)" />
					</td>
					<td :data-label="t('erechnung', 'Received')">
						{{ tagAusZeit(b.eingegangen_am) }}
					</td>
					<td :data-label="t('erechnung', 'Supplier')" class="eingang__lieferant">
						<a :href="link(b)"
							class="eingang__kurz"
							:title="b.lieferant ?? undefined"
							data-test="oeffnen"
							@click.prevent="emit('oeffnen', b.id)">
							{{ b.lieferant || t('erechnung', 'Unknown supplier') }}
						</a>
						<span v-if="b.art === 'sonstig'" class="eingang__klein">{{ t('erechnung', 'No e-invoice data') }}</span>
					</td>
					<td :data-label="t('erechnung', 'Number')" class="eingang__nummer">
						<span class="eingang__kurz" :title="b.nummer ?? undefined">{{ b.nummer }}</span>
					</td>
					<td :data-label="t('erechnung', 'Date')">
						{{ datum(b.datum) }}
					</td>
					<td :data-label="t('erechnung', 'Due')" :class="{ 'eingang__faellig': faelligBald(b) }">
						{{ datum(b.faellig) }}
					</td>
					<td :data-label="t('erechnung', 'Gross')" class="zahl">
						{{ geld(b.brutto, b.waehrung) }}
					</td>
					<td :data-label="t('erechnung', 'Check (EN 16931)')">
						<span class="marke" :class="'marke--' + pruefSchild(b.pruef_ergebnis).typ">{{ pruefSchild(b.pruef_ergebnis).text }}</span>
					</td>
					<td :data-label="t('erechnung', 'Status')">
						<div>
							<span class="marke" :class="'marke--status-' + b.status">{{ statusText(b.status) }}</span>
							<span v-if="b.iban_neu" class="eingang__klein eingang__warnung">{{ t('erechnung', 'New IBAN') }}</span>
							<span v-if="b.dublette_art === 'moeglich' && ['neu', 'geprueft', 'freigegeben'].includes(b.status)" class="eingang__klein eingang__warnung" data-test="moeglich-doppelt">{{ t('erechnung', 'Possible duplicate') }}</span>
						</div>
					</td>
					<td v-if="mitAblage" :data-label="t('erechnung', 'Inbox')">
						<span class="eingang__kurz" :title="ablageName(b.ablage_id)">{{ ablageName(b.ablage_id) }}</span>
					</td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<script setup lang="ts">
import type { BelegListe } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { generateUrl } from '@nextcloud/router'
import { computed } from 'vue'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import { datum, geld, heuteIso, tagAusZeit } from '../dienste/format.ts'
import { pruefSchild, statusText } from '../dienste/texte.ts'

const props = defineProps<{
	belege: BelegListe[]
	ablagen: Record<number, string>
	mitAblage?: boolean
}>()

const auswahl = defineModel<number[]>('auswahl', { default: () => [] })

const emit = defineEmits<{
	oeffnen: [id: number]
}>()

const alleGewaehlt = computed(() => props.belege.length > 0 && props.belege.every((b) => auswahl.value.includes(b.id)))
const teilweise = computed(() => !alleGewaehlt.value && props.belege.some((b) => auswahl.value.includes(b.id)))

function alleUmschalten(an: boolean): void {
	auswahl.value = an ? props.belege.map((b) => b.id) : []
}

function umschalten(id: number, an: boolean): void {
	auswahl.value = an ? [...auswahl.value.filter((x) => x !== id), id] : auswahl.value.filter((x) => x !== id)
}

function bezeichnung(b: BelegListe): string {
	return [b.lieferant, b.nummer].filter((x) => x).join(' ') || String(b.id)
}

function link(b: BelegListe): string {
	return generateUrl('/apps/erechnung/') + '?beleg=' + b.id
}

function ablageName(id: number): string {
	return props.ablagen[id] ?? ''
}

/** Fällig in den nächsten 7 Tagen und noch nicht bezahlt. */
function faelligBald(b: BelegListe): boolean {
	if (!b.faellig || ['bezahlt', 'abgelehnt', 'verworfen'].includes(b.status)) {
		return false
	}
	const grenze = new Date(Date.parse(heuteIso() + 'T00:00:00Z') + 7 * 86400000).toISOString().slice(0, 10)
	return b.faellig <= grenze
}
</script>

<style scoped lang="scss">
.eingang {
	width: 100%;
	container: eingang / inline-size;

	&__tabelle {
		width: 100%;
		border-collapse: collapse;

		th,
		td {
			padding: 6px 8px;
			border-bottom: 1px solid var(--color-border);
			text-align: start;
			vertical-align: middle;
		}

		th {
			color: var(--color-text-maxcontrast);
			font-weight: normal;
			white-space: nowrap;
		}

		.zahl {
			text-align: end;
			white-space: nowrap;
		}

		tbody tr:hover {
			background-color: var(--color-background-hover);
		}
	}

	&__zeile--gewaehlt {
		background-color: var(--color-primary-element-light);
	}

	&__wahl {
		width: 44px;
	}

	/* Fremde Angaben: Ein überlanger Name oder eine überlange Nummer schob sonst Betrag und Status aller Zeilen aus dem Bild */
	&__kurz {
		display: -webkit-box;
		-webkit-box-orient: vertical;
		-webkit-line-clamp: 2;
		overflow: hidden;
		overflow-wrap: anywhere;
		white-space: normal; /* Nextcloud setzt für Tabellen nowrap */
	}

	&__tabelle th.eingang__umbruch {
		white-space: normal;
	}

	&__nummer {
		min-width: 9em;
	}

	&__lieferant {
		min-width: 12em;
	}

	&__lieferant a {
		font-weight: bold;
		overflow-wrap: anywhere;

		&:hover,
		&:focus-visible {
			text-decoration: underline;
		}
	}

	&__klein {
		display: block;
		font-size: 0.9em;
		color: var(--color-text-maxcontrast);
	}

	&__warnung {
		color: var(--color-warning-text);
	}

	&__faellig {
		color: var(--color-warning-text);
		font-weight: bold;
	}
}

.marke {
	display: inline-block;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill);
	background-color: var(--color-background-dark);
	white-space: nowrap;

	&--ok,
	&--status-bezahlt {
		background-color: var(--color-success);
		color: var(--color-success-text, #fff);
	}

	&--warnung,
	&--status-dublette {
		background-color: var(--color-warning);
		color: var(--color-warning-text, #000);
	}

	&--fehler,
	&--status-abgelehnt {
		background-color: var(--color-error);
		color: var(--color-error-text, #fff);
	}

	&--status-freigegeben {
		background-color: var(--color-primary-element-light);
		color: var(--color-primary-element-light-text);
	}
}

/* Schmaler Inhaltsbereich: jede Zeile als Karte mit Beschriftung aus data-label */
@container eingang (max-width: 960px) {
	.eingang__tabelle {
		thead tr {
			display: flex;
			border-bottom: 1px solid var(--color-border);

			th:not(.eingang__wahl) {
				display: none;
			}
		}

		tbody,
		tr,
		td {
			display: block;
			width: 100%;
			box-sizing: border-box;
		}

		tbody tr {
			position: relative;
			padding: 8px 8px 8px 48px;
			border-bottom: 1px solid var(--color-border);
		}

		td {
			border: none;
			padding: 2px 0;
			display: flex;
			gap: 8px;
			justify-content: space-between;
			text-align: end;

			&::before {
				content: attr(data-label);
				color: var(--color-text-maxcontrast);
				text-align: start;
			}

			&.zahl {
				text-align: end;
			}
		}

		td.eingang__wahl {
			position: absolute;
			inset-inline-start: 4px;
			inset-block-start: 8px;
			width: auto;

			&::before {
				content: none;
			}
		}

		td.eingang__lieferant {
			display: block;
			text-align: start;
			font-size: 1.05em;

			&::before {
				content: none;
			}
		}
	}
}
</style>
