<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - App-Seite „Eingang“: nur für Personen mit einer Rolle in einer Ablage (oder Admins).
  - Links Ablagen und Filter, rechts Liste oder ein einzelner Beleg (?beleg=ID).
-->
<template>
	<NcContent app-name="erechnung">
		<NcAppNavigation :aria-label="t('erechnung', 'Inboxes and filters')">
			<template #list>
				<NcAppNavigationCaption :name="t('erechnung', 'Inboxes')" heading-id="erechnung-ablagen" is-heading />
				<NcAppNavigationItem v-if="ablagen.length > 1"
					:name="t('erechnung', 'All inboxes')"
					:active="ablageId === null"
					@click="ablageWaehlen(null)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiInboxMultipleOutline" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem v-for="ab in ablagen"
					:key="ab.id"
					:name="ab.name"
					:active="ablageId === ab.id || ablagen.length === 1"
					@click="ablageWaehlen(ab.id)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiInboxArrowDownOutline" />
					</template>
				</NcAppNavigationItem>

				<NcAppNavigationCaption :name="t('erechnung', 'Filter')" heading-id="erechnung-filter" is-heading />
				<NcAppNavigationItem v-for="f in filter"
					:key="f.id"
					:name="f.name"
					:active="filterId === f.id"
					:data-test="'filter-' + f.id"
					@click="filterWaehlen(f.id)">
					<template #counter>
						<NcCounterBubble v-if="zaehler(f) > 0" :count="zaehler(f)" />
					</template>
				</NcAppNavigationItem>
			</template>
			<template v-if="nutzer.admin" #footer>
				<ul class="app-navigation-entry__settings">
					<NcAppNavigationItem :name="t('erechnung', 'Settings')" :href="einstellungenUrl">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCogOutline" />
						</template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>

		<NcAppContent :page-heading="t('erechnung', 'Invoice inbox')">
			<div class="seite"
				:class="{ 'seite--ziehen': ziehen }"
				@dragenter.prevent="ziehenAn"
				@dragover.prevent="ziehenAn"
				@dragleave="ziehenAus"
				@drop.prevent="abgelegt">
				<HinweisKarte v-if="nutzer.admin" />
				<NcEmptyContent v-if="!nutzer.rolle && !nutzer.admin"
					:name="t('erechnung', 'No access to the invoice inbox')"
					:description="t('erechnung', 'An administrator has to give you a role in an inbox. You can still open e-invoices from the Files app.')">
					<template #icon>
						<NcIconSvgWrapper :path="mdiLockOutline" />
					</template>
				</NcEmptyContent>

				<BelegAnsicht v-else-if="belegId !== null"
					:id="belegId"
					:rechte="rechteFuerBeleg"
					@schliessen="belegSchliessen"
					@oeffnen="belegOeffnen"
					@geaendert="neuLaden" />

				<template v-else>
					<div class="seite__leiste">
						<h2 class="seite__titel">
							{{ titel }}
						</h2>
						<NcTextField v-model="suche"
							class="seite__suche"
							type="search"
							:label="t('erechnung', 'Search supplier, number or amount')"
							trailing-button-icon="close"
							:show-trailing-button="suche !== ''"
							data-test="suche"
							@trailing-button-click="suche = ''" />
						<div class="seite__knoepfe">
							<NcButton v-if="darfHochladen"
								:disabled="!plusInfo.eingang"
								:aria-describedby="!plusInfo.eingang ? 'erechnung-hochladen-plus' : undefined"
								data-test="hochladen"
								@click="hochladenOeffnen([])">
								<template #icon>
									<NcIconSvgWrapper :path="mdiUpload" />
								</template>
								{{ t('erechnung', 'Upload') }}
							</NcButton>
							<NcButton v-if="darfExport" data-test="export" @click="exportOeffnen">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDownload" />
								</template>
								{{ t('erechnung', 'Export') }}
							</NcButton>
						</div>
					</div>
					<PlusHinweis v-if="darfHochladen && !plusInfo.eingang"
						id="erechnung-hochladen-plus"
						:text="t('erechnung', 'Uploading and collecting invoices from mailboxes are part of Plus. Invoices already in the inbox stay readable.')" />

					<div v-if="auswahl.length > 0"
						class="seite__auswahl"
						role="region"
						:aria-label="t('erechnung', 'Selection')">
						<span>{{ n('erechnung', '%n selected', '%n selected', auswahl.length) }}</span>
						<NcButton v-if="darfBezahlt"
							:disabled="!plusInfo.freigabe || bezahltFaehig.length === 0"
							data-test="sammel-bezahlt"
							@click="bezahltOffen = true">
							{{ t('erechnung', 'Mark as paid') }}
						</NcButton>
						<NcButton v-if="darfExport" @click="exportOeffnen">
							{{ t('erechnung', 'Export') }}
						</NcButton>
						<NcButton variant="tertiary" @click="auswahl = []">
							{{ t('erechnung', 'Clear selection') }}
						</NcButton>
						<span v-if="darfBezahlt && plusInfo.freigabe && bezahltFaehig.length < auswahl.length" class="seite__dezent">
							{{ t('erechnung', 'Only approved invoices can be marked as paid.') }}
						</span>
					</div>

					<NcNoteCard v-if="listeFehler" type="error">
						{{ fehlerText(listeFehler) }}
					</NcNoteCard>

					<NcLoadingIcon v-if="laedt && belege.length === 0" :size="44" class="seite__laden" />
					<NcEmptyContent v-else-if="ablagen.length === 0 && geladen"
						:name="t('erechnung', 'No inbox yet')"
						:description="leerText"
						data-test="ohne-eingang">
						<template #icon>
							<NcIconSvgWrapper :path="mdiInboxOutline" />
						</template>
						<!-- Zwei Wege (Prüfbericht 20.12., K01): kostenlos in Dateien lesen oder einen Eingang einrichten -->
						<template #action>
							<div class="seite__wege">
								<NcButton v-if="nutzer.admin"
									:href="einstellungenUrl + '#eingaenge'"
									variant="primary"
									data-test="eingang-einrichten">
									{{ plusInfo.eingang ? t('erechnung', 'Set up inbox') : t('erechnung', 'Set up inbox with Plus') }}
								</NcButton>
								<NcButton :href="dateienUrl"
									:variant="nutzer.admin ? 'secondary' : 'primary'"
									data-test="aus-dateien">
									{{ t('erechnung', 'Open invoice from Files') }}
								</NcButton>
							</div>
						</template>
					</NcEmptyContent>
					<NcEmptyContent v-else-if="sichtbar.length === 0 && geladen"
						:name="suche ? t('erechnung', 'No invoices match your search') : t('erechnung', 'No invoices here')"
						data-test="leer">
						<template #icon>
							<NcIconSvgWrapper :path="mdiReceiptTextOutline" />
						</template>
					</NcEmptyContent>
					<Eingang v-else
						v-model:auswahl="auswahl"
						:belege="sichtbar"
						:ablagen="ablagenNamen"
						:mit-ablage="ablageId === null && ablagen.length > 1"
						@oeffnen="belegOeffnen" />

					<div v-if="mehrDa" class="seite__mehr">
						<NcButton :disabled="laedt" data-test="mehr-laden" @click="mehrLaden">
							{{ t('erechnung', 'Load more') }}
						</NcButton>
					</div>
				</template>

				<div v-if="ziehen" class="seite__ziel" aria-hidden="true">
					{{ t('erechnung', 'Drop files to upload them to the inbox') }}
				</div>
			</div>
		</NcAppContent>

		<HochladenDialog v-model:open="hochladenOffen"
			:ablagen="hochladenAblagen"
			:vor-ablage="ablageId"
			:vor-dateien="vorDateien"
			@fertig="(n) => n > 0 && neuLaden()" />
		<ExportDialog v-model:open="exportOffen"
			:ablagen="exportAblagen"
			:plus-export="plusInfo.export"
			:vorgabe="exportVorgabe" />
		<BezahltDialog v-model:open="bezahltOffen"
			:anzahl="bezahltFaehig.length"
			:laeuft="sammelLaeuft"
			@bestaetigt="sammelBezahlt" />
	</NcContent>
</template>

<script setup lang="ts">
import type { ExportVorgabe, Filter, FilterId } from './seiten/filter.ts'
import type { AblageKurz, AblagenAntwort, BelegListe } from './dienste/typen.ts'

import { mdiCogOutline, mdiDownload, mdiInboxArrowDownOutline, mdiInboxMultipleOutline, mdiInboxOutline, mdiLockOutline, mdiReceiptTextOutline, mdiUpload } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { n, t } from './dienste/l10n.ts'
import { generateUrl } from '@nextcloud/router'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BelegAnsicht from './seiten/BelegAnsicht.vue'
import BezahltDialog from './seiten/BezahltDialog.vue'
import Eingang from './seiten/Eingang.vue'
import ExportDialog from './seiten/ExportDialog.vue'
import HochladenDialog from './seiten/HochladenDialog.vue'
import PlusHinweis from './teile/PlusHinweis.vue'
import { fehlerAus, holen, senden } from './dienste/api.ts'
import { fehlerText } from './dienste/fehler.ts'
import { filterListe } from './seiten/filter.ts'
import HinweisKarte from './lizenz/HinweisKarte.vue'

const SEITE = 200

const nutzer = loadState<{ admin: boolean, rolle: boolean }>('erechnung', 'nutzer', { admin: false, rolle: false })
const einstellungenUrl = generateUrl('/settings/admin/erechnung')
const dateienUrl = generateUrl('/apps/files')
const filter = filterListe()

const ablagen = ref<AblageKurz[]>([])
const zaehlung = ref<Record<string, number>>({})
const plusInfo = ref<AblagenAntwort['plus']>({ eingang: false, freigabe: false, export: false, pruefdienst: false })
/** Leerer Eingang: der kostenlose Weg über Dateien steht immer dabei (Prüfbericht 20.12., K01) */
const leerText = computed((): string => {
	if (!nutzer.admin) {
		return t('erechnung', 'You do not have a role in any inbox yet. You can always open e-invoices in Files for free.')
	}
	return plusInfo.value.eingang
		? t('erechnung', 'Create an inbox in the settings to start. Reading e-invoices in Files stays free.')
		: t('erechnung', 'Reading e-invoices is free: open an XML or PDF invoice in Files. An inbox with roles and approval is part of Plus.')
})
const ablageId = ref<number | null>(null)
const filterId = ref<FilterId>('alle')
const suche = ref('')
const belege = ref<BelegListe[]>([])
const versatz = ref(0)
const mehrDa = ref(false)
const laedt = ref(false)
const geladen = ref(false)
const listeFehler = ref<string | null>(null)
const auswahl = ref<number[]>([])
const belegId = ref<number | null>(leseBeleg())

const hochladenOffen = ref(false)
const vorDateien = ref<File[]>([])
const exportOffen = ref(false)
const exportVorgabe = ref<ExportVorgabe>({})
const bezahltOffen = ref(false)
const sammelLaeuft = ref(false)
const ziehen = ref(false)

const ablagenNamen = computed(() => Object.fromEntries(ablagen.value.map((a) => [a.id, a.name])))
const aktuelle = computed(() => ablagen.value.filter((a) => ablageId.value === null || a.id === ablageId.value))
const hochladenAblagen = computed(() => aktuelle.value.filter((a) => a.rechte.hochladen))
const exportAblagen = computed(() => aktuelle.value.filter((a) => a.rechte.export))
const darfHochladen = computed(() => hochladenAblagen.value.length > 0)
const darfExport = computed(() => exportAblagen.value.length > 0)
const darfBezahlt = computed(() => aktuelle.value.some((a) => a.rechte.bezahlt))
const sichtbar = computed(() => belege.value)

const titel = computed(() => {
	const f = filter.find((x) => x.id === filterId.value)
	const ab = ablageId.value === null ? null : ablagenNamen.value[ablageId.value]
	return [ab, f && f.id !== 'alle' ? f.name : null].filter((x) => x).join(' · ') || t('erechnung', 'All documents')
})

/** Ausgewählte Belege, die man als bezahlt markieren kann (Status freigegeben, Recht in der Ablage). */
const bezahltFaehig = computed(() => belege.value.filter((b) => auswahl.value.includes(b.id)
	&& b.status === 'freigegeben'
	&& ablagen.value.find((a) => a.id === b.ablage_id)?.rechte.bezahlt === true))

const rechteFuerBeleg = computed(() => {
	const b = belege.value.find((x) => x.id === belegId.value)
	const ab = b ? ablagen.value.find((a) => a.id === b.ablage_id) : (ablagen.value.length === 1 ? ablagen.value[0] : undefined)
	if (ab) {
		return ab.rechte
	}
	// Beleg nicht in der geladenen Liste: Rechte aus allen Ablagen zusammen (nur für Erklärtexte, entschieden wird im Backend)
	const zusammen: Record<string, boolean> = {}
	for (const a of ablagen.value) {
		for (const [k, v] of Object.entries(a.rechte)) {
			zusammen[k] = zusammen[k] === true || v
		}
	}
	return zusammen
})

function zaehler(f: Filter): number {
	return f.zaehler && (ablageId.value === null || ablagen.value.length === 1) ? (zaehlung.value[f.zaehler] ?? 0) : 0
}

async function ablagenLaden(): Promise<void> {
	try {
		const a = await holen<AblagenAntwort>('/ablagen')
		ablagen.value = a.ablagen
		zaehlung.value = a.zaehlung ?? {}
		plusInfo.value = a.plus
		if (ablageId.value !== null && !a.ablagen.some((x) => x.id === ablageId.value)) {
			ablageId.value = null
		}
	} catch (e) {
		listeFehler.value = fehlerAus(e).code
	}
}

let anfrage = 0
async function listeLaden(anhaengen = false): Promise<void> {
	const nr = ++anfrage
	laedt.value = true
	listeFehler.value = null
	const f = filter.find((x) => x.id === filterId.value)
	try {
		const a = await holen<{ belege: BelegListe[] }>('/belege', {
			ablage: ablageId.value ?? undefined,
			status: f?.status ?? undefined,
			pruefung: f?.pruefung,
			suche: suche.value.trim() || undefined,
			versatz: anhaengen ? versatz.value : 0,
		})
		if (nr !== anfrage) {
			return
		}
		belege.value = anhaengen ? [...belege.value, ...a.belege] : a.belege
		mehrDa.value = a.belege.length >= SEITE
		if (!anhaengen) {
			auswahl.value = auswahl.value.filter((id) => a.belege.some((b) => b.id === id))
		}
	} catch (e) {
		if (nr === anfrage) {
			listeFehler.value = fehlerAus(e).code
		}
	} finally {
		if (nr === anfrage) {
			laedt.value = false
			geladen.value = true
		}
	}
}

function mehrLaden(): void {
	versatz.value = belege.value.length
	listeLaden(true)
}

async function neuLaden(): Promise<void> {
	versatz.value = 0
	await Promise.all([ablagenLaden(), listeLaden()])
}

function ablageWaehlen(id: number | null): void {
	ablageId.value = id
	belegSchliessen()
}

function filterWaehlen(id: FilterId): void {
	filterId.value = id
	belegSchliessen()
}

let sucheZeit: ReturnType<typeof setTimeout> | undefined
watch(suche, () => {
	clearTimeout(sucheZeit)
	sucheZeit = setTimeout(() => {
		versatz.value = 0
		listeLaden()
	}, 300)
})
watch([ablageId, filterId], () => {
	versatz.value = 0
	auswahl.value = []
	listeLaden()
})

// ?beleg=ID in der Adresse, damit Links aus der Dateien-App und „Original öffnen“ funktionieren
function leseBeleg(): number | null {
	const w = new URLSearchParams(window.location.search).get('beleg')
	return w && /^\d+$/.test(w) ? Number(w) : null
}

function belegOeffnen(id: number): void {
	belegId.value = id
	const url = new URL(window.location.href)
	url.searchParams.set('beleg', String(id))
	window.history.pushState({ beleg: id }, '', url)
}

function belegSchliessen(): void {
	if (belegId.value === null) {
		return
	}
	belegId.value = null
	const url = new URL(window.location.href)
	url.searchParams.delete('beleg')
	window.history.pushState({}, '', url)
}

function zurueckVor(): void {
	belegId.value = leseBeleg()
}

// Hochladen und Ziehen-und-Ablegen
function hochladenOeffnen(dateien: File[]): void {
	vorDateien.value = dateien
	hochladenOffen.value = true
}

function kannAblegen(e: DragEvent): boolean {
	return darfHochladen.value && plusInfo.value.eingang && belegId.value === null && (e.dataTransfer?.types ?? []).includes('Files')
}

function ziehenAn(e: DragEvent): void {
	if (kannAblegen(e)) {
		ziehen.value = true
		if (e.dataTransfer) {
			e.dataTransfer.dropEffect = 'copy'
		}
	}
}

function ziehenAus(e: DragEvent): void {
	const ziel = e.currentTarget as HTMLElement
	if (!e.relatedTarget || !ziel.contains(e.relatedTarget as Node)) {
		ziehen.value = false
	}
}

function abgelegt(e: DragEvent): void {
	const konnte = kannAblegen(e)
	ziehen.value = false
	const dateien = Array.from(e.dataTransfer?.files ?? [])
	if (konnte && dateien.length > 0) {
		hochladenOeffnen(dateien)
	}
}

function exportOeffnen(): void {
	const gewaehlt = belege.value.filter((b) => auswahl.value.includes(b.id))
	const daten = gewaehlt.map((b) => b.datum).filter((d): d is string => d !== null).sort()
	const f = filter.find((x) => x.id === filterId.value)
	exportVorgabe.value = {
		ablage: ablageId.value ?? gewaehlt[0]?.ablage_id,
		von: daten[0] ?? null,
		bis: daten[daten.length - 1] ?? null,
		status: gewaehlt.length > 0 ? [...new Set(gewaehlt.map((b) => b.status))] : (f?.status && f.status !== 'faellig' ? [f.status] : []),
		anzahl: gewaehlt.length,
	}
	exportOffen.value = true
}

/** Mehrere Belege als bezahlt markieren: es gibt keinen Sammel-Endpunkt, daher einzeln nacheinander. */
async function sammelBezahlt(d: { bezahlt_am: string, notiz: string }): Promise<void> {
	sammelLaeuft.value = true
	let ok = 0
	let fehler: string | null = null
	for (const b of bezahltFaehig.value) {
		try {
			await senden(`/belege/${b.id}/status`, { aktion: 'bezahlt', bezahlt_am: d.bezahlt_am, notiz: d.notiz })
			ok++
		} catch (e) {
			fehler = fehlerAus(e).code
		}
	}
	sammelLaeuft.value = false
	bezahltOffen.value = false
	if (ok > 0) {
		showSuccess(n('erechnung', '%n invoice marked as paid', '%n invoices marked as paid', ok))
	}
	if (fehler) {
		showError(fehlerText(fehler))
	}
	auswahl.value = []
	await neuLaden()
}

onMounted(async () => {
	window.addEventListener('popstate', zurueckVor)
	if (nutzer.rolle || nutzer.admin) {
		await neuLaden()
	}
})

onBeforeUnmount(() => {
	window.removeEventListener('popstate', zurueckVor)
	clearTimeout(sucheZeit)
})
</script>

<style scoped lang="scss">
.seite {
	position: relative;
	min-height: 100%;
	padding: 8px 12px 24px;
	box-sizing: border-box;

	&__leiste {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: 8px 12px;
		margin-bottom: 12px;
	}

	&__titel {
		flex: 1 1 100%;
		// Platz für den Knopf, der die Navigation ein- und ausklappt
		padding-inline-start: 44px;
		font-size: 1.4em;
		font-weight: bold;
		margin: 4px 0 0;
		line-height: 44px;
	}

	&__suche {
		flex: 1 1 240px;
		max-width: 420px;
	}

	&__knoepfe {
		display: flex;
		gap: 8px;
		flex-wrap: wrap;
	}

	&__auswahl {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px 12px;
		padding: 8px 12px;
		margin-bottom: 8px;
		border-radius: var(--border-radius-large);
		background-color: var(--color-primary-element-light);
		color: var(--color-primary-element-light-text);
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__laden {
		margin-top: 48px;
	}

	&__wege {
		display: flex;
		flex-wrap: wrap;
		justify-content: center;
		gap: 8px 12px;
	}

	&__mehr {
		display: flex;
		justify-content: center;
		margin-top: 16px;
	}

	&--ziehen {
		outline: 3px dashed var(--color-primary-element);
		outline-offset: -6px;
	}

	&__ziel {
		position: absolute;
		inset: 0;
		display: flex;
		align-items: center;
		justify-content: center;
		background-color: var(--color-main-background);
		opacity: 0.92;
		font-size: 1.3em;
		font-weight: bold;
		pointer-events: none;
	}
}
</style>
