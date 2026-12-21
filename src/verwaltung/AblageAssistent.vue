<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Ablage anlegen oder ändern in 4 Schritten: Name und Besitzer, Ordner, Regeln, Rollen.
-->
<template>
	<NcDialog :open="open"
		:name="ablage ? t('erechnung', 'Edit inbox') : t('erechnung', 'New inbox')"
		size="normal"
		is-form
		@update:open="emit('update:open', $event)"
		@submit.prevent="weiter">
		<ol class="assistent__schritte" :aria-label="t('erechnung', 'Steps')">
			<li v-for="(s, i) in SCHRITTE"
				:key="i"
				:class="{ 'assistent__schritt--aktiv': schritt === i, 'assistent__schritt--fertig': schritt > i }"
				:aria-current="schritt === i ? 'step' : undefined">
				<span class="assistent__nr">{{ i + 1 }}</span>
				<span class="assistent__name">{{ s() }}</span>
			</li>
		</ol>

		<!-- 1: Name und Besitzer -->
		<div v-if="schritt === 0" class="assistent__inhalt">
			<NcTextField v-model="name"
				:label="t('erechnung', 'Name of the inbox')"
				:helper-text="t('erechnung', 'For example the company or department.')"
				maxlength="200"
				required
				data-test="ablage-name" />
			<template v-if="!ablage">
				<p v-if="!echterAdmin" class="assistent__hinweis" data-test="nur-eigenes-konto">
					{{ t('erechnung', 'With delegated administration the folders are created in your own account.') }}
				</p>
				<WerSuche v-else
					v-model="besitzer"
					:label="t('erechnung', 'Owner of the folders')"
					nur-nutzer />
				<p class="assistent__hinweis">
					{{ t('erechnung', 'The folders are created in the files of this account. Use a separate account for the company if possible, not a personal one.') }}
				</p>
			</template>
			<p v-else class="assistent__hinweis">
				{{ t('erechnung', 'Owner: {user}', { user: ablage.besitzer }) }}
			</p>
		</div>

		<!-- 2: Ordner -->
		<div v-if="schritt === 1" class="assistent__inhalt">
			<template v-if="!ablage">
				<NcTextField v-model="eingangPfad"
					:label="t('erechnung', 'Inbox folder')"
					:helper-text="t('erechnung', 'New invoices land here: by upload, from mailboxes or copied by hand.')"
					required />
				<NcTextField v-model="ablagePfad"
					:label="t('erechnung', 'Archive folder')"
					:helper-text="t('erechnung', 'Recognized invoices are filed here by supplier and date.')"
					required />
				<p class="assistent__hinweis">
					{{ t('erechnung', 'Paths in the files of the owner. Missing folders are created.') }}
				</p>
			</template>
			<template v-else>
				<dl class="assistent__fakten">
					<dt>{{ t('erechnung', 'Inbox folder') }}</dt>
					<dd>{{ ablage.eingang_pfad ?? t('erechnung', 'Folder not found') }}</dd>
					<dt>{{ t('erechnung', 'Archive folder') }}</dt>
					<dd>{{ ablage.ablage_pfad ?? t('erechnung', 'Folder not found') }}</dd>
				</dl>
				<p class="assistent__hinweis">
					{{ t('erechnung', 'The folders of an existing inbox cannot be changed here. Rename or move them in Files; the inbox follows.') }}
				</p>
			</template>
		</div>

		<!-- 3: Regeln -->
		<div v-if="schritt === 2" class="assistent__inhalt">
			<NcTextField v-model="muster"
				:label="t('erechnung', 'Filing pattern')"
				:helper-text="t('erechnung', 'Placeholders: {list}', { list: PLATZHALTER })" />
			<p class="assistent__hinweis">
				{{ t('erechnung', '{date}, {year} and {month} come from the invoice date, {received_year} and {received_month} from the day the invoice arrived. {extension} is the file type. Folders are separated by a slash.') }}
			</p>
			<NcTextField v-model="frist"
				type="number"
				min="0"
				max="30"
				:label="t('erechnung', 'Retention period in years')"
				:helper-text="t('erechnung', 'Usually 8 or 10 years for invoices in Germany. Ask your tax advisor.')" />
			<NcCheckboxRadioSwitch v-model="vierAugen" type="switch">
				{{ t('erechnung', 'Four-eyes rule: the person who checked an invoice cannot approve it') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="autoPruefung" type="switch">
				{{ t('erechnung', 'Check new e-invoices automatically with the check service') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="sperreAktiv" type="switch" :disabled="!plus.sperre">
				{{ t('erechnung', 'Lock filed invoices against changes until the end of the retention period') }}
			</NcCheckboxRadioSwitch>
			<PlusHinweis v-if="!plus.sperre" :text="t('erechnung', 'The change lock is part of Plus.')" />
		</div>

		<!-- 4: Rollen -->
		<div v-if="schritt === 3 && echterAdmin === false" class="assistent__inhalt">
			<p class="assistent__hinweis" data-test="rollen-nur-admin">
				{{ t('erechnung', 'Only administrators can assign roles. Delegated administration is not enough for this.') }}
			</p>
		</div>
		<div v-else-if="schritt === 3" class="assistent__inhalt">
			<p class="assistent__hinweis">
				{{ t('erechnung', 'Who may work in this inbox? Users and groups can have several roles.') }}
			</p>
			<ul class="assistent__rollen" data-test="rollen-liste">
				<li v-for="(r, i) in rollen" :key="r.typ + r.wer + r.rolle">
					<span class="assistent__wer">{{ r.typ === 'group' ? t('erechnung', 'Group {name}', { name: r.wer }) : r.wer }}</span>
					<span>{{ rolleText(r.rolle) }}</span>
					<NcButton variant="tertiary" :aria-label="t('erechnung', 'Remove {name} as {role}', { name: r.wer, role: rolleText(r.rolle) })" @click="rollen.splice(i, 1)">
						<template #icon>
							<NcIconSvgWrapper :path="mdiClose" />
						</template>
					</NcButton>
				</li>
				<li v-if="rollen.length === 0" class="assistent__hinweis">
					{{ t('erechnung', 'No roles yet. Only administrators can see this inbox.') }}
				</li>
			</ul>
			<div class="assistent__neu">
				<WerSuche v-model="neuWer" :label="t('erechnung', 'User or group')" />
				<NcSelect v-model="neuRolleOption"
					:options="rollenOptionen"
					label="name"
					:input-label="t('erechnung', 'Role')"
					:clearable="false" />
				<NcButton :disabled="!neuWer" @click="rolleDazu">
					{{ t('erechnung', 'Add') }}
				</NcButton>
			</div>
			<p class="assistent__hinweis">
				{{ rolleErklaerung(neuRolle) }}
			</p>
			<!-- gleiche Formatierung wie in der Verwaltung (W08: Grenze 0 = unbegrenzt, nie „1 von 0“) -->
			<p v-if="plaetze.grenze !== null" class="assistent__hinweis" data-test="assistent-plaetze">
				{{ plaetzeText(plaetze) }}
				<template v-if="plaetze.grenze > 0">
					{{ t('erechnung', 'Readers do not need a seat.') }}
				</template>
			</p>
		</div>

		<NcNoteCard v-if="fehler" type="error" data-test="assistent-fehler">
			{{ fehlerText(fehler) }}
		</NcNoteCard>

		<template #actions>
			<NcButton v-if="schritt > 0" type="button" @click="schritt--">
				{{ t('erechnung', 'Back') }}
			</NcButton>
			<NcButton type="submit"
				variant="primary"
				:disabled="laeuft || !schrittOk"
				data-test="assistent-weiter">
				{{ schritt < 3 ? t('erechnung', 'Next') : (ablage ? t('erechnung', 'Save') : t('erechnung', 'Create inbox')) }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import type { AblageVoll, AdminStand, Rolle, RolleEintrag, Treffer } from '../dienste/typen.ts'

import { mdiClose } from '@mdi/js'
import { getCurrentUser } from '@nextcloud/auth'
import { t } from '../dienste/l10n.ts'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import WerSuche from './WerSuche.vue'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { fehlerAus, sendenMitPasswort } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { plaetzeText, rolleErklaerung, rolleText } from '../dienste/texte.ts'

const ROLLEN: Rolle[] = ['bearbeiter', 'freigeber', 'buchhaltung', 'leser']
const PLATZHALTER = '{supplier} {year} {month} {date} {number} {received_year} {received_month} {extension}'
const SCHRITTE = [
	() => t('erechnung', 'Name'),
	() => t('erechnung', 'Folders'),
	() => t('erechnung', 'Rules'),
	() => t('erechnung', 'Roles'),
]

const props = defineProps<{
	open: boolean
	/** Vorhandene Ablage zum Ändern; ohne: neu anlegen */
	ablage?: AblageVoll | null
	musterStandard: string
	plus: AdminStand['plus']
	plaetze: AdminStand['plaetze']
	/** Prüfdienst eingeschaltet: Vorgabe für die automatische Prüfung */
	pruefdienstAn?: boolean
	/** false bei delegierten Admins: Ordner nur im eigenen Konto */
	echterAdmin?: boolean
}>()

const emit = defineEmits<{
	'update:open': [offen: boolean]
	gespeichert: [ablage: AblageVoll]
}>()

const schritt = ref(0)
const name = ref('')
const besitzer = ref<Treffer | null>(null)
const eingangPfad = ref('')
const ablagePfad = ref('')
const pfadeAngepasst = ref(false)
const muster = ref('')
const frist = ref('10')
const vierAugen = ref(false)
const autoPruefung = ref(false)
const sperreAktiv = ref(false)
const rollen = ref<RolleEintrag[]>([])
const neuWer = ref<Treffer | null>(null)
const neuRolle = ref<Rolle>('bearbeiter')
// Auswahl als Objekte: bei reinen Zeichenketten zeigte NcSelect den Rohwert (z. B. „bearbeiter“) als gewählten Eintrag
const rollenOptionen = computed(() => ROLLEN.map((r) => ({ id: r, name: rolleText(r) })))
const neuRolleOption = computed({
	get: () => rollenOptionen.value.find((o) => o.id === neuRolle.value) ?? null,
	set: (o: { id: Rolle, name: string } | null) => {
		if (o) {
			neuRolle.value = o.id
		}
	},
})
const laeuft = ref(false)
const fehler = ref<string | null>(null)
/** Gerade angelegt, aber die Rollen wurden abgelehnt: Der nächste Klick ändert diesen Eingang, statt einen zweiten anzulegen */
const angelegt = ref<AblageVoll | null>(null)

watch(() => props.open, (offen) => {
	if (!offen) {
		return
	}
	const a = props.ablage
	schritt.value = 0
	fehler.value = null
	angelegt.value = null
	name.value = a?.name ?? ''
	const ich = getCurrentUser()
	besitzer.value = ich ? { typ: 'user', wer: ich.uid, name: ich.displayName ?? ich.uid } : null
	eingangPfad.value = ''
	ablagePfad.value = ''
	pfadeAngepasst.value = false
	muster.value = a?.muster ?? props.musterStandard
	frist.value = String(a?.frist_jahre ?? 8)
	// Vorgaben nach Plan 3.2: Vier-Augen an, automatische Prüfung an wenn Prüfdienst an, Sperre an (wenn Plus sie hat)
	vierAugen.value = a?.vier_augen ?? true
	autoPruefung.value = a?.auto_pruefung ?? Boolean(props.pruefdienstAn)
	sperreAktiv.value = a?.sperre_aktiv ?? Boolean(props.plus.sperre)
	rollen.value = a ? a.rollen.map((r) => ({ ...r })) : []
	neuWer.value = null
	neuRolle.value = 'bearbeiter'
}, { immediate: true })

// Vorschlag für die Ordner aus dem Namen, solange niemand sie angepasst hat
watch(schritt, (s, vorher) => {
	if (s === 1 && vorher === 0 && !props.ablage && !pfadeAngepasst.value) {
		const n = name.value.trim().replace(/[/\\]/g, '-')
		eingangPfad.value = 'E-Rechnungen/' + n + '/Eingang'
		ablagePfad.value = 'E-Rechnungen/' + n + '/Ablage'
	}
	if (s === 2 && vorher === 1) {
		pfadeAngepasst.value = true
	}
})

const schrittOk = computed(() => {
	switch (schritt.value) {
	case 0: return name.value.trim() !== '' && (props.ablage !== null && props.ablage !== undefined ? true : besitzer.value !== null)
	case 1: return props.ablage ? true : eingangPfad.value.trim() !== '' && ablagePfad.value.trim() !== ''
	case 2: return /^\d{1,2}$/.test(frist.value) && Number(frist.value) <= 30 && muster.value.trim() !== ''
	default: return true
	}
})

function rolleDazu(): void {
	if (!neuWer.value) {
		return
	}
	const e: RolleEintrag = { typ: neuWer.value.typ, wer: neuWer.value.wer, rolle: neuRolle.value }
	if (!rollen.value.some((r) => r.typ === e.typ && r.wer === e.wer && r.rolle === e.rolle)) {
		rollen.value.push(e)
	}
	neuWer.value = null
}

async function weiter(): Promise<void> {
	if (!schrittOk.value) {
		return
	}
	if (schritt.value < 3) {
		schritt.value++
		return
	}
	// Person ausgewählt, aber „Hinzufügen“ vergessen: mitnehmen statt still verwerfen
	if (props.echterAdmin !== false) {
		rolleDazu()
	}
	laeuft.value = true
	fehler.value = null
	const regeln = {
		name: name.value.trim(),
		muster: muster.value.trim(),
		frist_jahre: Number(frist.value),
		vier_augen: vierAugen.value,
		auto_pruefung: autoPruefung.value,
		sperre_aktiv: sperreAktiv.value,
	}
	try {
		let a: AblageVoll
		const bestehend = props.ablage ?? angelegt.value
		if (bestehend) {
			a = (await sendenMitPasswort<{ ablage: AblageVoll }>(`/admin/ablagen/${bestehend.id}`, regeln, 'put')).ablage
		} else {
			a = (await sendenMitPasswort<{ ablage: AblageVoll }>('/admin/ablagen', {
				...regeln,
				besitzer: besitzer.value?.wer ?? '',
				eingang_pfad: eingangPfad.value.trim(),
				ablage_pfad: ablagePfad.value.trim(),
			})).ablage
			angelegt.value = a
		}
		try {
			// Rollen vergeben nur echte Admins (Sicherheit-3 Nr. 72)
			if (props.echterAdmin !== false) {
				a = (await sendenMitPasswort<{ ablage: AblageVoll }>(`/admin/ablagen/${a.id}/rollen`, { rollen: rollen.value }, 'put')).ablage
			}
		} catch (e) {
			// Ablage ist gespeichert, nur die Rollen nicht: offen lassen, Fehler zeigen
			emit('gespeichert', a)
			fehler.value = fehlerAus(e).code
			return
		}
		emit('gespeichert', a)
		emit('update:open', false)
	} catch (e) {
		fehler.value = fehlerAus(e).code
		// Fehler aus Schritt 1 oder 2 zeigen, wo man sie beheben kann
		if (['name', 'besitzer', 'besitzer_fremd'].includes(fehler.value)) {
			schritt.value = 0
		} else if (['pfad', 'pfad_freigabe', 'ordner_verschachtelt', 'eingang_belegt', 'ordner_nicht_leer'].includes(fehler.value)) {
			schritt.value = 1
		} else if (['muster', 'frist'].includes(fehler.value)) {
			schritt.value = 2
		}
	} finally {
		laeuft.value = false
	}
}
</script>

<style scoped lang="scss">
.assistent {
	&__schritte {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 16px;
		margin: 0 0 16px;
		padding: 0;
		list-style: none;

		li {
			display: flex;
			align-items: center;
			gap: 6px;
			color: var(--color-text-maxcontrast);
		}
	}

	&__schritte li.assistent__schritt--aktiv {
		color: var(--color-main-text);
		font-weight: bold;
	}

	&__nr {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 24px;
		height: 24px;
		border-radius: 50%;
		border: 1px solid var(--color-border-dark);
	}

	&__schritt--aktiv &__nr,
	&__schritt--fertig &__nr {
		background-color: var(--color-primary-element);
		border-color: var(--color-primary-element);
		color: var(--color-primary-element-text);
	}

	&__inhalt {
		display: flex;
		flex-direction: column;
		gap: 12px;
		min-height: 200px;
	}

	&__hinweis {
		color: var(--color-text-maxcontrast);
	}

	&__fakten {
		display: grid;
		grid-template-columns: auto 1fr;
		gap: 4px 12px;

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

		li {
			display: flex;
			align-items: center;
			gap: 8px;
			border-bottom: 1px solid var(--color-border);
			min-height: 44px;
		}
	}

	&__wer {
		flex: 1;
		overflow-wrap: anywhere;
	}

	&__neu {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: 8px;

		> * {
			flex: 1 1 180px;
		}

		> button {
			flex: 0 0 auto;
		}
	}
}
</style>
