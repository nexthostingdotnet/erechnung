<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Admin-Einstellungen: Plus (Lizenzpaket, unverändert eingebunden), Prüfdienst, Ablagen mit Rollen und Postfächern,
  - vorhandene Dateien durchsuchen, Änderungssperren.
-->
<template>
	<div class="erechnung-einstellungen">
		<!-- Plus-Abschnitt aus dem Lizenzpaket (src/lizenz, Kopie – nicht hier ändern). -->
		<PlusSeite />

		<NcSettingsSection v-if="!stand" :name="t('erechnung', 'E-invoices')">
			<NcLoadingIcon v-if="laedt" :size="32" />
			<NcNoteCard v-else-if="fehler" type="error">
				{{ fehlerText(fehler) }}
			</NcNoteCard>
		</NcSettingsSection>

		<template v-else>
			<PruefdienstAbschnitt :an="stand.pruefdienst.an"
				:zustimmung="stand.pruefdienst.zustimmung"
				:plus-pruefdienst="stand.plus.pruefdienst"
				:echter-admin="stand.echter_admin"
				:im-test="stand.pruefdienst.test === true"
				:test-freigabe="stand.pruefdienst.test_freigabe === true"
				:test-je-tag="stand.pruefdienst.test_je_tag"
				:avv-noetig="stand.pruefdienst.avv_noetig === true"
				:avv-grund="stand.pruefdienst.avv_grund ?? null"
				:avv-laeuft="stand.pruefdienst.avv_laeuft === true"
				@geaendert="laden" />

			<AblagenAbschnitt :stand="stand" @geaendert="laden" />

			<NcSettingsSection :name="t('erechnung', 'Existing files')"
				:description="t('erechnung', 'E-invoices are recognized when they are uploaded. Files that were already there before the app was installed can be searched once in the background. This only marks them as e-invoices in Files; nothing is moved.')">
				<NcButton :disabled="scanLaeuft || scanGestartet" data-test="scan" @click="scannen">
					{{ t('erechnung', 'Search existing files') }}
				</NcButton>
				<p v-if="scanLaeuft || scanGestartet" class="erechnung-einstellungen__dezent" role="status">
					{{ t('erechnung', 'The search runs in the background. Depending on the number of files this can take a while.') }}
				</p>
			</NcSettingsSection>

			<SperrenAbschnitt v-if="stand.plus.sperre || stand.ablagen.some((a) => a.sperre_aktiv)" :ablagen="stand.ablagen" :echter-admin="stand.echter_admin" />
			<NcSettingsSection v-else :name="t('erechnung', 'Change locks')">
				<PlusHinweis :text="t('erechnung', 'Locking filed invoices against changes until the end of the retention period is part of Plus.')" />
			</NcSettingsSection>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { AdminStand } from './dienste/typen.ts'

import { t } from './dienste/l10n.ts'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import PlusSeite from './lizenz/PlusSeite.vue'
import PlusHinweis from './teile/PlusHinweis.vue'
import AblagenAbschnitt from './verwaltung/AblagenAbschnitt.vue'
import PruefdienstAbschnitt from './verwaltung/PruefdienstAbschnitt.vue'
import SperrenAbschnitt from './verwaltung/SperrenAbschnitt.vue'
import { fehlerAus, holen, senden } from './dienste/api.ts'
import { fehlerText } from './dienste/fehler.ts'

const stand = ref<AdminStand | null>(null)
const laedt = ref(false)
const fehler = ref<string | null>(null)
const scanLaeuft = ref(false)
const scanGestartet = ref(false)

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = null
	try {
		stand.value = await holen<AdminStand>('/admin/stand')
		scanLaeuft.value = stand.value.scan_laeuft
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laedt.value = false
	}
}

async function scannen(): Promise<void> {
	try {
		await senden('/admin/scan')
		scanGestartet.value = true
	} catch (e) {
		fehler.value = fehlerAus(e).code
	}
}

onMounted(laden)
</script>

<style scoped>
.erechnung-einstellungen__dezent {
	color: var(--color-text-maxcontrast);
	margin-top: 8px;
}
</style>
