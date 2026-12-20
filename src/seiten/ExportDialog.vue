<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Export: CSV (immer, auch ohne Plus) oder Paket für DATEV als ZIP mit den unveränderten Originaldateien (Plus).
-->
<template>
	<NcDialog :open="open"
		:name="t('erechnung', 'Export')"
		is-form
		size="normal"
		@update:open="emit('update:open', $event)"
		@submit.prevent="exportieren">
		<div class="export">
			<NcSelect v-if="ablagen.length > 1"
				v-model="ablage"
				:options="ablagen"
				label="name"
				:input-label="t('erechnung', 'Inbox')"
				:clearable="false"
				data-test="export-ablage" />

			<fieldset class="export__gruppe">
				<legend>{{ t('erechnung', 'Invoice date') }}</legend>
				<div class="export__zeitraum">
					<NcDateTimePickerNative v-model="von"
						type="date"
						:label="t('erechnung', 'Invoice date from')"
						clearable />
					<NcDateTimePickerNative v-model="bis"
						type="date"
						:label="t('erechnung', 'Invoice date to')"
						clearable />
				</div>
			</fieldset>

			<fieldset class="export__gruppe">
				<legend>{{ t('erechnung', 'Status') }}</legend>
				<NcCheckboxRadioSwitch v-for="s in STATUS"
					:key="s"
					v-model="status"
					:value="s"
					name="export-status">
					{{ statusText(s) }}
				</NcCheckboxRadioSwitch>
				<p class="export__hinweis">
					{{ t('erechnung', 'Without a selection, approved and paid invoices are exported.') }}
				</p>
			</fieldset>

			<NcCheckboxRadioSwitch v-model="nurNeue" data-test="nur-neue">
				{{ t('erechnung', 'Only invoices not exported yet') }}
			</NcCheckboxRadioSwitch>

			<fieldset class="export__gruppe">
				<legend>{{ t('erechnung', 'Format') }}</legend>
				<NcCheckboxRadioSwitch v-model="art"
					value="csv"
					type="radio"
					name="export-art">
					{{ t('erechnung', 'CSV (overview table)') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-model="art"
					value="paket"
					type="radio"
					name="export-art"
					:disabled="!plusExport"
					data-test="art-paket">
					{{ t('erechnung', 'DATEV package (ZIP)') }}
				</NcCheckboxRadioSwitch>
				<p class="export__hinweis">
					{{ t('erechnung', 'The package contains the unchanged original files and the overview table. You upload it to DATEV yourself.') }}
				</p>
				<PlusHinweis v-if="!plusExport" :text="t('erechnung', 'The DATEV package is part of Plus. The CSV export always works.')" />
			</fieldset>

			<p v-if="vorauswahl > 0" class="export__hinweis">
				{{ n('erechnung', 'You selected %n invoice. The export contains all invoices that match the filters above.', 'You selected %n invoices. The export contains all invoices that match the filters above.', vorauswahl) }}
			</p>

			<PlusHinweis v-if="fehler === 'plus_noetig'" :text="t('erechnung', 'The DATEV package is part of Plus. The CSV export always works.')" />
			<NcNoteCard v-else-if="fehler" type="error">
				{{ fehlerText(fehler) }}
			</NcNoteCard>
		</div>
		<template #actions>
			<NcButton type="button" @click="emit('update:open', false)">
				{{ t('erechnung', 'Cancel') }}
			</NcButton>
			<NcButton type="submit"
				variant="primary"
				:disabled="laeuft || !ablage"
				data-test="export-ok">
				<template #icon>
					<NcLoadingIcon v-if="laeuft" :size="20" />
				</template>
				{{ t('erechnung', 'Download') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import type { ExportVorgabe } from './filter.ts'
import type { AblageKurz } from '../dienste/typen.ts'

import { n, t } from '../dienste/l10n.ts'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { fehlerAus, herunterladen } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { statusText } from '../dienste/texte.ts'

const STATUS = ['neu', 'geprueft', 'freigegeben', 'bezahlt', 'abgelehnt']

const props = defineProps<{
	open: boolean
	/** Ablagen, in denen der Nutzer exportieren darf */
	ablagen: AblageKurz[]
	plusExport: boolean
	vorgabe?: ExportVorgabe
}>()

const emit = defineEmits<{
	'update:open': [offen: boolean]
}>()

const ablage = ref<AblageKurz | null>(null)
const von = ref<Date | null>(null)
const bis = ref<Date | null>(null)
const status = ref<string[]>([])
const nurNeue = ref(false)
const art = ref<'csv' | 'paket'>('csv')
const laeuft = ref(false)
const fehler = ref<string | null>(null)
const vorauswahl = ref(0)

watch(() => props.open, (offen) => {
	if (!offen) {
		return
	}
	const v = props.vorgabe ?? {}
	ablage.value = props.ablagen.find((a) => a.id === v.ablage) ?? props.ablagen[0] ?? null
	von.value = alsDatum(v.von)
	bis.value = alsDatum(v.bis)
	status.value = (v.status ?? []).filter((s) => STATUS.includes(s))
	nurNeue.value = false
	art.value = 'csv'
	fehler.value = null
	vorauswahl.value = v.anzahl ?? 0
}, { immediate: true })

function alsDatum(iso: string | null | undefined): Date | null {
	const m = iso ? /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso) : null
	return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
}

function iso(d: Date | null): string | null {
	return d ? d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') : null
}

async function exportieren(): Promise<void> {
	if (!ablage.value) {
		return
	}
	laeuft.value = true
	fehler.value = null
	try {
		await herunterladen(art.value === 'paket' ? '/export/paket' : '/export', {
			ablage: ablage.value.id,
			von: iso(von.value),
			bis: iso(bis.value),
			status: status.value,
			nur_neue: nurNeue.value,
		}, art.value === 'paket' ? 'erechnung-export.zip' : 'erechnung-export.csv')
		emit('update:open', false)
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laeuft.value = false
	}
}
</script>

<style scoped lang="scss">
.export {
	display: flex;
	flex-direction: column;
	gap: 12px;

	&__gruppe {
		border: none;
		padding: 0;
		margin: 0;

		legend {
			font-weight: bold;
			margin-bottom: 4px;
		}
	}

	&__zeitraum {
		display: flex;
		flex-wrap: wrap;
		gap: 12px;
	}

	&__hinweis {
		color: var(--color-text-maxcontrast);
		margin: 4px 0 0;
	}
}
</style>
