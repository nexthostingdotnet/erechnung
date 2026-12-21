<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Rechnungen hochladen (Plus „eingang“, Rolle Bearbeiter). Dateien kommen aus dem Dateiauswahl-Dialog oder per
  - Ziehen und Ablegen; hochgeladen wird eine nach der anderen, das Ergebnis steht je Datei in der Liste.
-->
<template>
	<NcDialog :open="open"
		:name="t('erechnung', 'Upload invoices')"
		size="normal"
		@update:open="schliessen">
		<div class="hochladen">
			<NcSelect v-if="ablagen.length > 1"
				v-model="ablage"
				:options="ablagen"
				label="name"
				:input-label="t('erechnung', 'Inbox')"
				:clearable="false"
				:disabled="laeuft" />

			<div class="hochladen__wahl">
				<NcButton :disabled="laeuft || !ablage" data-test="dateien-waehlen" @click="eingabe?.click()">
					<template #icon>
						<NcIconSvgWrapper :path="mdiUpload" />
					</template>
					{{ t('erechnung', 'Choose files') }}
				</NcButton>
				<input ref="eingabe"
					class="hidden-visually"
					type="file"
					multiple
					:accept="ENDUNGEN"
					tabindex="-1"
					aria-hidden="true"
					data-test="datei-eingabe"
					@change="gewaehlt">
				<span class="hochladen__hinweis">{{ t('erechnung', 'XML, PDF or images, up to 50 MB each.') }}</span>
			</div>

			<ul v-if="liste.length > 0" class="hochladen__liste" aria-live="polite">
				<li v-for="(e, i) in liste" :key="i" :class="'hochladen__zeile--' + e.stand">
					<span class="hochladen__name">{{ e.name }}</span>
					<span class="hochladen__stand">
						<NcLoadingIcon v-if="e.stand === 'laeuft'" :size="16" />
						{{ e.text }}
					</span>
				</li>
			</ul>
		</div>
		<template #actions>
			<NcButton :disabled="laeuft" @click="schliessen(false)">
				{{ t('erechnung', 'Close') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import type { AblageKurz, BelegListe } from '../dienste/typen.ts'

import { mdiUpload } from '@mdi/js'
import { t } from '../dienste/l10n.ts'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { fehlerAus, hochladen } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'

const ENDUNGEN = '.xml,.pdf,.png,.jpg,.jpeg,.tif,.tiff,.webp,.heic'
/** Name des Unterordners im Eingang (so heißt er im Dateibestand, lib/Eingang/Ordner.php). */
const NICHT_ERKANNT = 'Nicht erkannt'

const props = defineProps<{
	open: boolean
	ablagen: AblageKurz[]
	vorAblage?: number | null
	/** Per Ziehen und Ablegen übergebene Dateien: werden sofort hochgeladen. */
	vorDateien?: File[]
}>()

const emit = defineEmits<{
	'update:open': [offen: boolean]
	fertig: [anzahl: number]
}>()

interface Eintrag {
	name: string
	stand: 'wartet' | 'laeuft' | 'ok' | 'hinweis' | 'fehler'
	text: string
}

const ablage = ref<AblageKurz | null>(null)
const eingabe = ref<HTMLInputElement | null>(null)
const liste = ref<Eintrag[]>([])
const laeuft = ref(false)
let neu = 0

watch(() => props.open, (offen) => {
	if (!offen) {
		return
	}
	ablage.value = props.ablagen.find((a) => a.id === props.vorAblage) ?? props.ablagen[0] ?? null
	liste.value = []
	neu = 0
	if (props.vorDateien && props.vorDateien.length > 0 && ablage.value) {
		hochladenAlle(props.vorDateien)
	}
}, { immediate: true })

function gewaehlt(e: Event): void {
	const dateien = Array.from((e.target as HTMLInputElement).files ?? [])
	;(e.target as HTMLInputElement).value = ''
	if (dateien.length > 0) {
		hochladenAlle(dateien)
	}
}

async function hochladenAlle(dateien: File[]): Promise<void> {
	if (!ablage.value) {
		return
	}
	const id = ablage.value.id
	const start = liste.value.length
	liste.value.push(...dateien.map((d): Eintrag => ({ name: d.name, stand: 'wartet', text: t('erechnung', 'Waiting') })))
	laeuft.value = true
	for (let i = 0; i < dateien.length; i++) {
		const e = liste.value[start + i]
		e.stand = 'laeuft'
		e.text = t('erechnung', 'Uploading …')
		try {
			const a = await hochladen<{ beleg: BelegListe | null, hinweis?: string }>(id, dateien[i])
			if (a.beleg === null) {
				e.stand = 'hinweis'
				e.text = t('erechnung', 'No invoice found. The file was put into the folder “{ordner}”.', { ordner: NICHT_ERKANNT })
			} else if (a.beleg.status === 'dublette' || a.beleg.dublette_art === 'moeglich') {
				e.stand = 'hinweis'
				e.text = t('erechnung', 'Received, possibly a duplicate.')
				neu++
			} else {
				e.stand = 'ok'
				e.text = t('erechnung', 'Received')
				neu++
			}
		} catch (err) {
			e.stand = 'fehler'
			e.text = fehlerText(fehlerAus(err).code)
		}
	}
	laeuft.value = false
}

function schliessen(offen: boolean): void {
	if (offen || laeuft.value) {
		return
	}
	emit('update:open', false)
	emit('fertig', neu)
}
</script>

<style scoped lang="scss">
.hochladen {
	display: flex;
	flex-direction: column;
	gap: 12px;

	&__wahl {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px 12px;
	}

	&__hinweis {
		color: var(--color-text-maxcontrast);
	}

	&__liste {
		list-style: none;
		margin: 0;
		padding: 0;

		li {
			display: flex;
			flex-wrap: wrap;
			justify-content: space-between;
			gap: 4px 12px;
			padding: 6px 0;
			border-bottom: 1px solid var(--color-border);
		}
	}

	&__name {
		overflow-wrap: anywhere;
	}

	&__stand {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		color: var(--color-text-maxcontrast);
	}

	&__zeile--ok &__stand {
		color: var(--color-success-text);
	}

	&__zeile--hinweis &__stand {
		color: var(--color-warning-text);
	}

	&__zeile--fehler &__stand {
		color: var(--color-error-text);
	}
}
</style>
