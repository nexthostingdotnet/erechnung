<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Postfächer einer Ablage: Liste, Testen, Jetzt abrufen, Ändern, Löschen (Plus „mail“; Löschen geht immer).
-->
<template>
	<div class="postfaecher">
		<h4 class="postfaecher__titel">
			{{ t('erechnung', 'Mailboxes') }}
		</h4>
		<NcLoadingIcon v-if="laedt" :size="24" />
		<p v-else-if="liste.length === 0" class="postfaecher__dezent">
			{{ t('erechnung', 'No mailbox yet. Invoices sent to a mailbox can be collected automatically.') }}
		</p>
		<ul v-else class="postfaecher__liste">
			<li v-for="p in liste" :key="p.id" :data-test="'postfach-' + p.id">
				<div class="postfaecher__kopf">
					<strong>{{ p.name }}</strong>
					<span class="postfaecher__dezent">{{ p.benutzer }} · {{ p.host }}:{{ p.port }} · {{ p.ordner }}</span>
					<span v-if="!p.aktiv" class="postfaecher__marke">{{ t('erechnung', 'Paused') }}</span>
				</div>
				<p class="postfaecher__dezent">
					<template v-if="p.letzter_abruf">
						{{ t('erechnung', 'Last collected: {time}', { time: zeitpunkt(p.letzter_abruf) }) }}
					</template>
					<template v-else>
						{{ t('erechnung', 'Not collected yet') }}
					</template>
				</p>
				<p v-if="p.letzter_fehler" class="postfaecher__fehler">
					{{ t('erechnung', 'Last error: {error}', { error: postfachFehlerText(p.letzter_fehler) }) }}
				</p>
				<NcNoteCard v-if="(p.abgebrochen ?? 0) + (p.nicht_verarbeitet ?? 0) > 0" type="warning" :data-test="'abgebrochen-' + p.id">
					<p v-if="(p.abgebrochen ?? 0) > 0">
						{{ n('erechnung', '%n mail was skipped because processing it stopped twice. It is still in the mailbox.', '%n mails were skipped because processing them stopped twice. They are still in the mailbox.', p.abgebrochen ?? 0) }}
					</p>
					<p v-if="(p.nicht_verarbeitet ?? 0) > 0" :data-test="'nicht-verarbeitet-' + p.id">
						{{ n('erechnung', '%n mail could not be processed, for example because the storage is full. It is still in the mailbox.', '%n mails could not be processed, for example because the storage is full. They are still in the mailbox.', p.nicht_verarbeitet ?? 0) }}
					</p>
					<NcButton :disabled="!plusMail || laeuft !== null" @click="erneut(p)">
						{{ t('erechnung', 'Try again') }}
					</NcButton>
				</NcNoteCard>
				<div class="postfaecher__knoepfe">
					<NcButton :disabled="!plusMail || laeuft !== null" @click="testen(p)">
						{{ t('erechnung', 'Test connection') }}
					</NcButton>
					<NcButton :disabled="!plusMail || laeuft !== null" @click="abrufen(p)">
						{{ t('erechnung', 'Collect now') }}
					</NcButton>
					<NcButton variant="tertiary" :disabled="!plusMail" @click="bearbeiten(p)">
						{{ t('erechnung', 'Edit') }}
					</NcButton>
					<NcButton variant="tertiary" :disabled="laeuft !== null" @click="loeschen(p)">
						{{ t('erechnung', 'Delete') }}
					</NcButton>
				</div>
				<NcNoteCard v-if="meldung[p.id]" :type="meldung[p.id].typ" role="status">
					<p>{{ meldung[p.id].text }}</p>
					<p v-if="meldung[p.id].ordner.length > 0" class="postfaecher__ordner">
						{{ t('erechnung', 'Folders in this mailbox: {list}', { list: meldung[p.id].ordner.join(', ') }) }}
					</p>
				</NcNoteCard>
			</li>
		</ul>
		<NcButton :disabled="!plusMail" data-test="postfach-neu" @click="bearbeiten(null)">
			<template #icon>
				<NcIconSvgWrapper :path="mdiPlus" />
			</template>
			{{ t('erechnung', 'Add mailbox') }}
		</NcButton>
		<PlusHinweis v-if="!plusMail" :text="t('erechnung', 'Collecting invoices from mailboxes is part of Plus.')" />
		<NcNoteCard v-if="fehler" type="error">
			{{ fehlerText(fehler) }}
		</NcNoteCard>

		<PostfachDialog v-model:open="dialogOffen"
			:ablage-id="ablageId"
			:postfach="bearbeitet"
			@gespeichert="laden" />
	</div>
</template>

<script setup lang="ts">
import type { Postfach } from '../dienste/typen.ts'

import { mdiPlus } from '@mdi/js'
import { showConfirmation } from '@nextcloud/dialogs'
import { n, t } from '../dienste/l10n.ts'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import PostfachDialog from './PostfachDialog.vue'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { fehlerAus, holen, senden, sendenMitPasswort } from '../dienste/api.ts'
import { fehlerText, postfachFehlerText, postfachFeldText } from '../dienste/fehler.ts'
import { zeitpunkt } from '../dienste/format.ts'

const props = defineProps<{
	ablageId: number
	plusMail: boolean
}>()

interface Meldung {
	typ: 'success' | 'error' | 'info'
	text: string
	ordner: string[]
}

const liste = ref<Postfach[]>([])
const laedt = ref(false)
const laeuft = ref<number | null>(null)
const fehler = ref<string | null>(null)
const meldung = ref<Record<number, Meldung>>({})
const dialogOffen = ref(false)
const bearbeitet = ref<Postfach | null>(null)

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = null
	try {
		liste.value = (await holen<{ postfaecher: Postfach[] }>(`/admin/ablagen/${props.ablageId}/postfaecher`)).postfaecher
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laedt.value = false
	}
}

function bearbeiten(p: Postfach | null): void {
	bearbeitet.value = p
	dialogOffen.value = true
}

function fehlerMeldung(e: unknown): Meldung {
	const f = fehlerAus(e)
	const ordner = Array.isArray(f.daten.ordner) ? f.daten.ordner.filter((o): o is string => typeof o === 'string') : []
	const text = f.code === 'eingabe' ? postfachFeldText(f.daten.feld) : postfachFehlerText(f.code)
	return { typ: 'error', text, ordner }
}

async function testen(p: Postfach): Promise<void> {
	laeuft.value = p.id
	try {
		await senden(`/admin/postfaecher/${p.id}/testen`)
		meldung.value[p.id] = { typ: 'success', text: t('erechnung', 'Connection works. Login and folders are fine.'), ordner: [] }
	} catch (e) {
		meldung.value[p.id] = fehlerMeldung(e)
	} finally {
		laeuft.value = null
	}
}

async function abrufen(p: Postfach): Promise<void> {
	laeuft.value = p.id
	try {
		const a = await senden<{ ok: boolean, neu: number }>(`/admin/postfaecher/${p.id}/abrufen`)
		meldung.value[p.id] = {
			typ: a.neu > 0 ? 'success' : 'info',
			text: a.neu > 0 ? n('erechnung', '%n new document collected.', '%n new documents collected.', a.neu) : t('erechnung', 'No new invoices in this mailbox.'),
			ordner: [],
		}
		await laden()
	} catch (e) {
		meldung.value[p.id] = fehlerMeldung(e)
	} finally {
		laeuft.value = null
	}
}

async function erneut(p: Postfach): Promise<void> {
	laeuft.value = p.id
	try {
		await senden<{ ok: boolean, erneut: number }>(`/admin/postfaecher/${p.id}/erneut`)
		meldung.value[p.id] = {
			typ: 'info',
			text: t('erechnung', 'The skipped mails will be collected again with the next run.'),
			ordner: [],
		}
		await laden()
	} catch (e) {
		meldung.value[p.id] = fehlerMeldung(e)
	} finally {
		laeuft.value = null
	}
}

async function loeschen(p: Postfach): Promise<void> {
	const ja = await showConfirmation({
		name: t('erechnung', 'Delete mailbox?'),
		text: t('erechnung', 'The mailbox “{name}” is no longer collected. Mails and invoices already collected stay where they are.', { name: p.name }),
		labelConfirm: t('erechnung', 'Delete'),
		labelReject: t('erechnung', 'Cancel'),
		severity: 'warning',
	}).catch(() => false)
	if (!ja) {
		return
	}
	laeuft.value = p.id
	try {
		await sendenMitPasswort(`/admin/postfaecher/${p.id}`, undefined, 'delete')
		await laden()
	} catch (e) {
		const f = fehlerAus(e)
		fehler.value = f.code === 'abgebrochen' ? null : f.code
	} finally {
		laeuft.value = null
	}
}

onMounted(laden)
</script>

<style scoped lang="scss">
.postfaecher {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
	margin-top: 12px;

	&__titel {
		font-weight: bold;
		margin: 0;
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__liste {
		align-self: stretch;
		margin: 0;
		padding: 0;
		list-style: none;

		> li {
			padding: 8px 0;
			border-bottom: 1px solid var(--color-border);
		}
	}

	&__kopf {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 12px;
		overflow-wrap: anywhere;
	}

	&__marke {
		padding: 0 8px;
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
	}

	&__fehler {
		color: var(--color-error-text);
	}

	&__knoepfe {
		display: flex;
		flex-wrap: wrap;
		gap: 6px;
		margin-top: 6px;
	}

	&__ordner {
		overflow-wrap: anywhere;
	}
}
</style>
