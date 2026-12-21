<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Ein Beleg im Eingang: links die Rechnung, rechts Status, Aktionen, Prüfergebnis, Doppel-Hinweis und Verlauf.
-->
<template>
	<div class="beleg">
		<div class="beleg__kopf">
			<NcButton ref="zurueckKnopf"
				variant="tertiary"
				data-test="zurueck-zur-liste"
				@click="emit('schliessen')">
				<template #icon>
					<NcIconSvgWrapper :path="mdiArrowLeft" directional />
				</template>
				{{ t('erechnung', 'Back to the list') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="laedt && !a" :size="44" class="beleg__laden" />
		<NcEmptyContent v-else-if="fehler" :name="fehlerText(fehler)" data-test="beleg-fehler">
			<template #icon>
				<NcIconSvgWrapper :path="mdiAlertCircleOutline" />
			</template>
		</NcEmptyContent>

		<div v-else-if="a" class="beleg__raster">
			<section class="beleg__haupt" :aria-label="t('erechnung', 'Invoice')">
				<RechnungsAnsicht v-if="a.beleg.art === 'erechnung'"
					:key="a.beleg.id"
					:file-id="a.beleg.file_id"
					:beleg-id="a.beleg.id"
					ohne-plus-zeile />
				<div v-else class="beleg__sonstig">
					<NcNoteCard type="info">
						{{ t('erechnung', 'This document contains no e-invoice data (for example a scan or a plain PDF).') }}
					</NcNoteCard>
					<p>
						<a :href="dateiAdresse" class="beleg__link" download>
							{{ t('erechnung', 'Download original file') }}
						</a>
					</p>
					<FelderFormular v-if="a.felder_moeglich"
						:beleg-id="a.beleg.id"
						:vorgabe="a.beleg"
						@gespeichert="nachAenderung" />
				</div>
			</section>

			<aside class="beleg__leiste" :aria-label="t('erechnung', 'Details and actions')">
				<!-- Status -->
				<section class="beleg__block" :aria-labelledby="ids.status">
					<h3 :id="ids.status">
						{{ t('erechnung', 'Status') }}
					</h3>
					<p>
						<span class="beleg__status" :class="'beleg__status--' + a.beleg.status" data-test="beleg-status">{{ statusText(a.beleg.status) }}</span>
						<span class="beleg__dezent">{{ a.ablage.name }}</span>
					</p>
					<dl class="beleg__fakten">
						<template v-if="a.beleg.geprueft_am">
							<dt>{{ t('erechnung', 'Checked') }}</dt>
							<dd>{{ wer(a.beleg.geprueft_von, a.beleg.geprueft_am, a.beleg.geprueft_von_name) }}</dd>
						</template>
						<template v-if="a.beleg.freigegeben_am">
							<dt>{{ t('erechnung', 'Approved') }}</dt>
							<dd>{{ wer(a.beleg.freigegeben_von, a.beleg.freigegeben_am, a.beleg.freigegeben_von_name) }}</dd>
						</template>
						<template v-if="a.beleg.bezahlt_am">
							<dt>{{ t('erechnung', 'Paid on') }}</dt>
							<dd>
								{{ datum(a.beleg.bezahlt_am) }}<template v-if="a.beleg.bezahlt_notiz">
									, {{ a.beleg.bezahlt_notiz }}
								</template>
							</dd>
						</template>
						<template v-if="a.beleg.abgelehnt_grund">
							<dt>{{ t('erechnung', 'Reason') }}</dt>
							<dd>{{ a.beleg.abgelehnt_grund }}</dd>
						</template>
					</dl>

					<NcNoteCard v-if="a.beleg.iban_neu" type="warning" data-test="iban-neu">
						{{ t('erechnung', 'This supplier uses a new IBAN. Confirm it with the supplier before paying.') }}
					</NcNoteCard>

					<NcNoteCard v-if="doppelHinweis" type="warning" data-test="doppel-hinweis">
						<p>{{ t('erechnung', 'This may be a duplicate of an invoice that is already in the inbox.') }}</p>
						<p v-if="a.original">
							<a :href="link(a.original.id)"
								class="beleg__link"
								data-test="original"
								@click.prevent="emit('oeffnen', a.original.id)">
								{{ t('erechnung', 'Open the original: {name}', { name: bezeichnung(a.original) }) }}
							</a>
						</p>
					</NcNoteCard>

					<div class="beleg__aktionen">
						<template v-for="ak in sichtbareAktionen" :key="ak.info.id">
							<NcButton :variant="ak.info.variante"
								:disabled="ak.sicht === 'gesperrt' || laeuft !== null"
								:aria-describedby="ak.sicht === 'gesperrt' ? ids.grund + ak.info.id : undefined"
								:data-test="'aktion-' + ak.info.id"
								wide
								@click="ausloesen(ak.info)">
								<template v-if="laeuft === ak.info.id" #icon>
									<NcLoadingIcon :size="20" />
								</template>
								{{ ak.info.text() }}
							</NcButton>
							<p v-if="ak.sicht === 'gesperrt'"
								:id="ids.grund + ak.info.id"
								class="beleg__gesperrt"
								:data-test="'gesperrt-' + ak.info.id">
								{{ gesperrtGrund(a.aktionen[ak.info.id]?.grund ?? null) }}
							</p>
						</template>
					</div>
					<NcNoteCard v-if="aktionFehler" type="error" data-test="aktion-fehler">
						{{ fehlerText(aktionFehler) }}
					</NcNoteCard>
					<PlusHinweis v-if="ohnePlus" :text="t('erechnung', 'Approving, paying and handling duplicates in the inbox need Plus. Everything stays readable.')" />
				</section>

				<!-- Prüfung -->
				<section v-if="a.beleg.art === 'erechnung'" class="beleg__block" :aria-labelledby="ids.pruefung">
					<h3 :id="ids.pruefung">
						{{ t('erechnung', 'Check (EN 16931)') }}
					</h3>
					<Pruefbericht v-if="a.bericht || pruefFehler || prueft"
						:bericht="a.bericht"
						:fehler="pruefFehler"
						:laeuft="prueft" />
					<p v-else-if="a.beleg.pruef_ergebnis === 'wartet'" class="beleg__dezent">
						{{ t('erechnung', 'The check is queued and runs in the background.') }}
					</p>
					<!-- wie in der Liste: automatische Prüfung ohne Ergebnis abgebrochen -->
					<p v-else-if="a.beleg.pruef_ergebnis === 'unbekannt' || a.beleg.pruef_ergebnis === 'dienst_fehler'" class="beleg__dezent" data-test="pruefung-fehlgeschlagen">
						{{ pruefSchild(a.beleg.pruef_ergebnis).text }}
					</p>
					<p v-else class="beleg__dezent">
						{{ t('erechnung', 'Not checked yet.') }}
					</p>
					<NcButton v-if="a.pruefen_moeglich"
						:disabled="prueft"
						data-test="erneut-pruefen"
						@click="pruefen">
						{{ a.bericht ? t('erechnung', 'Check again') : t('erechnung', 'Check (EN 16931)') }}
					</NcButton>
					<template v-else>
						<PlusHinweis v-if="imTest" data-test="test-nur-lokal" :text="pruefdienstTestText()" />
						<PlusHinweis v-else-if="!plus.hat('pruefdienst')" :text="t('erechnung', 'Checking against EN 16931 is available with Plus.')" />
						<p v-else-if="!a.pruefdienst_an" class="beleg__dezent" data-test="dienst-aus">
							{{ t('erechnung', 'The check against EN 16931 is switched off. An administrator can switch it on in the settings.') }}
						</p>
						<!-- sonst: Dienst an, aber die eigene Rolle darf nicht prüfen lassen – kein irreführender Hinweis -->
					</template>
				</section>

				<!-- Verlauf -->
				<section class="beleg__block" :aria-labelledby="ids.verlauf">
					<h3 :id="ids.verlauf">
						{{ t('erechnung', 'History') }}
					</h3>
					<ol class="beleg__verlauf" data-test="verlauf">
						<li v-for="v in a.verlauf" :key="v.id">
							<span class="beleg__verlauf-text">{{ verlaufText(v) }}</span>
							<span class="beleg__dezent">{{ zeitpunkt(v.zeit) }}<template v-if="v.uid"> · {{ nutzerName(v.uid, v.uid_name) }}</template></span>
							<span v-if="verlaufNotiz(v)" class="beleg__notiz">{{ verlaufNotiz(v) }}</span>
						</li>
					</ol>
				</section>
			</aside>
		</div>

		<GrundDialog v-model:open="grundOffen"
			:titel="grundAktion?.text() ?? ''"
			:knopf="grundAktion?.text() ?? ''"
			:beschreibung="grundBeschreibung"
			:gefaehrlich="grundAktion?.variante === 'error'"
			:laeuft="laeuft !== null"
			@bestaetigt="(g) => grundAktion && ausfuehren(grundAktion, { grund: g })" />
		<BezahltDialog v-model:open="bezahltOffen"
			:anzahl="1"
			:laeuft="laeuft !== null"
			@bestaetigt="(d) => ausfuehren(AKTIONEN.find((x) => x.id === 'bezahlt')!, d)" />
	</div>
</template>

<script setup lang="ts">
import type { AktionInfo } from './aktionen.ts'
import type { BelegAntwort, BelegDetail, BelegListe, Bericht } from '../dienste/typen.ts'

import { mdiAlertCircleOutline, mdiArrowLeft } from '@mdi/js'
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '../dienste/l10n.ts'
import { generateUrl } from '@nextcloud/router'
import { computed, onMounted, ref, useId, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import BezahltDialog from './BezahltDialog.vue'
import FelderFormular from './FelderFormular.vue'
import Pruefbericht from '../ansicht/Pruefbericht.vue'
import RechnungsAnsicht from '../ansicht/RechnungsAnsicht.vue'
import GrundDialog from '../teile/GrundDialog.vue'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { AKTIONEN, sichtbarkeit } from './aktionen.ts'
import { apiUrl, fehlerAus, holen, senden } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { datum, zeitpunkt } from '../dienste/format.ts'
import { gesperrtGrund, nutzerName, pruefSchild, statusText, verlaufNotiz, verlaufText } from '../dienste/texte.ts'
import { usePlus } from '../lizenz/usePlus.ts'
import { pruefdienstTestText, usePruefdienstImTest } from '../dienste/pruefdienstTest.ts'

const props = defineProps<{
	id: number
	/** Rechte des Nutzers in der Ablage des Belegs (aus GET /ablagen) */
	rechte: Record<string, boolean>
}>()

const emit = defineEmits<{
	schliessen: []
	oeffnen: [id: number]
	geaendert: [beleg: BelegDetail]
}>()

const plus = usePlus()
const imTest = usePruefdienstImTest()
const basis = useId()
const ids = {
	status: basis + '-status',
	pruefung: basis + '-pruefung',
	verlauf: basis + '-verlauf',
	grund: basis + '-grund-',
}

const a = ref<BelegAntwort | null>(null)
const laedt = ref(false)
const fehler = ref<string | null>(null)
const laeuft = ref<string | null>(null)
const aktionFehler = ref<string | null>(null)
const prueft = ref(false)
const pruefFehler = ref<string | null>(null)
const grundOffen = ref(false)
const grundAktion = ref<AktionInfo | null>(null)
const bezahltOffen = ref(false)

const dateiAdresse = computed(() => apiUrl(`/belege/${props.id}/datei`))

const sichtbareAktionen = computed(() => {
	if (!a.value) {
		return []
	}
	const b = a.value
	return AKTIONEN
		.map((info) => ({ info, sicht: sichtbarkeit(info, b.aktionen[info.id], b.beleg.status, props.rechte) }))
		.filter((x) => x.sicht !== 'versteckt')
})

/** Doppel, das auf eine Entscheidung wartet, oder „möglicherweise doppelt“ (gleicher Lieferant und Betrag, Datum ±3 Tage) */
const doppelHinweis = computed(() => {
	const b = a.value?.beleg
	return b !== undefined && (b.status === 'dublette' || (b.dublette_art === 'moeglich' && ['neu', 'geprueft', 'freigegeben'].includes(b.status)))
})

const ohnePlus = computed(() => a.value !== null && Object.values(a.value.aktionen).some((m) => m.grund === 'plus') && sichtbareAktionen.value.some((x) => x.sicht === 'gesperrt'))

const grundBeschreibung = computed(() => {
	switch (grundAktion.value?.id) {
	case 'ablehnen': return t('erechnung', 'The invoice is marked as rejected. Please tell why.')
	case 'zurueck': return t('erechnung', 'The status goes back by one step. Please tell why.')
	case 'verwerfen': return t('erechnung', 'The duplicate is discarded and not filed. The file stays in the inbox folder.')
	default: return undefined
	}
})

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = null
	pruefFehler.value = null
	aktionFehler.value = null
	try {
		a.value = await holen<BelegAntwort>(`/belege/${props.id}`)
	} catch (e) {
		fehler.value = fehlerAus(e).code
		a.value = null
	} finally {
		laedt.value = false
	}
}

function ausloesen(info: AktionInfo): void {
	aktionFehler.value = null
	if (info.dialog === 'grund') {
		grundAktion.value = info
		grundOffen.value = true
	} else if (info.dialog === 'bezahlt') {
		bezahltOffen.value = true
	} else {
		ausfuehren(info, {})
	}
}

async function ausfuehren(info: AktionInfo, daten: Record<string, string>): Promise<void> {
	laeuft.value = info.id
	aktionFehler.value = null
	try {
		const r = await senden<{ beleg: BelegDetail }>(`/belege/${props.id}/${info.route}`, { aktion: info.id, ...daten })
		grundOffen.value = false
		bezahltOffen.value = false
		showSuccess(t('erechnung', 'Saved: {status}', { status: statusText(r.beleg.status) }))
		emit('geaendert', r.beleg)
		await laden()
	} catch (e) {
		aktionFehler.value = fehlerAus(e).code
		grundOffen.value = false
		bezahltOffen.value = false
	} finally {
		laeuft.value = null
	}
}

async function pruefen(): Promise<void> {
	prueft.value = true
	pruefFehler.value = null
	try {
		const r = await senden<{ bericht: Bericht }>(`/belege/${props.id}/pruefen`)
		if (a.value) {
			a.value.bericht = r.bericht
		}
		await laden()
	} catch (e) {
		pruefFehler.value = fehlerAus(e).code
	} finally {
		prueft.value = false
	}
}

function nachAenderung(b: BelegDetail): void {
	emit('geaendert', b)
	laden()
}

function wer(uid: string | null, zeit: number | null, name?: string | null): string {
	return [zeitpunkt(zeit), nutzerName(uid, name)].filter((x) => x).join(' · ')
}

function bezeichnung(b: BelegListe): string {
	return [b.lieferant, b.nummer, datum(b.datum)].filter((x) => x).join(', ') || '#' + b.id
}

function link(id: number): string {
	return generateUrl('/apps/erechnung/') + '?beleg=' + id
}

watch(() => props.id, laden, { immediate: true })

// Beim Öffnen (auch per Tastatur aus der Liste) den Fokus in die Ansicht holen statt auf <body> zu verlieren
const zurueckKnopf = ref<{ $el?: HTMLElement } | null>(null)
onMounted(() => zurueckKnopf.value?.$el?.focus())
</script>

<style scoped lang="scss">
.beleg {
	padding: 8px 12px 24px;

	&__kopf {
		margin-bottom: 8px;
	}

	&__laden {
		margin-top: 48px;
	}

	&__raster {
		display: grid;
		grid-template-columns: minmax(0, 1fr) minmax(260px, 340px);
		gap: 16px;
		align-items: start;
	}

	&__haupt {
		min-width: 0;
	}

	&__leiste {
		display: flex;
		flex-direction: column;
		gap: 16px;
		position: sticky;
		top: 8px;
	}

	&__block {
		padding: 12px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);

		h3 {
			font-size: 1.1em;
			font-weight: bold;
			margin: 0 0 8px;
		}
	}

	&__status {
		display: inline-block;
		padding: 2px 10px;
		margin-inline-end: 8px;
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
		font-weight: bold;

		&--bezahlt {
			background-color: var(--color-success);
			color: var(--color-success-text, #fff);
		}

		&--abgelehnt {
			background-color: var(--color-error);
			color: var(--color-error-text, #fff);
		}

		&--dublette {
			background-color: var(--color-warning);
			color: var(--color-warning-text, #000);
		}
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__fakten {
		display: grid;
		grid-template-columns: auto 1fr;
		gap: 2px 12px;
		margin: 8px 0;

		&:empty {
			display: none;
		}

		dt {
			color: var(--color-text-maxcontrast);
		}

		dd {
			margin: 0;
			overflow-wrap: anywhere;
		}
	}

	&__aktionen {
		display: flex;
		flex-direction: column;
		gap: 6px;
		margin-top: 12px;
	}

	&__gesperrt {
		font-size: 0.9em;
		color: var(--color-text-maxcontrast);
		margin: 0 0 6px;
	}

	/* wie die Links der Plus-Hinweise: auf den gelben Karten war Blau im dunklen Design kaum lesbar */
	&__link {
		color: var(--color-main-text);
		text-decoration: underline;
	}

	&__verlauf {
		list-style: none;
		margin: 0;
		padding: 0;

		li {
			display: flex;
			flex-direction: column;
			padding: 6px 0;
			border-bottom: 1px solid var(--color-border);

			&:last-child {
				border-bottom: none;
			}
		}
	}

	&__notiz {
		font-style: italic;
		overflow-wrap: anywhere;
	}

	&__sonstig {
		display: flex;
		flex-direction: column;
		gap: 12px;
		max-width: 600px;
	}
}

@media (max-width: 1024px) {
	.beleg__raster {
		grid-template-columns: minmax(0, 1fr);
	}

	/* Schmal: erst Status und Knöpfe, dann die Rechnung, dann Prüfung und Verlauf (die Rechnung lag sonst unter dem Verlauf) */
	.beleg__leiste {
		display: contents;
	}

	.beleg__leiste > .beleg__block {
		order: 1;

		&:first-child {
			order: -1;
		}
	}
}
</style>
