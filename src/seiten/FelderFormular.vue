<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Fünf Felder von Hand nachtragen, wenn ein Beleg keine E-Rechnung enthält (Plus „eingang“, Rolle Bearbeiter).
-->
<template>
	<form class="felder" @submit.prevent="speichern">
		<h3>{{ t('erechnung', 'Enter invoice details') }}</h3>
		<p class="felder__hinweis">
			{{ t('erechnung', 'This document contains no e-invoice data. Enter the details by hand so it can be filed.') }}
		</p>
		<NcTextField v-model="lieferant"
			:label="t('erechnung', 'Supplier')"
			required
			maxlength="300" />
		<NcTextField v-model="nummer"
			:label="t('erechnung', 'Invoice number')"
			required
			maxlength="200" />
		<NcDateTimePickerNative v-model="datum" type="date" :label="t('erechnung', 'Invoice date')" />
		<NcTextField v-model="brutto"
			:label="t('erechnung', 'Gross amount')"
			:helper-text="t('erechnung', 'For example 1234.50')"
			inputmode="decimal"
			required />
		<NcDateTimePickerNative v-model="faellig"
			type="date"
			:label="t('erechnung', 'Due date (optional)')"
			clearable />
		<NcNoteCard v-if="fehler" type="error">
			{{ fehlerText(fehler) }}
		</NcNoteCard>
		<NcButton type="submit" variant="primary" :disabled="laeuft">
			{{ t('erechnung', 'Save and file') }}
		</NcButton>
	</form>
</template>

<script setup lang="ts">
import type { BelegDetail } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { fehlerAus, senden } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'

const props = defineProps<{
	belegId: number
	vorgabe?: Partial<BelegDetail>
}>()

const emit = defineEmits<{
	gespeichert: [beleg: BelegDetail]
}>()

const lieferant = ref(props.vorgabe?.lieferant ?? '')
const nummer = ref(props.vorgabe?.nummer ?? '')
const datum = ref<Date | null>(null)
const brutto = ref('')
const faellig = ref<Date | null>(null)
const laeuft = ref(false)
const fehler = ref<string | null>(null)

function iso(d: Date | null): string {
	return d ? d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') : ''
}

async function speichern(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	try {
		const a = await senden<{ beleg: BelegDetail }>(`/belege/${props.belegId}/felder`, {
			lieferant: lieferant.value,
			nummer: nummer.value,
			datum: iso(datum.value),
			brutto: brutto.value,
			faellig: iso(faellig.value),
		})
		emit('gespeichert', a.beleg)
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laeuft.value = false
	}
}
</script>

<style scoped lang="scss">
.felder {
	display: flex;
	flex-direction: column;
	gap: 8px;
	align-items: stretch;

	h3 {
		font-weight: bold;
		margin: 0;
	}

	&__hinweis {
		color: var(--color-text-maxcontrast);
	}

	button {
		align-self: flex-start;
	}
}
</style>
