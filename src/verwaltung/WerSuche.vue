<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Nutzer oder Gruppen suchen (GET /api/v1/admin/suche?q=).
-->
<template>
	<NcSelect v-model="gewaehlt"
		:options="treffer"
		:loading="sucht"
		:filterable="false"
		:input-label="label"
		:placeholder="t('erechnung', 'Type to search')"
		label="name"
		:get-option-key="(o: Treffer) => o.typ + ':' + o.wer"
		@search="suchen">
		<template #option="o">
			<span>{{ o.name }}</span>
			<span class="wer-suche__art">{{ o.typ === 'group' ? t('erechnung', 'Group') : o.wer }}</span>
		</template>
		<template #no-options>
			{{ t('erechnung', 'No matches') }}
		</template>
	</NcSelect>
</template>

<script setup lang="ts">
import type { Treffer } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { ref } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { holen } from '../dienste/api.ts'

const props = defineProps<{
	label: string
	/** Nur Nutzer (z. B. Besitzer einer Ablage) */
	nurNutzer?: boolean
}>()

const gewaehlt = defineModel<Treffer | null>({ default: null })

const treffer = ref<Treffer[]>([])
const sucht = ref(false)
let zeit: ReturnType<typeof setTimeout> | undefined
let nr = 0

function suchen(q: string): void {
	clearTimeout(zeit)
	zeit = setTimeout(async () => {
		const meine = ++nr
		sucht.value = true
		try {
			const a = await holen<{ treffer: Treffer[] }>('/admin/suche', { q })
			if (meine === nr) {
				treffer.value = props.nurNutzer ? a.treffer.filter((x) => x.typ === 'user') : a.treffer
			}
		} catch {
			if (meine === nr) {
				treffer.value = []
			}
		} finally {
			if (meine === nr) {
				sucht.value = false
			}
		}
	}, 250)
}
</script>

<style scoped>
.wer-suche__art {
	margin-inline-start: 8px;
	color: var(--color-text-maxcontrast);
}
</style>
