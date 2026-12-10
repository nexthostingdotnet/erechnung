<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Dialog mit Pflicht-Begründung (Ablehnen, Zurücksetzen, Doppel verwerfen, Sperre aufheben).
-->
<template>
	<NcDialog :open="open"
		:name="titel"
		is-form
		size="normal"
		@update:open="emit('update:open', $event)"
		@submit.prevent="absenden">
		<p v-if="beschreibung" class="grund-dialog__text">
			{{ beschreibung }}
		</p>
		<NcTextArea v-model="grund"
			:label="t('erechnung', 'Reason')"
			:helper-text="t('erechnung', 'Required. It is saved in the history.')"
			:error="fehlt"
			required
			maxlength="500"
			resize="vertical"
			data-test="grund" />
		<NcCheckboxRadioSwitch v-if="bestaetigung" v-model="bestaetigt" data-test="bestaetigen">
			{{ bestaetigung }}
		</NcCheckboxRadioSwitch>
		<template #actions>
			<NcButton type="button" @click="emit('update:open', false)">
				{{ t('erechnung', 'Cancel') }}
			</NcButton>
			<NcButton type="submit"
				:variant="gefaehrlich ? 'error' : 'primary'"
				:disabled="laeuft || (bestaetigung !== undefined && !bestaetigt)"
				data-test="grund-ok">
				{{ knopf }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { t } from '../dienste/l10n.ts'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'

const props = defineProps<{
	open: boolean
	titel: string
	knopf: string
	beschreibung?: string
	/** Zusätzliches Pflicht-Häkchen (z. B. „Ich habe verstanden …“) */
	bestaetigung?: string
	gefaehrlich?: boolean
	laeuft?: boolean
}>()

const emit = defineEmits<{
	'update:open': [offen: boolean]
	bestaetigt: [grund: string]
}>()

const grund = ref('')
const fehlt = ref(false)
const bestaetigt = ref(false)

watch(() => props.open, (offen) => {
	if (offen) {
		grund.value = ''
		fehlt.value = false
		bestaetigt.value = false
	}
})

function absenden(): void {
	if (grund.value.trim() === '') {
		fehlt.value = true
		return
	}
	emit('bestaetigt', grund.value.trim())
}
</script>

<style scoped>
.grund-dialog__text {
	margin-bottom: 12px;
}
</style>
