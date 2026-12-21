<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Ablagen (Rechnungseingänge) mit Rollen und Postfächern.
-->
<template>
	<NcSettingsSection :name="t('erechnung', 'Inboxes')"
		:description="t('erechnung', 'An inbox is a pair of folders: new invoices arrive in the inbox folder, recognized invoices are filed in the archive folder right away. People get roles per inbox.')">
		<p v-if="stand.plaetze.grenze !== null" class="ablagen__dezent" data-test="plaetze">
			{{ plaetzeText(stand.plaetze) }}
		</p>
		<NcNoteCard v-if="stand.plaetze.ueberschritten" type="warning">
			{{ t('erechnung', 'More people have a working role than your Plus plan allows. Remove roles or get more seats.') }}
		</NcNoteCard>

		<p v-if="stand.ablagen.length === 0" class="ablagen__dezent">
			{{ t('erechnung', 'No inbox yet.') }}
		</p>
		<ul class="ablagen__liste">
			<li v-for="a in stand.ablagen"
				:key="a.id"
				class="ablagen__karte"
				:data-test="'ablage-' + a.id">
				<div class="ablagen__kopf">
					<h3>{{ a.name }}</h3>
					<span class="ablagen__dezent">{{ n('erechnung', '%n document', '%n documents', a.belege) }}</span>
				</div>
				<dl class="ablagen__fakten">
					<dt>{{ t('erechnung', 'Owner') }}</dt>
					<dd>{{ a.besitzer }}</dd>
					<dt>{{ t('erechnung', 'Inbox folder') }}</dt>
					<dd>{{ a.eingang_pfad ?? t('erechnung', 'Folder not found') }}</dd>
					<dt>{{ t('erechnung', 'Archive folder') }}</dt>
					<dd>{{ a.ablage_pfad ?? t('erechnung', 'Folder not found') }}</dd>
					<dt>{{ t('erechnung', 'Rules') }}</dt>
					<dd>{{ regeln(a) }}</dd>
					<dt>{{ t('erechnung', 'Roles') }}</dt>
					<dd>
						<template v-if="a.rollen.length === 0">
							{{ t('erechnung', 'None yet') }}
						</template>
						<ul v-else class="ablagen__rollen">
							<li v-for="r in a.rollen" :key="r.typ + r.wer + r.rolle">
								{{ r.typ === 'group' ? t('erechnung', 'Group {name}', { name: r.wer }) : r.wer }}: {{ rolleText(r.rolle) }}
							</li>
						</ul>
					</dd>
				</dl>
				<div class="ablagen__knoepfe">
					<NcButton :disabled="!stand.plus.eingang" @click="bearbeiten(a)">
						{{ t('erechnung', 'Edit') }}
					</NcButton>
					<NcButton v-if="stand.echter_admin"
						variant="tertiary"
						:disabled="a.belege > 0"
						:aria-describedby="a.belege > 0 ? 'erechnung-loeschen-' + a.id : undefined"
						@click="loeschen(a)">
						{{ t('erechnung', 'Delete') }}
					</NcButton>
					<span v-if="stand.echter_admin && a.belege > 0" :id="'erechnung-loeschen-' + a.id" class="ablagen__dezent">
						{{ t('erechnung', 'Inboxes with documents cannot be deleted.') }}
					</span>
				</div>
				<Postfaecher :ablage-id="a.id" :plus-mail="stand.plus.mail" />
			</li>
		</ul>

		<NcButton variant="primary"
			:disabled="!stand.plus.eingang"
			data-test="ablage-neu"
			@click="bearbeiten(null)">
			<template #icon>
				<NcIconSvgWrapper :path="mdiPlus" />
			</template>
			{{ t('erechnung', 'New inbox') }}
		</NcButton>
		<PlusHinweis v-if="!stand.plus.eingang" :text="t('erechnung', 'The invoice inbox with roles and approval is part of Plus. Viewing e-invoices in Files is always free.')" />
		<NcNoteCard v-if="fehler" type="error">
			{{ fehlerText(fehler) }}
		</NcNoteCard>

		<AblageAssistent v-model:open="assistentOffen"
			:ablage="bearbeitet"
			:muster-standard="stand.muster_standard"
			:plus="stand.plus"
			:plaetze="stand.plaetze"
			:pruefdienst-an="stand.pruefdienst.an"
			:echter-admin="stand.echter_admin"
			@gespeichert="emit('geaendert')" />
	</NcSettingsSection>
</template>

<script setup lang="ts">
import type { AblageVoll, AdminStand } from '../dienste/typen.ts'

import { mdiPlus } from '@mdi/js'
import { showConfirmation } from '@nextcloud/dialogs'
import { n, t } from '../dienste/l10n.ts'
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import AblageAssistent from './AblageAssistent.vue'
import Postfaecher from './Postfaecher.vue'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { fehlerAus, sendenMitPasswort } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { plaetzeText, rolleText } from '../dienste/texte.ts'

defineProps<{
	stand: AdminStand
}>()

const emit = defineEmits<{
	geaendert: []
}>()

const assistentOffen = ref(false)
const bearbeitet = ref<AblageVoll | null>(null)
const fehler = ref<string | null>(null)

function regeln(a: AblageVoll): string {
	return [
		n('erechnung', 'Keep %n year', 'Keep %n years', a.frist_jahre),
		a.vier_augen ? t('erechnung', 'four-eyes rule') : null,
		a.auto_pruefung ? t('erechnung', 'automatic check') : null,
		a.sperre_aktiv ? t('erechnung', 'change lock') : null,
	].filter((x) => x).join(', ')
}

function bearbeiten(a: AblageVoll | null): void {
	bearbeitet.value = a
	assistentOffen.value = true
}

async function loeschen(a: AblageVoll): Promise<void> {
	fehler.value = null
	const ja = await showConfirmation({
		name: t('erechnung', 'Delete inbox?'),
		text: t('erechnung', 'The inbox “{name}” and its roles and mailboxes are removed. The folders and files stay in Files.', { name: a.name }),
		labelConfirm: t('erechnung', 'Delete'),
		labelReject: t('erechnung', 'Cancel'),
		severity: 'warning',
	}).catch(() => false)
	if (!ja) {
		return
	}
	try {
		await sendenMitPasswort(`/admin/ablagen/${a.id}`, undefined, 'delete')
		emit('geaendert')
	} catch (e) {
		const f = fehlerAus(e)
		fehler.value = f.code === 'abgebrochen' ? null : f.code
	}
}
</script>

<style scoped lang="scss">
.ablagen {
	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__liste {
		margin: 0 0 12px;
		padding: 0;
		list-style: none;
	}

	&__karte {
		padding: 12px 16px;
		margin-bottom: 12px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		max-width: 900px;
	}

	&__kopf {
		display: flex;
		flex-wrap: wrap;
		align-items: baseline;
		gap: 4px 12px;

		h3 {
			font-size: 1.15em;
			font-weight: bold;
			margin: 0;
		}
	}

	&__fakten {
		display: grid;
		grid-template-columns: minmax(100px, auto) 1fr;
		gap: 4px 16px;
		margin: 8px 0;

		// Nextcloud-Kern gibt dt/dd eigene Breite, Mindesthöhe, Innenabstand und rechtsbündigen Text (wie K04)
		dt,
		dd {
			width: auto;
			min-height: 0;
			padding: 0;
			float: none;
			text-align: start;
		}

		dt {
			color: var(--color-text-maxcontrast);
		}

		dd {
			margin: 0;
			overflow-wrap: anywhere;
		}
	}

	&__rollen {
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__knoepfe {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px;
	}
}

@media (max-width: 500px) {
	.ablagen__fakten {
		grid-template-columns: 1fr;

		dd {
			margin-bottom: 6px;
		}
	}
}
</style>
