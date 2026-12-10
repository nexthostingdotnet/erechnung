<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Postfach (IMAP) anlegen oder ändern. Ein leeres Passwort beim Ändern lässt das gespeicherte unverändert.
-->
<template>
	<NcDialog :open="open"
		:name="postfach ? t('erechnung', 'Edit mailbox') : t('erechnung', 'Add mailbox')"
		size="normal"
		is-form
		@update:open="emit('update:open', $event)"
		@submit.prevent="speichern">
		<div class="postfach-form">
			<NcTextField v-model="f.name"
				:label="t('erechnung', 'Name')"
				maxlength="200"
				required />
			<div class="postfach-form__zeile">
				<NcTextField v-model="f.host"
					class="postfach-form__host"
					:label="t('erechnung', 'IMAP server')"
					:helper-text="t('erechnung', 'For example imap.example.com')"
					autocomplete="off"
					required />
				<NcTextField v-model="f.port"
					class="postfach-form__port"
					type="number"
					min="1"
					max="65535"
					:label="t('erechnung', 'Port')"
					required />
			</div>
			<fieldset class="postfach-form__gruppe">
				<legend>{{ t('erechnung', 'Encryption') }}</legend>
				<NcCheckboxRadioSwitch v-model="f.tls"
					value="ssl"
					type="radio"
					name="postfach-tls"
					@update:model-value="portVorschlag">
					{{ t('erechnung', 'SSL/TLS (usually port 993)') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-model="f.tls"
					value="starttls"
					type="radio"
					name="postfach-tls"
					@update:model-value="portVorschlag">
					{{ t('erechnung', 'STARTTLS (usually port 143)') }}
				</NcCheckboxRadioSwitch>
			</fieldset>
			<NcTextField v-model="f.benutzer"
				:label="t('erechnung', 'User name')"
				autocomplete="off"
				required />
			<NcPasswordField v-model="f.passwort"
				:label="t('erechnung', 'Password')"
				:helper-text="postfach?.passwort_gesetzt ? t('erechnung', 'Leave empty to keep the saved password.') : t('erechnung', 'Saved encrypted. Use an app password if your provider offers one.')"
				autocomplete="new-password"
				:required="!postfach?.passwort_gesetzt" />
			<NcTextField v-model="f.ordner"
				:label="t('erechnung', 'Folder to collect from')"
				:helper-text="t('erechnung', 'Only this folder is read, for example INBOX or a folder just for invoices.')"
				required />
			<fieldset class="postfach-form__gruppe">
				<legend>{{ t('erechnung', 'After collecting') }}</legend>
				<NcCheckboxRadioSwitch v-model="f.nach_abruf"
					value="verschieben"
					type="radio"
					name="postfach-nach">
					{{ t('erechnung', 'Move the mail to another folder') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-model="f.nach_abruf"
					value="gelesen"
					type="radio"
					name="postfach-nach">
					{{ t('erechnung', 'Only mark the mail as read') }}
				</NcCheckboxRadioSwitch>
			</fieldset>
			<NcTextField v-if="f.nach_abruf === 'verschieben'"
				v-model="f.ziel_ordner"
				:label="t('erechnung', 'Target folder')"
				:helper-text="t('erechnung', 'Must already exist in the mailbox, for example INBOX/Collected.')"
				required />
			<NcCheckboxRadioSwitch v-model="f.eml_ablegen" type="switch">
				{{ t('erechnung', 'Also save the whole mail (.eml) next to the invoice') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="f.aktiv" type="switch">
				{{ t('erechnung', 'Collect automatically every few minutes') }}
			</NcCheckboxRadioSwitch>
			<p class="postfach-form__hinweis">
				{{ t('erechnung', 'Only attachments that are e-invoices or PDF files are taken. The password is never shown again.') }}
			</p>
			<NcNoteCard v-if="fehler" type="error" data-test="postfach-fehler">
				{{ fehler }}
			</NcNoteCard>
		</div>
		<template #actions>
			<NcButton type="button" @click="emit('update:open', false)">
				{{ t('erechnung', 'Cancel') }}
			</NcButton>
			<NcButton type="submit"
				variant="primary"
				:disabled="laeuft"
				data-test="postfach-speichern">
				{{ t('erechnung', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import type { Postfach } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { reactive, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { fehlerAus, sendenMitPasswort } from '../dienste/api.ts'
import { postfachFehlerText, postfachFeldText } from '../dienste/fehler.ts'

const props = defineProps<{
	open: boolean
	ablageId: number
	postfach?: Postfach | null
}>()

const emit = defineEmits<{
	'update:open': [offen: boolean]
	gespeichert: [postfach: Postfach]
}>()

const f = reactive({
	name: '',
	host: '',
	port: '993',
	tls: 'ssl' as 'ssl' | 'starttls',
	benutzer: '',
	passwort: '',
	ordner: 'INBOX',
	nach_abruf: 'verschieben' as 'verschieben' | 'gelesen',
	ziel_ordner: '',
	eml_ablegen: false,
	aktiv: true,
})
const laeuft = ref(false)
const fehler = ref<string | null>(null)

watch(() => props.open, (offen) => {
	if (!offen) {
		return
	}
	const p = props.postfach
	f.name = p?.name ?? ''
	f.host = p?.host ?? ''
	f.port = String(p?.port ?? 993)
	f.tls = p?.tls ?? 'ssl'
	f.benutzer = p?.benutzer ?? ''
	f.passwort = ''
	f.ordner = p?.ordner ?? 'INBOX'
	f.nach_abruf = p?.nach_abruf ?? 'verschieben'
	f.ziel_ordner = p?.ziel_ordner ?? 'INBOX/E-Rechnung abgeholt'
	f.eml_ablegen = p?.eml_ablegen ?? false
	f.aktiv = p?.aktiv ?? true
	fehler.value = null
}, { immediate: true })

function portVorschlag(): void {
	if (f.tls === 'ssl' && f.port === '143') {
		f.port = '993'
	} else if (f.tls === 'starttls' && f.port === '993') {
		f.port = '143'
	}
}

async function speichern(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	const daten = { ...f, port: Number(f.port), ziel_ordner: f.nach_abruf === 'verschieben' ? f.ziel_ordner : '' }
	try {
		const a = props.postfach
			? await sendenMitPasswort<{ postfach: Postfach }>(`/admin/postfaecher/${props.postfach.id}`, daten, 'put')
			: await sendenMitPasswort<{ postfach: Postfach }>(`/admin/ablagen/${props.ablageId}/postfaecher`, daten)
		f.passwort = ''
		emit('gespeichert', a.postfach)
		emit('update:open', false)
	} catch (e) {
		const x = fehlerAus(e)
		if (x.code === 'abgebrochen') {
			return
		}
		fehler.value = x.code === 'eingabe' ? postfachFeldText(x.daten.feld) : postfachFehlerText(x.code)
	} finally {
		laeuft.value = false
	}
}
</script>

<style scoped lang="scss">
.postfach-form {
	display: flex;
	flex-direction: column;
	gap: 10px;

	&__zeile {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}

	&__host {
		flex: 3 1 200px;
	}

	&__port {
		flex: 1 1 90px;
	}

	&__gruppe {
		border: none;
		margin: 0;
		padding: 0;

		legend {
			font-weight: bold;
		}
	}

	&__hinweis {
		color: var(--color-text-maxcontrast);
	}
}
</style>
