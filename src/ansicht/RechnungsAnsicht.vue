<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Lesbare E-Rechnung (gratis). Braucht nur die Datei-ID und die Quelle (DAV-Adresse) und meldet „loaded“/„errored“,
  - damit sie ab Nextcloud 36 auch als Viewer-Handler laufen kann. Im Eingang bekommt sie statt der Datei die Beleg-ID.
-->
<template>
	<article class="erechnung-ansicht" :aria-busy="laedt ? 'true' : 'false'" :aria-labelledby="titelId">
		<div v-if="laedt" class="erechnung-ansicht__laden">
			<NcLoadingIcon :size="44" :name="t('erechnung', 'Loading invoice …')" />
		</div>

		<NcEmptyContent v-else-if="fehler"
			:name="t('erechnung', 'The invoice cannot be shown')"
			:description="fehlerText"
			data-test="ansicht-fehler">
			<template #icon>
				<NcIconSvgWrapper :path="mdiFileAlertOutline" />
			</template>
		</NcEmptyContent>

		<template v-else-if="antwort">
			<header class="erechnung-ansicht__kopf">
				<div class="erechnung-ansicht__titelzeile">
					<h2 :id="titelId" data-test="titel">
						{{ titel }}
					</h2>
					<div class="erechnung-ansicht__schilder">
						<span class="schild schild--neutral" data-test="format-schild">{{ formatSchild(antwort.erkennung, antwort.datei.pdf) }}</span>
						<button type="button"
							class="schild"
							:class="anzahlWarnungen > 0 ? 'schild--warnung' : (antwort.auffaellig.length > 0 ? 'schild--neutral' : 'schild--ok')"
							:aria-expanded="schnellcheckOffen ? 'true' : 'false'"
							:aria-controls="schnellcheckId"
							data-test="schnellcheck-schild"
							@click="schnellcheckOffen = !schnellcheckOffen">
							{{ schnellcheckSchild }}
						</button>
					</div>
				</div>
				<dl v-if="r" class="erechnung-ansicht__eckdaten">
					<Feld :name="t('erechnung', 'Invoice date')" nr="BT-2" :wert="datum(r.datum)" />
					<Feld :name="t('erechnung', 'Due date')" nr="BT-9" :wert="datum(r.faellig)" />
					<Feld :name="t('erechnung', 'Seller')" nr="BT-27" :wert="r.verkaeufer.name" />
					<Feld :name="t('erechnung', 'Amount due')" nr="BT-115" :wert="geld(r.summen.zahlbetrag, r.waehrung)" />
				</dl>

				<NcNoteCard v-if="antwort.erkennung.nur_buchungshilfe" type="warning">
					{{ t('erechnung', 'This profile (MINIMUM or BASIC WL) is not a complete invoice in Germany. It only helps with booking.') }}
				</NcNoteCard>
				<NcNoteCard v-if="antwort.erkennung.eingeschraenkt" type="info">
					{{ t('erechnung', 'Old format (ZUGFeRD 1.0). Only limited display is possible.') }}
				</NcNoteCard>
				<!-- Bei offenem Schnellcheck steht derselbe Satz schon dort -->
				<NcNoteCard v-if="versionHinweis && !schnellcheckOffen" :type="versionHinweis.stufe === 'warnung' ? 'warning' : 'info'" data-test="version-hinweis">
					{{ auffaelligText(versionHinweis, null) }}
				</NcNoteCard>

				<div v-if="beleg" class="erechnung-ansicht__eingang nicht-drucken" data-test="eingang-leiste">
					<span>{{ t('erechnung', 'In the inbox: status {status}', { status: statusText(beleg.status) }) }}</span>
					<a :href="eingangLink">{{ t('erechnung', 'Open in inbox') }}</a>
				</div>

				<div class="erechnung-ansicht__werkzeuge nicht-drucken">
					<NcRadioGroup v-model="reiter" :label="t('erechnung', 'View')" hide-label>
						<NcRadioGroupButton value="rechnung" :label="t('erechnung', 'Invoice')" />
						<NcRadioGroupButton v-if="antwort.datei.pdf" value="pdf" :label="t('erechnung', 'PDF')" />
						<NcRadioGroupButton value="roh" :label="t('erechnung', 'Raw data')" />
					</NcRadioGroup>
					<NcCheckboxRadioSwitch v-model="feldnummern" type="switch" data-test="feldnummern">
						{{ t('erechnung', 'Show field numbers') }}
					</NcCheckboxRadioSwitch>
					<NcButton variant="tertiary" data-test="drucken" @click="drucken">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPrinterOutline" />
						</template>
						{{ t('erechnung', 'Print') }}
					</NcButton>
					<NcButton v-if="pruefenMoeglich"
						variant="secondary"
						:disabled="prueft"
						data-test="pruefen"
						@click="pruefen">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCheckDecagramOutline" />
						</template>
						{{ t('erechnung', 'Check (EN 16931)') }}
					</NcButton>
				</div>

				<template v-if="!ohnePlusZeile && !pruefenMoeglich">
					<PlusHinweis v-if="imTest"
						class="nicht-drucken"
						data-test="test-nur-lokal"
						:text="pruefdienstTestText()" />
					<p v-else-if="plus.hat('pruefdienst')" class="erechnung-ansicht__dezent nicht-drucken" data-test="dienst-aus">
						{{ t('erechnung', 'The check against EN 16931 is switched off. An administrator can switch it on in the settings.') }}
					</p>
					<PlusHinweis v-else class="nicht-drucken" :text="t('erechnung', 'Checking against EN 16931 and an invoice inbox are available with Plus.')" />
				</template>

				<div v-show="schnellcheckOffen" :id="schnellcheckId" class="erechnung-ansicht__schnellcheck">
					<Schnellcheck :auffaellig="antwort.auffaellig"
						:waehrung="r?.waehrung ?? null"
						:regelstand="antwort.regelstand ?? null"
						:plus="plus.hat('pruefdienst')" />
				</div>
			</header>

			<div v-if="reiter === 'rechnung'" class="erechnung-ansicht__inhalt">
				<!-- Prüfbericht oben: nach „Prüfen“ sofort sichtbar (Klicktest: lag 3000 px tiefer) -->
				<Pruefbericht v-if="!ohnePlusZeile && (bericht || pruefFehler || prueft)"
					:bericht="bericht"
					:fehler="pruefFehler"
					:laeuft="prueft" />
				<RechnungsInhalt v-if="r" :r="r" :anhang-url="anhangUrl" />
				<p v-else>
					{{ t('erechnung', 'This format is recognized but cannot be shown in detail. Use the raw data tab.') }}
				</p>
			</div>

			<div v-else-if="reiter === 'pdf'" class="erechnung-ansicht__pdf">
				<iframe v-if="pdfAdresse"
					:src="pdfAdresse"
					:title="t('erechnung', 'PDF of the invoice')"
					data-test="pdf-rahmen" />
				<div v-else class="erechnung-ansicht__pdf-ersatz">
					<p>{{ t('erechnung', 'The PDF cannot be shown here.') }}</p>
					<NcButton v-if="downloadAdresse"
						:href="downloadAdresse"
						download
						data-test="pdf-download">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDownload" />
						</template>
						{{ t('erechnung', 'Download PDF') }}
					</NcButton>
				</div>
			</div>

			<div v-else class="erechnung-ansicht__roh">
				<p v-if="antwort.xml === null">
					{{ t('erechnung', 'The XML is too large to show here.') }}
				</p>
				<pre v-else
					tabindex="0"
					:aria-label="t('erechnung', 'Raw data (XML)')"
					data-test="roh">{{ antwort.xml }}</pre>
			</div>
		</template>
	</article>
</template>

<script setup lang="ts">
import type { Bericht, BelegKurz, RechnungsAntwort } from '../dienste/typen.ts'

import { mdiCheckDecagramOutline, mdiDownload, mdiFileAlertOutline, mdiPrinterOutline } from '@mdi/js'
import { n, t } from '../dienste/l10n.ts'
import { generateUrl, getAppRootUrl } from '@nextcloud/router'
import { computed, onMounted, provide, ref, useId, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import Feld from './Feld.vue'
import Pruefbericht from './Pruefbericht.vue'
import RechnungsInhalt from './RechnungsInhalt.vue'
import Schnellcheck from './Schnellcheck.vue'
import { FELDNUMMERN } from './feldnummern.ts'
import { usePlus } from '../lizenz/usePlus.ts'
import { pruefdienstTestText, usePruefdienstImTest } from '../dienste/pruefdienstTest.ts'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { apiUrl, fehlerAus, holen, senden } from '../dienste/api.ts'
import { belegtyp } from '../dienste/codes.ts'
import { fehlerText as allgemeinFehler, keineRechnungText } from '../dienste/fehler.ts'
import { datum, geld } from '../dienste/format.ts'
import { auffaelligText, formatSchild, statusText } from '../dienste/texte.ts'

const props = defineProps<{
	/** Datei-ID (Nextcloud fileid). */
	fileId: number
	/** DAV-Adresse der Datei (für PDF-Reiter und Download); fehlt im Eingang. */
	quelle?: string
	/** Im Eingang: Zugriff über den Beleg (Rolle) statt über die Datei. */
	belegId?: number
	/** Schon geladene Antwort (die Dateiaktion „Als E-Rechnung öffnen“ prüft vorher). */
	daten?: RechnungsAntwort | null
	/** Im Eingang: Plus-Zeile und Prüfknopf übernimmt die Seitenleiste. */
	ohnePlusZeile?: boolean
	/** Feste ID der Überschrift (der Vollbild-Dialog benennt sich damit, statt den Titel in die Kopfleiste zu legen). */
	titelId?: string
}>()

const emit = defineEmits<{
	loaded: [antwort: RechnungsAntwort]
	errored: [code: string]
	geprueft: [bericht: Bericht]
	titel: [titel: string]
}>()

const plus = usePlus()
const imTest = usePruefdienstImTest()

const eigeneId = useId()
const titelId = computed(() => props.titelId ?? eigeneId)
const schnellcheckId = useId()
const laedt = ref(true)
const fehler = ref<string | null>(null)
const fehlerGrund = ref<string | null>(null)
const antwort = ref<RechnungsAntwort | null>(null)
const reiter = ref<'rechnung' | 'pdf' | 'roh'>('rechnung')
const feldnummern = ref(gemerkt())
const schnellcheckOffen = ref(false)
const bericht = ref<Bericht | null>(null)
const pruefFehler = ref<string | null>(null)
const prueft = ref(false)
const beleg = ref<BelegKurz | null>(null)

provide(FELDNUMMERN, feldnummern)

watch(feldnummern, (an) => {
	try {
		window.localStorage.setItem('erechnung-feldnummern', an ? '1' : '0')
	} catch {
		// privater Modus: nur nicht merken
	}
})

function gemerkt(): boolean {
	try {
		return window.localStorage.getItem('erechnung-feldnummern') === '1'
	} catch {
		return false
	}
}

const r = computed(() => antwort.value?.rechnung ?? null)

const titel = computed(() => {
	const typ = r.value?.belegtyp ? belegtyp(r.value.belegtyp) : t('erechnung', 'E-invoice')
	return r.value?.nummer ? typ + ' ' + r.value.nummer : typ
})

/** Rechnung in einer Version, die am Rechnungsdatum nicht (mehr) galt: gut sichtbar im Kopf, nicht nur im Schnellcheck */
const versionHinweis = computed(() => antwort.value?.auffaellig.find((a) => a.code === 'version_veraltet' || a.code === 'version_neu') ?? null)

const anzahlWarnungen = computed(() => antwort.value?.auffaellig.filter((a) => a.stufe === 'warnung').length ?? 0)

const schnellcheckSchild = computed(() => {
	const alle = antwort.value?.auffaellig.length ?? 0
	if (alle === 0) {
		return t('erechnung', 'Quick check: no issues')
	}
	return n('erechnung', 'Quick check: %n issue', 'Quick check: %n issues', alle)
})

const pruefenMoeglich = computed(() => !props.ohnePlusZeile && antwort.value?.pruefen_moeglich === true)

const fehlerText = computed(() => {
	if (fehler.value === 'keine_rechnung') {
		return keineRechnungText(fehlerGrund.value)
	}
	return allgemeinFehler(fehler.value ?? '')
})

const downloadAdresse = computed(() => props.belegId ? apiUrl(`/belege/${props.belegId}/datei`) : (props.quelle ?? ''))

const pdfAdresse = computed(() => {
	if (props.belegId || !props.quelle || getAppRootUrl('files_pdfviewer') === '') {
		return ''
	}
	return generateUrl('/apps/files_pdfviewer/?file={file}', { file: props.quelle })
})

const eingangLink = computed(() => beleg.value ? generateUrl('/apps/erechnung/') + '?beleg=' + beleg.value.id : '')

function anhangUrl(nr: number): string {
	return props.belegId ? apiUrl(`/belege/${props.belegId}/anhang/${nr}`) : apiUrl(`/rechnung/${props.fileId}/anhang/${nr}`)
}

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = null
	fehlerGrund.value = null
	beleg.value = null
	try {
		const a = props.daten ?? await holen<RechnungsAntwort>(props.belegId ? `/belege/${props.belegId}/rechnung` : `/rechnung/${props.fileId}`)
		antwort.value = a
		bericht.value = a.bericht ?? null
		pruefFehler.value = null
		schnellcheckOffen.value = a.auffaellig.some((x) => x.stufe === 'warnung')
		emit('titel', titel.value)
		emit('loaded', a)
		// Liegt die Datei in einer Ablage, die der Nutzer lesen darf, nennt die Antwort den Beleg (sonst null)
		beleg.value = props.belegId ? null : (a.beleg ?? null)
	} catch (e) {
		const f = fehlerAus(e)
		fehler.value = f.code
		fehlerGrund.value = f.grund
		emit('errored', f.code)
	} finally {
		laedt.value = false
	}
}

async function pruefen(): Promise<void> {
	prueft.value = true
	pruefFehler.value = null
	try {
		const a = await senden<{ bericht: Bericht }>(props.belegId ? `/belege/${props.belegId}/pruefen` : `/rechnung/${props.fileId}/pruefen`)
		bericht.value = a.bericht
		emit('geprueft', a.bericht)
	} catch (e) {
		pruefFehler.value = fehlerAus(e).code
	} finally {
		prueft.value = false
	}
}

function drucken(): void {
	reiter.value = 'rechnung'
	document.body.classList.add('erechnung-drucken')
	const fertig = () => {
		document.body.classList.remove('erechnung-drucken')
		window.removeEventListener('afterprint', fertig)
	}
	window.addEventListener('afterprint', fertig)
	// Erst nach dem Umschalten des Reiters drucken
	window.setTimeout(() => {
		window.print()
		window.setTimeout(fertig, 1000)
	}, 50)
}

watch(() => [props.fileId, props.belegId], () => {
	laden()
})

onMounted(laden)

defineExpose({ laden, pruefen })
</script>

<style scoped lang="scss">
.erechnung-ansicht {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 16px;
	max-width: 1200px;
	margin: 0 auto;
	width: 100%;
	box-sizing: border-box;

	&__laden {
		display: flex;
		justify-content: center;
		padding: 48px 0;
	}

	&__kopf {
		display: flex;
		flex-direction: column;
		gap: 12px;
	}

	&__titelzeile {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px 16px;

		h2 {
			margin: 0;
			font-size: 1.5em;
			overflow-wrap: anywhere;
		}
	}

	&__schilder {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}

	&__eckdaten {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
		column-gap: 20px;
		margin: 0;
	}

	&__eingang {
		display: flex;
		flex-wrap: wrap;
		gap: 8px 16px;
		align-items: center;
		padding: 8px 12px;
		border-radius: var(--border-radius-large);
		background-color: var(--color-primary-element-light);
		color: var(--color-primary-element-light-text);

		a {
			text-decoration: underline;
			font-weight: bold;
		}
	}

	&__werkzeuge {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px 16px;
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
		margin: 0;
	}

	&__schnellcheck {
		padding: 12px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
	}

	&__inhalt {
		display: flex;
		flex-direction: column;
		gap: 20px;
	}

	&__pdf {
		iframe {
			width: 100%;
			height: 75vh;
			border: 1px solid var(--color-border);
			border-radius: var(--border-radius-large);
		}
	}

	&__pdf-ersatz {
		display: flex;
		flex-direction: column;
		align-items: flex-start;
		gap: 8px;
	}

	&__roh pre {
		white-space: pre-wrap;
		overflow-wrap: anywhere;
		font-family: var(--font-face-monospace, monospace);
		font-size: 0.9em;
		padding: 12px;
		max-height: 75vh;
		overflow: auto;
		background-color: var(--color-background-dark);
		border-radius: var(--border-radius-large);

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
		}
	}
}

.schild {
	display: inline-flex;
	align-items: center;
	min-height: 28px;
	padding: 2px 10px;
	border-radius: var(--border-radius-pill);
	border: 1px solid transparent;
	font-size: 0.95em;
	font-weight: normal;
	margin: 0;

	&--neutral {
		background-color: var(--color-background-dark);
		color: var(--color-main-text);
	}

	&--ok {
		background-color: var(--color-success);
		color: var(--color-success-text, #fff);
	}

	&--warnung {
		background-color: var(--color-warning);
		color: var(--color-warning-text, #000);
	}
}

button.schild {
	cursor: pointer;

	&:focus-visible {
		outline: 2px solid var(--color-main-text);
		outline-offset: 2px;
	}
}

@media (max-width: 480px) {
	.erechnung-ansicht {
		padding: 8px;
	}

	/* Eckdaten im mobilen Kopf zweispaltig: Zahlbetrag steht ohne langes Scrollen im ersten Blick (K04) */
	.erechnung-ansicht__eckdaten {
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 4px 16px;
	}
}
</style>

<style lang="scss">
/* Druckansicht: nur die Rechnung, ohne Bedienelemente und ohne Rahmen des Dialogs */
@media print {
	body.erechnung-drucken * {
		visibility: hidden;
	}

	body.erechnung-drucken .erechnung-ansicht,
	body.erechnung-drucken .erechnung-ansicht * {
		visibility: visible;
	}

	body.erechnung-drucken .erechnung-ansicht {
		position: absolute;
		inset-block-start: 0;
		inset-inline-start: 0;
		max-width: none;
	}

	body.erechnung-drucken .erechnung-ansicht .nicht-drucken {
		display: none;
	}

	body.erechnung-drucken .modal-mask,
	body.erechnung-drucken .modal-wrapper,
	body.erechnung-drucken .modal-container,
	body.erechnung-drucken .modal-container__content,
	body.erechnung-drucken #content-vue,
	body.erechnung-drucken .app-content {
		position: static;
		overflow: visible;
		height: auto;
		max-height: none;
	}
}
</style>
