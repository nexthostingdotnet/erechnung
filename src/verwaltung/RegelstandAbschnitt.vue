<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Regelstand der lokalen Prüfung: Herkunft und Datum (Paket vom Lizenzserver oder eingebaut), gültige Format-Versionen,
  - Neuerungen und Fristen der E-Rechnungspflicht. Gratis lesbar; mit Plus hält der Lizenzserver den Stand aktuell.
-->
<template>
	<NcSettingsSection :name="t('erechnung', 'Rule status')"
		:description="t('erechnung', 'The quick check uses these rules and runs in this Nextcloud. Invoices are not sent anywhere for it.')">
		<p data-test="regelstand-zeile">
			{{ regelstandZeile(regelstand, plus) }}
		</p>
		<p class="regelstand__dezent">
			{{ n('erechnung', '%n rule is checked locally.', '%n rules are checked locally.', regelstand.regeln) }}
			<template v-if="regelstand.uebersprungen > 0">
				{{ n('erechnung', '%n more rule needs a newer version of this app.', '%n more rules need a newer version of this app.', regelstand.uebersprungen) }}
			</template>
		</p>
		<PlusHinweis v-if="!plus" :text="t('erechnung', 'With Plus the rule status is kept up to date without an app update, including the XRechnung rules (BR-DE).')" />

		<h3 class="regelstand__titel">
			{{ t('erechnung', 'Format versions') }}
		</h3>
		<ul class="regelstand__liste" data-test="regelstand-formate">
			<li v-for="f in aktuelleFormate" :key="f.familie + f.version" :class="'regelstand__format--' + f.status">
				<strong>{{ f.name }}</strong>: {{ formatStatus(f) }}
				<span v-if="f.hinweis" class="regelstand__dezent"> – {{ textIn(f.hinweis) }}</span>
			</li>
		</ul>
		<details v-if="alteFormate.length > 0" class="regelstand__alt" data-test="regelstand-alt">
			<summary>{{ t('erechnung', 'Outdated versions') }} ({{ alteFormate.length }})</summary>
			<ul class="regelstand__liste">
				<li v-for="f in alteFormate" :key="f.familie + f.version" class="regelstand__format--veraltet">
					<strong>{{ f.name }}</strong>: {{ formatStatus(f) }}
					<span v-if="f.hinweis"> – {{ textIn(f.hinweis) }}</span>
				</li>
			</ul>
		</details>

		<h3 class="regelstand__titel">
			{{ t('erechnung', 'Changes') }}
		</h3>
		<ul class="regelstand__liste" data-test="regelstand-neuerungen">
			<li v-for="(neu, i) in regelstand.neuerungen" :key="i">
				<div class="regelstand__zeile">
					<span class="regelstand__datum">{{ datum(neu.datum) }}</span>
					<strong>{{ neuerungArt(neu) }} · {{ neu.betrifft }}</strong>
				</div>
				{{ textIn(neu.text) }}
				<span v-if="neu.regeln.length > 0" class="regelstand__dezent">({{ neu.regeln.join(', ') }})</span>
			</li>
		</ul>

		<h3 class="regelstand__titel">
			{{ t('erechnung', 'Deadlines for e-invoicing') }}
		</h3>
		<ul class="regelstand__liste" data-test="regelstand-fristen">
			<li v-for="(f, i) in regelstand.fristen" :key="i" :class="{ 'regelstand__vorbei': f.bis !== null && f.bis < heute }">
				<div class="regelstand__zeile">
					<span class="regelstand__datum">{{ zeitraum(f) }}</span>
					<strong>{{ fristLand(f.land) }} · {{ fristArt(f) }}</strong>
				</div>
				{{ textIn(f.text) }}
			</li>
		</ul>
		<p class="regelstand__dezent">
			{{ t('erechnung', 'Sources: {quelle}. This overview is not legal or tax advice.', { quelle: regelstand.herkunft }) }}
		</p>
	</NcSettingsSection>
</template>

<script setup lang="ts">
import type { RegelstandFrist, RegelstandUebersicht } from '../dienste/typen.ts'

import { computed } from 'vue'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import PlusHinweis from '../teile/PlusHinweis.vue'
import { datum, heuteIso } from '../dienste/format.ts'
import { n, t } from '../dienste/l10n.ts'
import { formatStatus, fristArt, fristLand, neuerungArt, regelstandZeile, textIn } from '../dienste/regelstand.ts'

const props = defineProps<{
	regelstand: RegelstandUebersicht
	/** Plus oder Test: der aktuelle Stand kommt vom Lizenzserver */
	plus: boolean
}>()

const heute = heuteIso()

/** Abgelaufene Versionen eingeklappt: Wichtig ist, was heute gilt und was kommt */
const aktuelleFormate = computed(() => props.regelstand.formate.filter((f) => f.status !== 'veraltet'))
const alteFormate = computed(() => props.regelstand.formate.filter((f) => f.status === 'veraltet'))

function zeitraum(f: RegelstandFrist): string {
	if (f.bis === null) {
		return f.ab <= heute
			? t('erechnung', 'since {datum}', { datum: datum(f.ab) })
			: t('erechnung', 'from {datum}', { datum: datum(f.ab) })
	}
	return t('erechnung', '{von} to {bis}', { von: datum(f.ab), bis: datum(f.bis) })
}
</script>

<style scoped lang="scss">
.regelstand {
	&__titel {
		font-size: 1.05em;
		font-weight: bold;
		margin: calc(var(--default-grid-baseline) * 4) 0 calc(var(--default-grid-baseline) * 2);
	}

	&__liste {
		margin: 0;
		padding: 0;
		list-style: none;
		max-width: 900px;

		li {
			padding: calc(var(--default-grid-baseline) * 1) 0 calc(var(--default-grid-baseline) * 1) calc(var(--default-grid-baseline) * 2);
			border-inline-start: 4px solid var(--color-border-dark);
			margin-bottom: calc(var(--default-grid-baseline) * 1);
		}
	}

	&__format--gilt {
		border-inline-start-color: var(--color-element-success, var(--color-success)) !important;
	}

	&__format--veraltet,
	&__vorbei {
		color: var(--color-text-maxcontrast);
	}

	&__alt {
		margin-top: calc(var(--default-grid-baseline) * 2);

		summary {
			cursor: pointer;
			color: var(--color-text-maxcontrast);
			margin-bottom: calc(var(--default-grid-baseline) * 1);
		}
	}

	/* Datum und Titel nebeneinander, auf schmalen Bildschirmen untereinander */
	&__zeile {
		display: flex;
		flex-wrap: wrap;
		column-gap: calc(var(--default-grid-baseline) * 2);
	}

	&__datum {
		min-width: 13em;
		color: var(--color-text-maxcontrast);
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}
}
</style>
