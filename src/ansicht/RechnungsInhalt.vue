<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Inhalt einer Rechnung nach den Begriffen der EN 16931: Parteien, Bezüge, Positionen, Zu- und Abschläge,
  - Steueraufstellung, Summen, Zahlung, Bemerkungen, Anhänge. Alles fremde Daten, nur als Text ausgegeben.
-->
<template>
	<div class="inhalt">
		<div class="inhalt__parteien">
			<Partei :titel="t('erechnung', 'Seller')"
				nr="BG-4"
				:partei="r.verkaeufer"
				:felder="NUMMERN_VERKAEUFER" />
			<Partei :titel="t('erechnung', 'Buyer')"
				nr="BG-7"
				:partei="r.kaeufer"
				:felder="NUMMERN_KAEUFER" />
			<Partei v-if="r.zahlungsempfaenger"
				:titel="t('erechnung', 'Payee')"
				nr="BG-10"
				:partei="r.zahlungsempfaenger"
				:felder="NUMMERN_EMPFAENGER" />
			<Partei v-if="r.steuervertreter"
				:titel="t('erechnung', 'Tax representative')"
				nr="BG-11"
				:partei="r.steuervertreter"
				:felder="NUMMERN_VERTRETER" />
			<section v-if="lieferungDa" class="inhalt__block">
				<h3>{{ t('erechnung', 'Delivery') }} <span v-if="nummern" class="inhalt__nr">BG-13</span></h3>
				<dl>
					<Feld :name="t('erechnung', 'Deliver to')" nr="BT-70" :wert="r.lieferung.name" />
					<Feld :name="t('erechnung', 'Location identifier')" nr="BT-71" :wert="r.lieferung.ort_kennung" />
					<Feld :name="t('erechnung', 'Address')" nr="BG-15" :wert="lieferAnschrift" />
					<Feld :name="t('erechnung', 'Delivery date')" nr="BT-72" :wert="datum(r.leistungsdatum)" />
					<Feld :name="t('erechnung', 'Invoicing period')" nr="BG-14" :wert="periode" />
				</dl>
			</section>
		</div>

		<section v-if="bezuegeDa" class="inhalt__block">
			<h3>{{ t('erechnung', 'References') }}</h3>
			<dl class="inhalt__spalten">
				<Feld :name="t('erechnung', 'Buyer reference (Leitweg-ID)')" nr="BT-10" :wert="r.kaeufer_referenz" />
				<Feld :name="t('erechnung', 'Purchase order')" nr="BT-13" :wert="r.bestellnr" />
				<Feld :name="t('erechnung', 'Sales order')" nr="BT-14" :wert="r.auftragsnr" />
				<Feld :name="t('erechnung', 'Contract')" nr="BT-12" :wert="r.vertragsnr" />
				<Feld :name="t('erechnung', 'Project')" nr="BT-11" :wert="r.projekt" />
				<Feld :name="t('erechnung', 'Preceding invoice')" nr="BT-25" :wert="vorherige" />
				<Feld v-if="!lieferungDa"
					:name="t('erechnung', 'Delivery date')"
					nr="BT-72"
					:wert="datum(r.leistungsdatum)" />
				<Feld v-if="!lieferungDa"
					:name="t('erechnung', 'Invoicing period')"
					nr="BG-14"
					:wert="periode" />
				<Feld :name="t('erechnung', 'Business process')" nr="BT-23" :wert="r.prozess" />
				<Feld :name="t('erechnung', 'Specification')" nr="BT-24" :wert="r.kennung" />
			</dl>
		</section>

		<section class="inhalt__block">
			<h3>{{ t('erechnung', 'Line items') }} <span v-if="nummern" class="inhalt__nr">BG-25</span></h3>
			<p v-if="r.positionen.length === 0" class="inhalt__leer">
				{{ t('erechnung', 'No line items.') }}
			</p>
			<Positionen v-else
				:positionen="r.positionen"
				:waehrung="r.waehrung"
				:gekuerzt="r.positionen_gekuerzt" />
		</section>

		<section v-if="r.zuabschlaege.length > 0" class="inhalt__block">
			<h3>{{ t('erechnung', 'Allowances and charges') }} <span v-if="nummern" class="inhalt__nr">BG-20/BG-21</span></h3>
			<ul class="inhalt__liste">
				<li v-for="(z, i) in r.zuabschlaege" :key="i">
					<strong>{{ z.zuschlag ? t('erechnung', 'Charge') : t('erechnung', 'Allowance') }}</strong>
					{{ geld(z.betrag, r.waehrung) }}
					<span v-if="z.prozent">({{ prozent(z.prozent) }} {{ t('erechnung', 'of {basis}', { basis: geld(z.basis, r.waehrung) }) }})</span>
					<span v-if="z.grund || z.grund_code"> · {{ z.grund || z.grund_code }}</span>
					<span v-if="z.steuerkategorie"> · {{ steuerkategorie(z.steuerkategorie) }} {{ prozent(z.steuersatz) }}</span>
				</li>
			</ul>
		</section>

		<div class="inhalt__unten">
			<section v-if="r.steuern.length > 0" class="inhalt__block">
				<h3>{{ t('erechnung', 'VAT breakdown') }} <span v-if="nummern" class="inhalt__nr">BG-23</span></h3>
				<div class="inhalt__tabelle"
					tabindex="0"
					role="region"
					:aria-label="t('erechnung', 'VAT breakdown')">
					<table>
						<thead>
							<tr>
								<th scope="col">
									{{ t('erechnung', 'Category') }}<span v-if="nummern" class="inhalt__nr"> BT-118</span>
								</th>
								<th scope="col" class="zahl">
									{{ t('erechnung', 'Rate') }}<span v-if="nummern" class="inhalt__nr"> BT-119</span>
								</th>
								<th scope="col" class="zahl">
									{{ t('erechnung', 'Taxable amount') }}<span v-if="nummern" class="inhalt__nr"> BT-116</span>
								</th>
								<th scope="col" class="zahl">
									{{ t('erechnung', 'VAT amount') }}<span v-if="nummern" class="inhalt__nr"> BT-117</span>
								</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="(s, i) in r.steuern" :key="i">
								<td>
									{{ steuerkategorie(s.kategorie) }}
									<span v-if="s.befreiungsgrund || s.befreiungs_code" class="inhalt__klein">
										{{ s.befreiungsgrund || befreiung(s.befreiungs_code) }}
									</span>
								</td>
								<td class="zahl">
									{{ prozent(s.satz) }}
								</td>
								<td class="zahl">
									{{ geld(s.basis, r.waehrung) }}
								</td>
								<td class="zahl">
									{{ geld(s.betrag, r.waehrung) }}
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</section>

			<section class="inhalt__block inhalt__summen">
				<h3>{{ t('erechnung', 'Totals') }} <span v-if="nummern" class="inhalt__nr">BG-22</span></h3>
				<dl>
					<Feld :name="t('erechnung', 'Sum of line items')" nr="BT-106" :wert="geld(r.summen.positionen, r.waehrung)" />
					<Feld v-if="nichtNull(r.summen.abschlaege)"
						:name="t('erechnung', 'Allowances')"
						nr="BT-107"
						:wert="geld(r.summen.abschlaege, r.waehrung)" />
					<Feld v-if="nichtNull(r.summen.zuschlaege)"
						:name="t('erechnung', 'Charges')"
						nr="BT-108"
						:wert="geld(r.summen.zuschlaege, r.waehrung)" />
					<Feld :name="t('erechnung', 'Total without VAT')" nr="BT-109" :wert="geld(r.summen.netto, r.waehrung)" />
					<Feld :name="t('erechnung', 'Total VAT')" nr="BT-110" :wert="geld(r.summen.steuer, r.waehrung)" />
					<Feld :name="t('erechnung', 'Total VAT in accounting currency')" nr="BT-111" :wert="geld(r.summen.steuer_steuerwaehrung, r.steuerwaehrung)" />
					<Feld :name="t('erechnung', 'Total with VAT')" nr="BT-112" :wert="geld(r.summen.brutto, r.waehrung)" />
					<Feld v-if="nichtNull(r.summen.vorausbezahlt)"
						:name="t('erechnung', 'Paid in advance')"
						nr="BT-113"
						:wert="geld(r.summen.vorausbezahlt, r.waehrung)" />
					<Feld v-if="nichtNull(r.summen.rundung)"
						:name="t('erechnung', 'Rounding')"
						nr="BT-114"
						:wert="geld(r.summen.rundung, r.waehrung)" />
					<div class="inhalt__zahlbetrag">
						<Feld :name="t('erechnung', 'Amount due')" nr="BT-115" :wert="geld(r.summen.zahlbetrag, r.waehrung)" />
					</div>
				</dl>
			</section>
		</div>

		<section class="inhalt__block">
			<h3>{{ t('erechnung', 'Payment') }} <span v-if="nummern" class="inhalt__nr">BG-16</span></h3>
			<dl class="inhalt__spalten">
				<Feld :name="t('erechnung', 'Due date')" nr="BT-9" :wert="datum(r.faellig)" />
				<Feld :name="t('erechnung', 'Payment means')" nr="BT-81" :wert="zahlungsartText" />
				<Feld :name="t('erechnung', 'Payment reference')" nr="BT-83" :wert="r.zahlung.verwendungszweck" />
				<Feld :name="t('erechnung', 'Payment terms')" nr="BT-20" :wert="r.zahlung.bedingungen" />
				<Feld :name="t('erechnung', 'Card')" nr="BT-87" :wert="r.zahlung.karte" />
				<Feld :name="t('erechnung', 'Mandate reference')" nr="BT-89" :wert="r.zahlung.mandat" />
				<Feld :name="t('erechnung', 'Creditor ID')" nr="BT-90" :wert="r.zahlung.glaeubiger_id" />
				<Feld :name="t('erechnung', 'Debited account')" nr="BT-91" :wert="r.zahlung.belastetes_konto" />
			</dl>
			<ul v-if="r.zahlung.konten.length > 0" class="inhalt__konten">
				<li v-for="(k, i) in r.zahlung.konten" :key="i" class="inhalt__konto">
					<dl>
						<Feld v-if="k.iban" :name="t('erechnung', 'IBAN')" nr="BT-84">
							<span class="inhalt__iban">{{ ibanAnzeige(k.iban) }}</span>
							<NcButton class="nicht-drucken"
								variant="tertiary"
								size="small"
								:aria-label="t('erechnung', 'Copy IBAN')"
								:title="t('erechnung', 'Copy IBAN')"
								data-test="iban-kopieren"
								@click="kopieren(k.iban)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiContentCopy" />
								</template>
							</NcButton>
						</Feld>
						<Feld :name="t('erechnung', 'Account name')" nr="BT-85" :wert="k.name" />
						<Feld :name="t('erechnung', 'BIC')" nr="BT-86" :wert="k.bic" />
					</dl>
				</li>
			</ul>
		</section>

		<section v-if="r.bemerkungen.length > 0" class="inhalt__block">
			<h3>{{ t('erechnung', 'Notes') }} <span v-if="nummern" class="inhalt__nr">BT-22</span></h3>
			<p v-for="(b, i) in r.bemerkungen" :key="i" class="inhalt__bemerkung">
				{{ b }}
			</p>
		</section>

		<section v-if="r.anhaenge.length > 0" class="inhalt__block">
			<h3>{{ t('erechnung', 'Attachments') }} <span v-if="nummern" class="inhalt__nr">BG-24</span></h3>
			<ul class="inhalt__liste">
				<li v-for="a in r.anhaenge" :key="a.nr">
					<a v-if="a.groesse > 0" :href="anhangUrl(a.nr)" download>
						{{ a.dateiname || a.id || t('erechnung', 'Attachment {nr}', { nr: a.nr }) }}
					</a>
					<span v-else>{{ a.dateiname || a.id || t('erechnung', 'Attachment {nr}', { nr: a.nr }) }}</span>
					<span v-if="a.groesse > 0" class="inhalt__klein-inline">({{ groesse(a.groesse) }})</span>
					<span v-if="a.beschreibung"> · {{ a.beschreibung }}</span>
					<span v-if="a.url" class="inhalt__klein">{{ t('erechnung', 'External address (not opened): {url}', { url: a.url }) }}</span>
				</li>
			</ul>
		</section>
	</div>
</template>

<script setup lang="ts">
import type { Rechnung } from '../dienste/typen.ts'

import { mdiContentCopy } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '../dienste/l10n.ts'
import { computed } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import Feld from './Feld.vue'
import Partei from './Partei.vue'
import Positionen from './Positionen.vue'
import { useFeldnummern } from './feldnummern.ts'
import { befreiung, steuerkategorie, zahlungsart } from '../dienste/codes.ts'
import { alsZahl, datum, geld, groesse, ibanAnzeige, land, prozent } from '../dienste/format.ts'

const props = defineProps<{
	r: Rechnung
	/** Adresse eines Anhangs (Datei- oder Belegzugriff). */
	anhangUrl: (nr: number) => string
}>()

const NUMMERN_VERKAEUFER = { name: 'BT-27', handelsname: 'BT-28', anschrift: 'BG-5', ust_id: 'BT-31', steuernr: 'BT-32', register: 'BT-30', kennung: 'BT-29', e_adresse: 'BT-34', kontakt: 'BT-41', telefon: 'BT-42', email: 'BT-43' }
const NUMMERN_KAEUFER = { name: 'BT-44', handelsname: 'BT-45', anschrift: 'BG-8', ust_id: 'BT-48', register: 'BT-47', kennung: 'BT-46', e_adresse: 'BT-49', kontakt: 'BT-56', telefon: 'BT-57', email: 'BT-58' }
const NUMMERN_EMPFAENGER = { name: 'BT-59', kennung: 'BT-60', register: 'BT-61' }
const NUMMERN_VERTRETER = { name: 'BT-62', ust_id: 'BT-63', anschrift: 'BG-12' }

const nummern = useFeldnummern()

const lieferAnschrift = computed(() => {
	const a = props.r.lieferung.anschrift
	const ortZeile = [a.plz, a.ort].filter((x) => x).join(' ')
	return [a.strasse, a.zusatz, ortZeile, a.region, land(a.land)].filter((x) => x).join('\n')
})

const periode = computed(() => {
	if (!props.r.zeitraum_von && !props.r.zeitraum_bis) {
		return ''
	}
	return t('erechnung', '{von} to {bis}', { von: datum(props.r.zeitraum_von) || '…', bis: datum(props.r.zeitraum_bis) || '…' })
})

const lieferungDa = computed(() => Boolean(props.r.lieferung.name || props.r.lieferung.ort_kennung || lieferAnschrift.value))

const vorherige = computed(() => {
	if (!props.r.vorherige_rechnung) {
		return ''
	}
	return props.r.vorherige_datum ? t('erechnung', '{nummer} of {datum}', { nummer: props.r.vorherige_rechnung, datum: datum(props.r.vorherige_datum) }) : props.r.vorherige_rechnung
})

const bezuegeDa = computed(() => {
	const r = props.r
	return Boolean(r.kaeufer_referenz || r.bestellnr || r.auftragsnr || r.vertragsnr || r.projekt || r.vorherige_rechnung || r.prozess || r.kennung || r.leistungsdatum || periode.value)
})

const zahlungsartText = computed(() => {
	const z = props.r.zahlung
	if (!z.art_code) {
		return z.art_text ?? ''
	}
	const name = zahlungsart(z.art_code)
	return z.art_text && z.art_text !== name ? name + ' (' + z.art_text + ')' : name
})

function nichtNull(w: string | null): boolean {
	const z = alsZahl(w)
	return w !== null && w !== '' && z !== 0
}

async function kopieren(iban: string | null): Promise<void> {
	if (iban === null) {
		return
	}
	try {
		await navigator.clipboard.writeText(iban.replace(/\s+/g, ''))
		showSuccess(t('erechnung', 'IBAN copied'))
	} catch {
		showError(t('erechnung', 'Could not copy. Please select the IBAN and copy it by hand.'))
	}
}
</script>

<style scoped lang="scss">
.inhalt {
	display: flex;
	flex-direction: column;
	gap: 20px;

	h3 {
		font-size: 1.05em;
		font-weight: bold;
		margin: 0 0 4px;
	}

	dl {
		margin: 0;
	}

	&__nr {
		font-family: var(--font-face-monospace, monospace);
		font-size: 0.8em;
		font-weight: normal;
		color: var(--color-text-maxcontrast);
	}

	&__parteien {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
		gap: 20px;
	}

	&__spalten {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
		column-gap: 20px;
	}

	&__unten {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
		gap: 20px;
		align-items: start;
	}

	&__leer {
		color: var(--color-text-maxcontrast);
	}

	&__liste {
		margin: 0;
		padding-inline-start: 20px;
		list-style: disc;

		li {
			margin-bottom: 4px;
			overflow-wrap: anywhere;
		}

		a {
			text-decoration: underline;
		}
	}

	&__tabelle {
		overflow-x: auto;

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}

		table {
			width: 100%;
			border-collapse: collapse;
		}

		th,
		td {
			padding: 6px 8px;
			border-bottom: 1px solid var(--color-border);
			text-align: start;
			vertical-align: top;
		}

		th {
			color: var(--color-text-maxcontrast);
			font-weight: normal;
		}

		.zahl {
			text-align: end;
			white-space: nowrap;
		}
	}

	&__klein {
		display: block;
		font-size: 0.9em;
		color: var(--color-text-maxcontrast);
		overflow-wrap: anywhere;
	}

	&__klein-inline {
		color: var(--color-text-maxcontrast);
		margin-inline-start: 4px;
	}

	&__zahlbetrag {
		font-weight: bold;
		border-top: 1px solid var(--color-border-dark);
		margin-top: 4px;
		padding-top: 4px;
	}

	&__konten {
		list-style: none;
		margin: 8px 0 0;
		padding: 0;
	}

	&__konto {
		padding: 8px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		margin-bottom: 8px;

		:deep(dd) {
			display: flex;
			align-items: center;
			gap: 4px;
		}
	}

	&__iban {
		font-family: var(--font-face-monospace, monospace);
		font-size: 1.05em;
		user-select: all;
	}

	&__bemerkung {
		white-space: pre-line;
		overflow-wrap: anywhere;
		margin-bottom: 8px;
	}
}
</style>
