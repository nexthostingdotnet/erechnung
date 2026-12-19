<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Prüfdienst (EN 16931) ein- und ausschalten. Einschalten nur mit Plus „pruefdienst“ und Passwort; wo der Lizenzserver
  - einen Vertrag zur Auftragsverarbeitung verlangt (Test; Plus nur mit Pflicht), nur mit laufendem AVV und bestätigter
  - Adresse (VORSITZ-2), sonst wie bisher mit Zustimmung. Den AVV schließen nur echte Admins (AvvDialog).
-->
<template>
	<NcSettingsSection :name="t('erechnung', 'Check service (EN 16931)')"
		:description="t('erechnung', 'Checks e-invoices against the standard EN 16931 and XRechnung with the official rules. For each check, the invoice XML is sent to the check service of Nexthosting in Germany, checked in memory and deleted right away. Invoice files are not stored.')">
		<p class="pruefdienst__stand" data-test="pruefdienst-stand">
			<strong>{{ istAn ? t('erechnung', 'Switched on') : t('erechnung', 'Switched off') }}</strong>
			<span v-if="istAn && zust?.zeit" class="pruefdienst__dezent">
				{{ t('erechnung', 'Agreed by {user} on {date}', { user: nutzerName(zust.uid, zust.name), date: zeitpunkt(zust.zeit) }) }}
			</span>
		</p>
		<PlusHinweis v-if="imTest" data-test="test-nur-lokal" :text="pruefdienstTestText()" />

		<p v-if="testFreigabe" class="pruefdienst__dezent" data-test="test-freigabe">
			{{ t('erechnung', 'In the free trial: up to {n} checks per day.', { n: testJeTag ?? 20 }) }}
		</p>

		<!-- AVV Prüfdienst (VORSITZ-2): Vertrag mit Text vom Lizenzserver statt Link und Häkchen -->
		<div v-if="avvZeigen" class="pruefdienst__avv" data-test="avv-abschnitt">
			<template v-if="!avvAktiv">
				<p data-test="avv-noetig">
					{{ avvPflicht
						? t('erechnung', 'The check service needs a data processing agreement. To check invoices, their XML is sent to our server.')
						: t('erechnung', 'You can conclude a data processing agreement for the check service.') }}
				</p>
				<p v-if="nachweis?.ende" class="pruefdienst__dezent" data-test="avv-beendet">
					{{ t('erechnung', 'Agreement {id} ended on {date}.', { id: nachweis.nachweis_id ?? '', date: isoZeitpunkt(nachweis.ende) }) }}
				</p>
				<NcButton v-if="echterAdmin"
					:variant="avvPflicht ? 'primary' : 'secondary'"
					:disabled="!plusPruefdienst"
					data-test="avv-oeffnen"
					@click="dialogOffen = true">
					{{ t('erechnung', 'Read and conclude agreement') }}
				</NcButton>
			</template>
			<template v-else>
				<p data-test="avv-laeuft">
					{{ t('erechnung', 'Data processing agreement concluded on {date}, reference number {id}.', { date: isoZeitpunkt(nachweis?.zeit), id: nachweis?.nachweis_id ?? '' }) }}
				</p>
				<NcNoteCard v-if="emailOffen" type="warning" data-test="avv-email-offen">
					{{ t('erechnung', 'We sent a confirmation to {email}. Please open the link in it. The check service starts after the confirmation; without it the agreement ends on {date}.', { email: server?.email_maskiert ?? nachweis?.email ?? '', date: isoZeitpunkt(server?.email_frist_bis) }) }}
				</NcNoteCard>
				<NcNoteCard v-if="server?.mail_fehler" type="error" data-test="avv-mail-fehler">
					{{ t('erechnung', 'The confirmation could not be sent. Please check the email address; to change it, end the agreement and conclude a new one.') }}
				</NcNoteCard>
				<NcNoteCard v-if="neueFassung" type="info" data-test="avv-neu">
					{{ t('erechnung', 'A new version of the agreement has been published. Please read and conclude it.') }}
				</NcNoteCard>
				<div v-if="echterAdmin" class="pruefdienst__knoepfe">
					<NcButton v-if="emailOffen"
						:disabled="laeuft"
						data-test="avv-mail"
						@click="mailErneut">
						{{ t('erechnung', 'Send confirmation again') }}
					</NcButton>
					<NcButton v-if="neueFassung"
						variant="primary"
						data-test="avv-oeffnen"
						@click="dialogOffen = true">
						{{ t('erechnung', 'Read and conclude agreement') }}
					</NcButton>
					<NcButton variant="secondary" data-test="avv-kopie" @click="kopie">
						{{ t('erechnung', 'Download agreement') }}
					</NcButton>
					<NcButton variant="tertiary"
						:disabled="laeuft"
						data-test="avv-ende"
						@click="beenden">
						{{ t('erechnung', 'End agreement') }}
					</NcButton>
				</div>
				<p v-if="gesendet" class="pruefdienst__dezent" data-test="avv-gesendet">
					{{ t('erechnung', 'The confirmation has been sent again.') }}
				</p>
			</template>
			<p v-if="avvPflicht && !echterAdmin" class="pruefdienst__dezent">
				{{ t('erechnung', 'Only administrators can conclude the agreement. Delegated administration is not enough for this.') }}
			</p>
		</div>
		<AvvDialog v-if="echterAdmin" v-model:open="dialogOffen" @abgeschlossen="avvLaden(true)" />

		<template v-if="!istAn">
			<NcCheckboxRadioSwitch v-if="!avvPflicht && !avvAktiv"
				v-model="zugestimmt"
				:disabled="!plusPruefdienst || imTest || !echterAdmin"
				data-test="zustimmung">
				{{ t('erechnung', 'I agree that invoice XML files are sent to the check service for checking (data processing on behalf, Art. 28 GDPR).') }}
			</NcCheckboxRadioSwitch>
			<NcButton variant="primary"
				:disabled="!plusPruefdienst || imTest || !echterAdmin || !einschaltbar || laeuft"
				data-test="pruefdienst-an"
				@click="einschalten">
				{{ t('erechnung', 'Switch on') }}
			</NcButton>
			<PlusHinweis v-if="!plusPruefdienst && !imTest" :text="t('erechnung', 'The check service is part of Plus.')" />
			<p v-if="plusPruefdienst && !imTest && !echterAdmin" class="pruefdienst__dezent" data-test="nur-admin">
				{{ t('erechnung', 'Only administrators can switch on the check service. Delegated administration is not enough for this.') }}
			</p>
		</template>
		<NcButton v-else
			:disabled="laeuft"
			data-test="pruefdienst-aus"
			@click="ausschalten">
			{{ t('erechnung', 'Switch off') }}
		</NcButton>

		<div class="pruefdienst__test">
			<NcButton variant="secondary"
				:disabled="testet"
				data-test="verbindung-testen"
				@click="testen">
				<template v-if="testet" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ t('erechnung', 'Test connection') }}
			</NcButton>
			<div v-if="dienstStand" class="pruefdienst__ergebnis" data-test="verbindung-ok">
				<NcNoteCard type="success">
					{{ t('erechnung', 'The check service is reachable.') }}
				</NcNoteCard>
				<ul>
					<li v-if="dienstStand.validator">
						{{ t('erechnung', 'Validator: {name} {version}', { name: dienstStand.validator.name ?? '', version: dienstStand.validator.version ?? '' }) }}
					</li>
					<li v-for="(r, k) in dienstStand.regelwerke ?? {}" :key="k">
						{{ r.bezeichnung ?? k }} ({{ r.version ?? '' }})
					</li>
					<li v-if="dienstStand.stand">
						{{ t('erechnung', 'Rules as of {date}', { date: datum(dienstStand.stand) }) }}
					</li>
				</ul>
				<p v-if="(dienstStand.nicht_enthalten ?? []).length > 0" class="pruefdienst__dezent">
					{{ t('erechnung', 'Not included: {list}', { list: (dienstStand.nicht_enthalten ?? []).join(', ') }) }}
				</p>
			</div>
		</div>

		<NcNoteCard v-if="fehler" type="error" data-test="pruefdienst-fehler">
			{{ fehlerText(fehler) }}
		</NcNoteCard>
	</NcSettingsSection>
</template>

<script setup lang="ts">
import { t } from '../dienste/l10n.ts'
import { computed, onMounted, ref, watch } from 'vue'
import { showConfirmation } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import PlusHinweis from '../teile/PlusHinweis.vue'
import AvvDialog from './AvvDialog.vue'
import { fehlerAus, herunterladen, holen, senden, sendenMitPasswort } from '../dienste/api.ts'
import { fehlerText } from '../dienste/fehler.ts'
import { pruefdienstTestText } from '../dienste/pruefdienstTest.ts'
import { datum, isoZeitpunkt, zeitpunkt } from '../dienste/format.ts'
import { nutzerName } from '../dienste/texte.ts'

interface DienstStand {
	validator?: { name?: string, version?: string }
	regelwerke?: Record<string, { bezeichnung?: string, version?: string }>
	nicht_enthalten?: string[]
	stand?: string
}

const props = defineProps<{
	an: boolean
	zustimmung: { uid?: string, name?: string | null, zeit?: number } | null
	plusPruefdienst: boolean
	echterAdmin: boolean
	/** Kostenloser Test ohne Freigabe des Lizenzservers: kein externer Prüfdienst (Recht), nur lokale Prüfung. */
	imTest?: boolean
	/** Test mit Freigabe des Lizenzservers (J1): Einschalten nach AVV-Zustimmung, testJeTag Prüfungen am Tag. */
	testFreigabe?: boolean
	testJeTag?: number
	/** AVV Prüfdienst: Vertrag nötig (Test; Plus mit Pflicht), Grund ohne Vertrag (avv_fehlt/avv_email_offen), Vertrag läuft. */
	avvNoetig?: boolean
	avvGrund?: string | null
	avvLaeuft?: boolean
}>()

const emit = defineEmits<{
	geaendert: []
}>()

const istAn = ref(props.an)
const zust = ref(props.zustimmung)
const zugestimmt = ref(false)
const laeuft = ref(false)
const testet = ref(false)
const fehler = ref<string | null>(null)
const dienstStand = ref<DienstStand | null>(null)

watch(() => [props.an, props.zustimmung], () => {
	istAn.value = props.an
	zust.value = props.zustimmung
})

async function einschalten(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	try {
		const a = await sendenMitPasswort<{ an: boolean, zustimmung: { uid?: string, name?: string | null, zeit?: number } | null }>('/admin/pruefdienst/an', { zustimmung: zugestimmt.value })
		istAn.value = a.an
		zust.value = a.zustimmung
		zugestimmt.value = false
		emit('geaendert')
	} catch (e) {
		const f = fehlerAus(e)
		fehler.value = f.code === 'abgebrochen' ? null : f.code
	} finally {
		laeuft.value = false
	}
}

interface AvvNachweis { nachweis_id?: string, zeit?: string, fassung?: string, email?: string, ende?: string | null }
interface AvvServer { email_bestaetigt?: boolean, email_maskiert?: string | null, email_frist_bis?: string | null, mail_fehler?: boolean, aktuelle_fassung?: string | null, pflicht?: boolean }
interface AvvAntwort { nachweis: AvvNachweis | null, laeuft: boolean, grund: string | null, server: AvvServer | null, pruefdienst_an: boolean, dienst_aus?: boolean, gesendet?: boolean }

const dialogOffen = ref(false)
const nachweis = ref<AvvNachweis | null>(null)
const server = ref<AvvServer | null>(null)
const avvLaeuftJetzt = ref(props.avvLaeuft === true)
const avvGrundJetzt = ref<string | null>(props.avvGrund ?? null)
const gesendet = ref(false)

const avvPflicht = computed(() => props.avvNoetig === true || server.value?.pflicht === true)
const avvAktiv = computed(() => avvLaeuftJetzt.value)
/** AVV-Bereich: wo er nötig ist, wo einer läuft, und für Plus (freiwillig, ANFORDERUNGEN Freigabe 4) */
const avvZeigen = computed(() => !props.imTest && (avvPflicht.value || avvAktiv.value || props.plusPruefdienst || nachweis.value !== null))
const emailOffen = computed(() => avvAktiv.value && avvGrundJetzt.value === 'avv_email_offen')
const neueFassung = computed(() => avvAktiv.value && !!server.value?.aktuelle_fassung && !!nachweis.value?.fassung && server.value.aktuelle_fassung !== nachweis.value.fassung)
/** Einschalten: mit Pflicht nur mit gültigem Vertrag; ohne Pflicht mit Vertrag oder Zustimmung (Häkchen). */
const einschaltbar = computed(() => avvPflicht.value ? avvAktiv.value && avvGrundJetzt.value === null : avvAktiv.value || zugestimmt.value)

watch(() => [props.avvLaeuft, props.avvGrund], () => {
	avvLaeuftJetzt.value = props.avvLaeuft === true
	avvGrundJetzt.value = props.avvGrund ?? null
})

function avvUebernehmen(a: AvvAntwort): void {
	nachweis.value = a.nachweis
	server.value = a.server
	avvLaeuftJetzt.value = a.laeuft
	avvGrundJetzt.value = a.grund
	istAn.value = a.pruefdienst_an
}

/** Stand beim Lizenzserver holen (nur echte Admins; die Route ist für delegierte Admins gesperrt). */
async function avvLaden(geaendert = false): Promise<void> {
	if (!props.echterAdmin || props.imTest) {
		return
	}
	try {
		const a = await holen<AvvAntwort>('/admin/avv/stand')
		avvUebernehmen(a)
		if (geaendert || a.dienst_aus === true) {
			emit('geaendert')
		}
	} catch (e) {
		fehler.value = fehlerAus(e).code
	}
}

async function mailErneut(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	gesendet.value = false
	try {
		const a = await senden<AvvAntwort>('/admin/avv/mail')
		avvUebernehmen(a)
		gesendet.value = a.gesendet === true
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laeuft.value = false
	}
}

async function kopie(): Promise<void> {
	fehler.value = null
	try {
		await herunterladen('/admin/avv/kopie', {}, 'AVV-Pruefdienst-' + (nachweis.value?.nachweis_id ?? '') + '.html')
	} catch (e) {
		fehler.value = fehlerAus(e).code
	}
}

async function beenden(): Promise<void> {
	fehler.value = null
	const ja = await showConfirmation({
		name: t('erechnung', 'End agreement?'),
		text: t('erechnung', 'The check service is switched off right away and no more invoices are sent. You receive a confirmation by email. The copy of the agreement stays available here.'),
		labelConfirm: t('erechnung', 'End agreement'),
		labelReject: t('erechnung', 'Cancel'),
		severity: 'warning',
	}).catch(() => false)
	if (!ja) {
		return
	}
	laeuft.value = true
	try {
		avvUebernehmen(await sendenMitPasswort<AvvAntwort>('/admin/avv/ende'))
		emit('geaendert')
	} catch (e) {
		const f = fehlerAus(e)
		fehler.value = f.code === 'abgebrochen' ? null : f.code
	} finally {
		laeuft.value = false
	}
}

onMounted(() => {
	if (props.avvNoetig === true || props.avvLaeuft === true || props.plusPruefdienst) {
		avvLaden()
	}
})

async function ausschalten(): Promise<void> {
	laeuft.value = true
	fehler.value = null
	try {
		const a = await senden<{ an: boolean, zustimmung: { uid?: string, name?: string | null, zeit?: number } | null }>('/admin/pruefdienst/aus')
		istAn.value = a.an
		zust.value = a.zustimmung
		emit('geaendert')
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		laeuft.value = false
	}
}

async function testen(): Promise<void> {
	testet.value = true
	fehler.value = null
	dienstStand.value = null
	try {
		dienstStand.value = (await holen<{ stand: DienstStand }>('/admin/pruefdienst/stand')).stand
	} catch (e) {
		fehler.value = fehlerAus(e).code
	} finally {
		testet.value = false
	}
}
</script>

<style scoped lang="scss">
.pruefdienst {
	&__stand {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 12px;
		margin-bottom: 8px;
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__avv {
		display: flex;
		flex-direction: column;
		gap: 8px;
		margin-bottom: 12px;
	}

	&__knoepfe {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}

	&__test {
		margin-top: 16px;
	}

	&__ergebnis ul {
		margin: 4px 0 0 20px;
		list-style: disc;
	}
}
</style>
