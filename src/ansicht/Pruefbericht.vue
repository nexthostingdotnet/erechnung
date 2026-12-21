<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Prüfbericht des Prüfdienstes (EN 16931 / XRechnung): Ergebnis, Regelwerk-Stand, Meldungen getrennt nach Format und
  - Geschäftsregel. Zeigt auch die Fehler der Prüfung verständlich an (Codes siehe dienste/fehler.ts).
-->
<template>
	<section class="pruefbericht" :aria-labelledby="kopfId" aria-live="polite">
		<h3 :id="kopfId">
			{{ t('erechnung', 'Check against EN 16931') }}
		</h3>

		<p v-if="laeuft" class="pruefbericht__laeuft">
			<NcLoadingIcon :size="20" />
			{{ t('erechnung', 'Checking …') }}
		</p>

		<template v-if="fehler && !laeuft">
			<PlusHinweis v-if="fehler === 'plus_noetig'" :text="pruefFehlerText(fehler)" />
			<NcNoteCard v-else
				:type="fehlerTyp"
				data-test="pruef-fehler"
				:data-code="fehler">
				{{ pruefFehlerText(fehler) }}
			</NcNoteCard>
		</template>

		<template v-if="bericht">
			<NcNoteCard v-if="bericht.veraltet" type="warning" data-test="pruef-veraltet">
				{{ t('erechnung', 'Outdated: the file was changed after this check. The report below belongs to the earlier content. Please check the invoice again.') }}
			</NcNoteCard>
			<NcNoteCard :type="ergebnis.typ" data-test="pruef-ergebnis" :data-ergebnis="bericht.ergebnis">
				<p>{{ ergebnis.text }}</p>
				<p v-if="zaehlung" class="pruefbericht__zahlen">
					{{ t('erechnung', 'Format errors: {format} · Business rule errors: {regel} · Warnings: {warnung} · Notes: {hinweis}', {
						format: zaehlung.format ?? 0,
						regel: zaehlung.geschaeftsregel ?? 0,
						warnung: zaehlung.warnung ?? 0,
						hinweis: zaehlung.hinweis ?? 0,
					}) }}
				</p>
			</NcNoteCard>

			<NcNoteCard v-if="bericht.regelwerk?.hinweis" type="info" data-test="pruef-hinweis-regelwerk">
				{{ bericht.regelwerk.hinweis }}
			</NcNoteCard>

			<dl class="pruefbericht__stand">
				<Feld v-if="regelwerkText" :name="t('erechnung', 'Rule set')" :wert="regelwerkText" />
				<Feld v-if="bericht.szenario" :name="t('erechnung', 'Scenario')" :wert="bericht.szenario" />
				<Feld v-if="validator" :name="t('erechnung', 'Validator')" :wert="validator" />
				<Feld :name="t('erechnung', 'Checked on')" :wert="geprueftAm" />
			</dl>

			<div v-for="gruppe in gruppen" :key="gruppe.klasse" class="pruefbericht__gruppe">
				<h4>{{ gruppe.titel }} ({{ gruppe.meldungen.length }})</h4>
				<p v-if="gruppe.meldungen.length === 0" class="pruefbericht__leer">
					{{ t('erechnung', 'No messages.') }}
				</p>
				<ul v-else :data-test="'meldungen-' + gruppe.klasse">
					<li v-for="(m, i) in gruppe.meldungen" :key="i" :class="'pruefbericht__' + m.stufe">
						<span class="pruefbericht__stufe">{{ stufeText(m.stufe) }}</span>
						<code class="pruefbericht__regel">{{ m.id }}</code>
						<span class="pruefbericht__text">{{ m.text }}</span>
						<details v-if="m.ort">
							<summary>{{ t('erechnung', 'Position in the XML') }}</summary>
							<code class="pruefbericht__ort">{{ m.ort }}</code>
						</details>
					</li>
				</ul>
			</div>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Bericht, Meldung } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { computed, useId } from 'vue'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import Feld from './Feld.vue'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { pruefFehlerText } from '../dienste/fehler.ts'
import { isoZeitpunkt, zeitpunkt } from '../dienste/format.ts'
import { berichtErgebnis } from '../dienste/texte.ts'

const props = defineProps<{
	bericht?: Bericht | null
	fehler?: string | null
	laeuft?: boolean
}>()

const kopfId = useId()

const ergebnis = computed(() => berichtErgebnis(props.bericht?.ergebnis ?? ''))
const zaehlung = computed(() => props.bericht?.regelwerk?.zaehlung ?? null)

/** Vorübergehende Fehler gelb, endgültige rot. */
const fehlerTyp = computed(() => {
	const f = props.fehler ?? ''
	return ['kein_xml', 'keine_rechnung', 'format_unbekannt', 'zu_gross', 'nicht_berechtigt', 'rolle', 'nicht_gefunden'].includes(f) ? 'error' : 'warning'
})

const regelwerkText = computed(() => {
	const r = props.bericht?.regelwerk?.regelwerk
	if (!r) {
		return ''
	}
	const name = typeof r.bezeichnung === 'string' ? r.bezeichnung : (typeof r.kennung === 'string' ? r.kennung : '')
	return typeof r.version === 'string' && r.version !== '' ? t('erechnung', '{name}, version {version}', { name, version: r.version }) : name
})

const validator = computed(() => {
	const v = props.bericht?.regelwerk?.regelwerk?.validator
	return typeof v === 'string' && v !== '' ? 'KoSIT Validator ' + v : ''
})

const geprueftAm = computed(() => isoZeitpunkt(props.bericht?.regelwerk?.geprueft_am) || zeitpunkt(props.bericht?.erstellt))

const gruppen = computed(() => {
	const alle = props.bericht?.meldungen ?? []
	const sortiert = (liste: Meldung[]) => [...liste].sort((a, b) => rang(a.stufe) - rang(b.stufe))
	return [
		{ klasse: 'format', titel: t('erechnung', 'Format (XML structure)'), meldungen: sortiert(alle.filter((m) => m.klasse === 'format')) },
		{ klasse: 'geschaeftsregel', titel: t('erechnung', 'Business rules'), meldungen: sortiert(alle.filter((m) => m.klasse !== 'format')) },
	]
})

function rang(stufe: string): number {
	return stufe === 'fehler' ? 0 : (stufe === 'warnung' ? 1 : 2)
}

function stufeText(stufe: string): string {
	switch (stufe) {
	case 'fehler': return t('erechnung', 'Error')
	case 'warnung': return t('erechnung', 'Warning')
	default: return t('erechnung', 'Note')
	}
}
</script>

<style scoped lang="scss">
.pruefbericht {
	margin-bottom: 20px;

	h3 {
		font-size: 1.05em;
		font-weight: bold;
		margin: 0 0 4px;
	}

	h4 {
		font-weight: bold;
		margin: 12px 0 4px;
	}

	&__laeuft {
		display: flex;
		align-items: center;
		gap: 8px;
	}

	&__zahlen {
		color: var(--color-text-maxcontrast);
	}

	&__stand {
		margin: 8px 0;
	}

	&__leer {
		color: var(--color-text-maxcontrast);
	}

	ul {
		list-style: none;
		margin: 0;
		padding: 0;
	}

	li {
		padding: 6px 0 6px 8px;
		margin-bottom: 4px;
		border-inline-start: 4px solid var(--color-border-dark);
		overflow-wrap: anywhere;
	}

	li.pruefbericht__fehler {
		border-inline-start-color: var(--color-element-error, var(--color-error));
	}

	li.pruefbericht__warnung {
		border-inline-start-color: var(--color-element-warning, var(--color-warning));
	}

	&__stufe {
		font-weight: bold;
		margin-inline-end: 6px;
	}

	&__regel {
		margin-inline-end: 6px;
	}

	&__text {
		white-space: pre-line;
	}

	&__ort {
		display: block;
		font-size: 0.85em;
		overflow-wrap: anywhere;
	}

	summary {
		cursor: pointer;
		color: var(--color-text-maxcontrast);
	}
}
</style>
