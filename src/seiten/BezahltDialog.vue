<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - „Bezahlt am …“ mit Notiz, für einen oder mehrere Belege.
-->
<template>
	<NcDialog :open="open"
		:name="anzahl > 1 ? n('erechnung', 'Mark %n invoice as paid', 'Mark %n invoices as paid', anzahl) : t('erechnung', 'Mark as paid')"
		is-form
		@update:open="emit('update:open', $event)"
		@submit.prevent="absenden">
		<NcDateTimePickerNative v-model="tag"
			type="date"
			:label="t('erechnung', 'Paid on')"
			:max="new Date()"
			data-test="bezahlt-am" />
		<NcTextField v-model="notiz"
			:label="t('erechnung', 'Note (optional)')"
			maxlength="500"
			data-test="bezahlt-notiz" />
		<template #actions>
			<NcButton type="button" @click="emit('update:open', false)">
				{{ t('erechnung', 'Cancel') }}
			</NcButton>
			<NcButton type="submit"
				variant="primary"
				:disabled="laeuft || !tag"
				data-test="bezahlt-ok">
				{{ t('erechnung', 'Mark as paid') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { n, t } from '../dienste/l10n.ts'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'

const props = defineProps<{
	open: boolean
	anzahl: number
	laeuft?: boolean
}>()

const emit = defineEmits<{
	'update:open': [offen: boolean]
	bestaetigt: [daten: { bezahlt_am: string, notiz: string }]
}>()

const tag = ref<Date | null>(new Date())
const notiz = ref('')

watch(() => props.open, (offen) => {
	if (offen) {
		tag.value = new Date()
		notiz.value = ''
	}
})

/** Datum des Browsers als YYYY-MM-DD (ohne Zeitzonen-Verschiebung). */
function iso(d: Date): string {
	return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')
}

function absenden(): void {
	if (tag.value) {
		emit('bestaetigt', { bezahlt_am: iso(tag.value), notiz: notiz.value.trim() })
	}
}
</script>
