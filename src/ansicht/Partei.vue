<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eine Partei der Rechnung (Verkäufer BG-4, Käufer BG-7, Zahlungsempfänger BG-10, Steuervertreter BG-11).
-->
<template>
	<section class="partei" :aria-labelledby="kopfId">
		<h3 :id="kopfId">
			{{ titel }}
			<span v-if="nummern && nr" class="partei__nr">{{ nr }}</span>
		</h3>
		<dl>
			<Feld :name="t('erechnung', 'Name')" :nr="felder.name" :wert="partei.name" />
			<Feld :name="t('erechnung', 'Trading name')" :nr="felder.handelsname" :wert="partei.handelsname" />
			<Feld v-if="anschrift !== ''"
				:name="t('erechnung', 'Address')"
				:nr="felder.anschrift"
				:wert="anschrift" />
			<Feld :name="t('erechnung', 'VAT ID')" :nr="felder.ust_id" :wert="partei.ust_id" />
			<Feld :name="t('erechnung', 'Tax number')" :nr="felder.steuernr" :wert="partei.steuernr" />
			<Feld :name="t('erechnung', 'Registration number')" :nr="felder.register" :wert="partei.register" />
			<Feld :name="t('erechnung', 'Identifier')" :nr="felder.kennung" :wert="partei.kennung" />
			<Feld :name="t('erechnung', 'Electronic address')" :nr="felder.e_adresse" :wert="partei.e_adresse" />
			<Feld :name="t('erechnung', 'Contact')" :nr="felder.kontakt" :wert="partei.kontakt?.name" />
			<Feld :name="t('erechnung', 'Phone')" :nr="felder.telefon" :wert="partei.kontakt?.telefon" />
			<Feld :name="t('erechnung', 'Email')" :nr="felder.email" :wert="partei.kontakt?.email" />
		</dl>
	</section>
</template>

<script setup lang="ts">
import type { Anschrift, Partei } from '../dienste/typen.ts'

import { t } from '../dienste/l10n.ts'
import { computed, useId } from 'vue'
import Feld from './Feld.vue'
import { useFeldnummern } from './feldnummern.ts'
import { land } from '../dienste/format.ts'

/** BT-Nummern je Rolle. */
type Nummern = Partial<Record<'name' | 'handelsname' | 'anschrift' | 'ust_id' | 'steuernr' | 'register' | 'kennung' | 'e_adresse' | 'kontakt' | 'telefon' | 'email', string>>

const props = defineProps<{
	titel: string
	nr?: string
	partei: Partei
	felder?: Nummern
}>()

const kopfId = useId()
const nummern = useFeldnummern()
const felder = computed<Nummern>(() => props.felder ?? {})

const anschrift = computed(() => anschriftText(props.partei.anschrift))

function anschriftText(a: Anschrift | undefined): string {
	if (a === undefined) {
		return ''
	}
	const ortZeile = [a.plz, a.ort].filter((x) => x !== null && x !== '').join(' ')
	return [a.strasse, a.zusatz, ortZeile, a.region, land(a.land)].filter((x) => x !== null && x !== '').join('\n')
}
</script>

<style scoped lang="scss">
.partei {
	h3 {
		font-size: 1.05em;
		font-weight: bold;
		margin: 0 0 4px;
	}

	&__nr {
		font-family: var(--font-face-monospace, monospace);
		font-size: 0.8em;
		font-weight: normal;
		color: var(--color-text-maxcontrast);
	}

	dl {
		margin: 0;
	}
}
</style>
