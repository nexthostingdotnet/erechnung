<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Prüfdienst (EN 16931) ein- und ausschalten. Einschalten nur mit Plus „pruefdienst“, Zustimmung und Passwort.
-->
<template>
	<NcSettingsSection :name="t('erechnung', 'Check service (EN 16931)')"
		:description="t('erechnung', 'Checks e-invoices against the standard EN 16931 and XRechnung with the official rules. For each check, the invoice XML is sent to the check service of Nexthosting in Germany, checked in memory and deleted right away. Nothing is stored.')">
		<p class="pruefdienst__stand" data-test="pruefdienst-stand">
			<strong>{{ istAn ? t('erechnung', 'Switched on') : t('erechnung', 'Switched off') }}</strong>
			<span v-if="istAn && zust?.zeit" class="pruefdienst__dezent">
				{{ t('erechnung', 'Agreed by {user} on {date}', { user: nutzerName(zust.uid, zust.name), date: zeitpunkt(zust.zeit) }) }}
			</span>
		</p>
		<PlusHinweis v-if="imTest" data-test="test-nur-lokal" :text="pruefdienstTestText()" />

		<p v-if="testFreigabe" class="pruefdienst__dezent" data-test="test-freigabe">
			{{ t('erechnung', 'In the free trial: up to {n} checks per day.', { n: testJeTag ?? 20 }) }}
		</p>

		<template v-if="!istAn">
			<!-- Beschluss J1: Im Test gibt es kein Kundenkonto, der AV-Vertrag wird hier verlinkt und angenommen -->
			<p v-if="testFreigabe" data-test="avv-text">
				{{ t('erechnung', 'To check invoices, their data is sent to our server. A data processing agreement applies:') }}
				<a :href="AVV_URL"
					target="_blank"
					rel="noreferrer noopener"
					data-test="avv-link">{{ t('erechnung', 'Data processing agreement') }} ↗</a>
			</p>
			<NcCheckboxRadioSwitch v-model="zugestimmt" :disabled="!plusPruefdienst || imTest || !echterAdmin" data-test="zustimmung">
				<template v-if="testFreigabe">
					{{ t('erechnung', 'I have read this and agree.') }}
				</template>
				<template v-else>
					{{ t('erechnung', 'I agree that invoice XML files are sent to the check service for checking (data processing on behalf, Art. 28 GDPR).') }}
				</template>
			</NcCheckboxRadioSwitch>
			<NcButton variant="primary"
				:disabled="!plusPruefdienst || imTest || !echterAdmin || !zugestimmt || laeuft"
				data-test="pruefdienst-an"
				@click="einschalten">
				{{ t('erechnung', 'Switch on') }}
			</NcButton>
			<PlusHinweis v-if="!plusPruefdienst && !imTest" :text="t('erechnung', 'The check service is part of Plus.')" />
			<p v-if="plusPruefdienst && !imTest && !echterAdmin" class="pruefdienst__dezent" data-test="nur-admin">
				{{ t('erechnung', 'Only administrators can switch on the check service. Delegated administration is not enough for this.') }}
			</p>
		</template>
		<NcButton v-else
			:disabled="laeuft"
			data-test="pruefdienst-aus"
			@click="ausschalten">
			{{ t('erechnung', 'Switch off') }}
		</NcButton>

		<div class="pruefdienst__test">
			<NcButton variant="secondary"
				:disabled="testet"
				data-test="verbindung-testen"
				@click="testen">
				<template v-if="testet" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ t('erechnung', 'Test connection') }}
			</NcButton>
			<div v-if="dienstStand" class="pruefdienst__ergebnis" data-test="verbindung-ok">
				<NcNoteCard type="success">
					{{ t('erechnung', 'The check service is reachable.') }}
				</NcNoteCard>
				<ul>
					<li v-if="dienstStand.validator">
						{{ t('erechnung', 'Validator: {name} {version}', { name: dienstStand.validator.name ?? '', version: dienstStand.validator.version ?? '' }) }}
					</li>
					<li v-for="(r, k) in dienstStand.regelwerke ?? {}" :key="k">
						{{ r.bezeichnung ?? k }} ({{ r.version ?? '' }})
					</li>
					<li v-if="dienstStand.stand">
						{{ t('erechnung', 'Rules as of {date}', { date: datum(dienstStand.stand) }) }}
					</li>
				</ul>
				<p v-if="(dienstStand.nicht_enthalten ?? []).length > 0" class="pruefdienst__dezent">
					{{ t('erechnung', 'Not included: {list}', { list: (dienstStand.nicht_enthalten ?? []).join(', ') }) }}
				</p>
			</div>
		</div>

		<NcNoteCard v-if="fehler" type="error" data-test="pruefdienst-fehler">
			{{ fehlerText(fehler) }}
		</NcNoteCard>
	</NcSettingsSection>
</template>

<script setup lang="ts">
import { t } from '../dienste/l10n.ts'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { fehlerAus, holen, senden, sendenMitPasswort } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { pruefdienstTestText } from '../dienste/pruefdienstTest.ts'
import { datum, zeitpunkt } from '../dienste/format.ts'
import { nutzerName } from '../dienste/texte.ts'

interface DienstStand {
	validator?: { name?: string, version?: string }
	regelwerke?: Record<string, { bezeichnung?: string, version?: string }>
	nicht_enthalten?: string[]
	stand?: string
}

const props = defineProps<{
	an: boolean
	zustimmung: { uid?: string, name?: string | null, zeit?: number } | null
	plusPruefdienst: boolean
	echterAdmin: boolean
	/** Kostenloser Test ohne Freigabe des Lizenzservers: kein externer Prüfdienst (Recht), nur lokale Prüfung. */
	imTest?: boolean
	/** Test mit Freigabe des Lizenzservers (J1): Einschalten nach AVV-Zustimmung, testJeTag Prüfungen am Tag. */
	testFreigabe?: boolean
	testJeTag?: number
}>()

/** Vertrag zur Auftragsverarbeitung (öffentlicher Rechtstext, Beschluss J1). */
const AVV_URL = 'https://nexthosting.net/avv'

const emit = defineEmits<{
	geaendert: []
}>()

const istAn = ref(props.an)
const zust = ref(props.zustimmung)
const zugestimmt = ref(false)
const laeuft = ref(false)
const testet = ref(false)
const fehler = ref<string | null>(null)
const dienstStand = ref<DienstStand | null>(null)

watch(() => [props.an, props.zustimmung], () => {
	istAn.value = props.an
	zust.value = props.zustimmung
})

async function einschalten(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	try {
		const a = await sendenMitPasswort<{ an: boolean, zustimmung: { uid?: string, name?: string | null, zeit?: number } | null }>('/admin/pruefdienst/an', { zustimmung: true })
		istAn.value = a.an
		zust.value = a.zustimmung
		zugestimmt.value = false
		emit('geaendert')
	} catch (e) {
		const f = fehlerAus(e)
		fehler.value = f.code === 'abgebrochen' ? null : f.code
	} finally {
		laeuft.value = false
	}
}

async function ausschalten(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	try {
		const a = await senden<{ an: boolean, zustimmung: { uid?: string, name?: string | null, zeit?: number } | null }>('/admin/pruefdienst/aus')
		istAn.value = a.an
		zust.value = a.zustimmung
		emit('geaendert')
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laeuft.value = false
	}
}

async function testen(): Promise<void> {
	testet.value = true
	fehler.value = null
	dienstStand.value = null
	try {
		dienstStand.value = (await holen<{ stand: DienstStand }>('/admin/pruefdienst/stand')).stand
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		testet.value = false
	}
}
</script>

<style scoped lang="scss">
.pruefdienst {
	&__stand {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 12px;
		margin-bottom: 8px;
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__test {
		margin-top: 16px;
	}

	&__ergebnis ul {
		margin: 4px 0 0 20px;
		list-style: disc;
	}
}
</style>
