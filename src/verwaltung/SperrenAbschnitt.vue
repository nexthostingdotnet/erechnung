<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Änderungssperren: Liste je Ablage, Aufheben mit Pflicht-Grund und Bestätigung, Protokoll als CSV.
-->
<template>
	<NcSettingsSection :name="t('erechnung', 'Change locks')"
		:description="t('erechnung', 'Filed invoices can be locked against changing, moving and deleting until the end of the retention period. Every lock and every lifting is logged.')">
		<p v-if="ablagen.length === 0" class="sperren__dezent">
			{{ t('erechnung', 'No inbox yet.') }}
		</p>
		<template v-else>
			<div class="sperren__wahl">
				<NcSelect v-model="ablage"
					:options="ablagen"
					label="name"
					:input-label="t('erechnung', 'Inbox')"
					:clearable="false"
					data-test="sperren-ablage" />
				<NcButton v-if="ablage"
					:href="protokollUrl"
					download
					data-test="protokoll">
					<template #icon>
						<NcIconSvgWrapper :path="mdiDownload" />
					</template>
					{{ t('erechnung', 'Download log (CSV)') }}
				</NcButton>
			</div>

			<NcLoadingIcon v-if="laedt" :size="32" />
			<p v-else-if="sperren.length === 0" class="sperren__dezent">
				{{ t('erechnung', 'No locks in this inbox.') }}
			</p>
			<div v-else
				class="sperren__rahmen"
				tabindex="0"
				role="region"
				:aria-label="t('erechnung', 'Locks')">
				<table class="sperren__tabelle">
					<thead>
						<tr>
							<th scope="col">
								{{ t('erechnung', 'File') }}
							</th>
							<th scope="col">
								{{ t('erechnung', 'Locked until') }}
							</th>
							<th scope="col">
								{{ t('erechnung', 'Last check') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{ t('erechnung', 'Actions') }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="s in sperren" :key="s.id">
							<td class="sperren__pfad">
								{{ s.pfad ?? t('erechnung', 'File not found (ID {id})', { id: s.file_id }) }}
							</td>
							<td>{{ datum(s.gesperrt_bis) }}</td>
							<td>
								<span :class="'sperren__stand--' + s.pruef_stand">{{ standText(s.pruef_stand) }}</span>
								<span v-if="s.geprueft_am" class="sperren__dezent"> · {{ zeitpunkt(s.geprueft_am) }}</span>
							</td>
							<td>
								<span v-if="s.aufgehoben_am" class="sperren__dezent">
									{{ t('erechnung', 'Lifted by {user} on {date}: {reason}', { user: nutzerName(s.aufgehoben_von, s.aufgehoben_von_name), date: zeitpunkt(s.aufgehoben_am), reason: s.aufgehoben_grund ?? '' }) }}
								</span>
								<NcButton v-else-if="echterAdmin"
									variant="tertiary"
									:data-test="'aufheben-' + s.id"
									@click="aufhebenFragen(s)">
									{{ t('erechnung', 'Lift lock') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p v-if="sperren.length >= 500" class="sperren__dezent">
				{{ t('erechnung', 'Only the latest 500 locks are shown. The log contains all of them.') }}
			</p>
		</template>
		<NcNoteCard v-if="fehler" type="error">
			{{ fehlerText(fehler) }}
		</NcNoteCard>

		<GrundDialog v-model:open="dialogOffen"
			:titel="t('erechnung', 'Lift lock')"
			:knopf="t('erechnung', 'Lift lock')"
			:beschreibung="t('erechnung', 'After lifting, the file can be changed or deleted again. Lifting a lock before the end of the retention period can violate legal obligations.')"
			:bestaetigung="t('erechnung', 'I understand that this file is then no longer protected.')"
			gefaehrlich
			:laeuft="laeuft"
			@bestaetigt="aufheben" />
	</NcSettingsSection>
</template>

<script setup lang="ts">
import type { AblageVoll, Sperre } from '../dienste/typen.ts'

import { mdiDownload } from '@mdi/js'
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '../dienste/l10n.ts'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import GrundDialog from '../teile/GrundDialog.vue'
import { apiUrl, fehlerAus, holen, sendenMitPasswort } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { datum, zeitpunkt } from '../dienste/format.ts'
import { nutzerName } from '../dienste/texte.ts'

const props = defineProps<{
	ablagen: AblageVoll[]
	echterAdmin: boolean
}>()

const ablage = ref<AblageVoll | null>(props.ablagen[0] ?? null)
const sperren = ref<Sperre[]>([])
const laedt = ref(false)
const laeuft = ref(false)
const fehler = ref<string | null>(null)
const dialogOffen = ref(false)
const gewaehlt = ref<Sperre | null>(null)

const protokollUrl = computed(() => ablage.value ? apiUrl('/admin/sperren/protokoll', { ablage: ablage.value.id }) : '')

watch(() => props.ablagen, (liste) => {
	if (!ablage.value || !liste.some((a) => a.id === ablage.value?.id)) {
		ablage.value = liste[0] ?? null
	}
})

watch(ablage, laden, { immediate: true })

async function laden(): Promise<void> {
	if (!ablage.value) {
		sperren.value = []
		return
	}
	laedt.value = true
	fehler.value = null
	try {
		sperren.value = (await holen<{ sperren: Sperre[] }>('/admin/sperren', { ablage: ablage.value.id })).sperren
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laedt.value = false
	}
}

function standText(s: string): string {
	switch (s) {
	case 'ok': return t('erechnung', 'Unchanged')
	case 'fehlt': return t('erechnung', 'Missing')
	case 'veraendert': return t('erechnung', 'Changed')
	default: return t('erechnung', 'Not checked yet')
	}
}

function aufhebenFragen(s: Sperre): void {
	gewaehlt.value = s
	dialogOffen.value = true
}

async function aufheben(grund: string): Promise<void> {
	if (!gewaehlt.value) {
		return
	}
	laeuft.value = true
	fehler.value = null
	try {
		await sendenMitPasswort(`/admin/sperren/${gewaehlt.value.id}/aufheben`, { grund })
		dialogOffen.value = false
		showSuccess(t('erechnung', 'Lock lifted'))
		await laden()
	} catch (e) {
		const f = fehlerAus(e)
		dialogOffen.value = false
		fehler.value = f.code === 'abgebrochen' ? null : f.code
	} finally {
		laeuft.value = false
	}
}
</script>

<style scoped lang="scss">
.sperren {
	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__wahl {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: 8px 12px;
		margin-bottom: 12px;

		> :first-child {
			flex: 0 1 320px;
		}
	}

	&__rahmen {
		max-width: 100%;
		overflow-x: auto;
	}

	&__tabelle {
		border-collapse: collapse;
		min-width: 600px;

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
		}
	}

	&__pfad {
		overflow-wrap: anywhere;
		max-width: 360px;
	}

	&__stand--fehlt,
	&__stand--veraendert {
		color: var(--color-error-text);
		font-weight: bold;
	}
}
</style>
