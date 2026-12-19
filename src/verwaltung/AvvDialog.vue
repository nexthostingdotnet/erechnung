<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Vertrag zur Auftragsverarbeitung für den Prüfdienst abschließen (AVV, VORSITZ-2; § 2 Abs. 1 des Vertrags):
  - 1. Text lesen (de/en, deutsch maßgeblich) und auf Wunsch herunterladen, 2. Angaben eintragen, 3. Übersicht mit
  - „Angaben ändern“ und Hinweisen (§ 312i Abs. 1 Nr. 1–3 BGB, Art. 246c EGBGB), Erklärungen, Knopf „Vertrag verbindlich
  - abschließen“ und Nextcloud-Passwort. Text ohne v-html (dienste/avvText.ts). Nur echte Admins öffnen den Dialog.
-->
<template>
	<NcDialog :open="open"
		:name="t('erechnung', 'Data processing agreement for the check service')"
		size="large"
		@update:open="emit('update:open', $event)">
		<div class="avv" data-test="avv-dialog">
			<p v-if="laedt" class="avv__laden">
				<NcLoadingIcon :size="20" /> {{ t('erechnung', 'Loading the agreement …') }}
			</p>
			<template v-else-if="vorlage">
				<template v-if="schritt === 'angaben'">
					<div class="avv__kopf">
						<span>{{ t('erechnung', 'Version {version} of {date}', { version: vorlage.fassung, date: vorlage.datum }) }}</span>
						<span class="avv__sprachen">
							<NcButton v-for="s in SPRACHEN"
								:key="s"
								:variant="sprache === s ? 'primary' : 'tertiary'"
								:data-test="'avv-sprache-' + s"
								@click="spracheWaehlen(s)">
								{{ s === 'de' ? 'Deutsch' : 'English' }}
							</NcButton>
						</span>
					</div>
					<p class="avv__dezent" data-test="avv-massgeblich">
						{{ t('erechnung', 'The agreement is available in German and English. The German version is binding.') }}
					</p>
					<div class="avv__text" tabindex="0" data-test="avv-text">
						<template v-for="(b, i) in bloeckeJetzt" :key="i">
							<hr v-if="b.typ === 'hr'">
							<component :is="'h' + Math.min(b.stufe + 2, 6)" v-else-if="b.typ === 'h'">
								<AvvZeile :zeile="b.zeile" />
							</component>
							<p v-else-if="b.typ === 'p'">
								<template v-for="(z, j) in b.zeilen" :key="j">
									<br v-if="j > 0"><AvvZeile :zeile="z" />
								</template>
							</p>
							<component :is="b.typ" v-else>
								<li v-for="(p, j) in b.punkte" :key="j">
									<AvvZeile :zeile="p" />
								</li>
							</component>
						</template>
					</div>
					<NcButton variant="secondary" data-test="avv-herunterladen" @click="herunterladenVorher">
						{{ t('erechnung', 'Download as file') }}
					</NcButton>

					<h3>{{ t('erechnung', 'Details of the controller') }}</h3>
					<div class="avv__felder">
						<NcTextField v-model="a.name"
							:label="t('erechnung', 'Name or company of the controller')"
							maxlength="200"
							:error="feld === 'name'"
							data-test="avv-name"
							required />
						<label class="avv__auswahl">
							<span>{{ t('erechnung', 'Country') }}</span>
							<select v-model="a.land" data-test="avv-land" required>
								<option value="">{{ t('erechnung', 'Please choose') }}</option>
								<option v-for="l in laender" :key="l.code" :value="l.code">{{ l.name }}</option>
							</select>
						</label>
						<NcTextField v-model="a.email"
							type="email"
							:label="t('erechnung', 'Email for data protection notices')"
							:helper-text="t('erechnung', 'We send the confirmation link and the agreement to this address.')"
							maxlength="254"
							:error="feld === 'email'"
							data-test="avv-email"
							required />
						<NcTextArea v-model="a.anschrift"
							:label="t('erechnung', 'Postal address (optional)')"
							maxlength="300"
							rows="3"
							:error="feld === 'anschrift'" />
						<NcTextField v-model="a.dsb"
							:label="t('erechnung', 'Data protection officer, name and email (optional)')"
							maxlength="300"
							:error="feld === 'dsb'" />
						<NcTextField v-model="a.vertreter"
							:label="t('erechnung', 'Representative in the EU (optional, for controllers outside the EU)')"
							maxlength="300"
							:error="feld === 'vertreter'" />
						<fieldset class="avv__gruppe">
							<legend>{{ t('erechnung', 'Role') }}</legend>
							<NcCheckboxRadioSwitch v-model="a.rolle"
								value="verantwortlicher"
								type="radio"
								name="avv-rolle"
								data-test="avv-rolle-verantwortlicher">
								{{ t('erechnung', 'We are the controller for the invoices checked.') }}
							</NcCheckboxRadioSwitch>
							<NcCheckboxRadioSwitch v-model="a.rolle"
								value="auftragsverarbeiter"
								type="radio"
								name="avv-rolle"
								data-test="avv-rolle-auftragsverarbeiter">
								{{ t('erechnung', 'We process the invoices on behalf of a client (we are a processor ourselves).') }}
							</NcCheckboxRadioSwitch>
						</fieldset>
						<template v-if="a.rolle === 'auftragsverarbeiter'">
							<NcTextField v-model="a.auftraggeber"
								:label="t('erechnung', 'Name of your client')"
								maxlength="200"
								:error="feld === 'auftraggeber'"
								data-test="avv-auftraggeber"
								required />
							<NcCheckboxRadioSwitch v-model="genehmigung" data-test="avv-genehmigung">
								{{ t('erechnung', 'Our client has approved Nexthosting as a further processor.') }}
							</NcCheckboxRadioSwitch>
						</template>
						<p class="avv__dezent">
							{{ t('erechnung', 'Nextcloud: {address}', { address: vorlage.adresse || '–' }) }}
						</p>
					</div>
				</template>

				<template v-else>
					<h3>{{ t('erechnung', 'Overview before concluding') }}</h3>
					<dl class="avv__uebersicht" data-test="avv-uebersicht">
						<dt>{{ t('erechnung', 'Controller') }}</dt><dd>{{ a.name }}</dd>
						<dt>{{ t('erechnung', 'Country') }}</dt><dd>{{ landName(a.land, uiSprache) }}</dd>
						<dt>{{ t('erechnung', 'Email') }}</dt><dd>{{ a.email.trim().toLowerCase() }}</dd>
						<dt>{{ t('erechnung', 'Postal address') }}</dt>
						<dd>
							<span v-for="(z, i) in (a.anschrift.trim() || '–').split('\n')" :key="i" class="avv__zeile">{{ z }}</span>
						</dd>
						<dt>{{ t('erechnung', 'Data protection officer') }}</dt><dd>{{ a.dsb.trim() || '–' }}</dd>
						<dt>{{ t('erechnung', 'Representative in the EU') }}</dt><dd>{{ a.vertreter.trim() || '–' }}</dd>
						<dt>{{ t('erechnung', 'Role') }}</dt>
						<dd>{{ a.rolle === 'auftragsverarbeiter' ? t('erechnung', 'Processor on behalf of {client}', { client: a.auftraggeber.trim() }) : t('erechnung', 'Controller') }}</dd>
						<dt>{{ t('erechnung', 'Agreement') }}</dt>
						<dd>{{ t('erechnung', 'Version {version}, {language}', { version: vorlage.fassung, language: sprache === 'de' ? 'Deutsch' : 'English' }) }}</dd>
						<dt>Nextcloud</dt><dd>{{ vorlage.adresse || '–' }}</dd>
					</dl>
					<NcButton variant="tertiary" data-test="avv-aendern" @click="schritt = 'angaben'">
						{{ t('erechnung', 'Change details') }}
					</NcButton>
					<NcNoteCard type="info" data-test="avv-hinweise">
						<ol class="avv__schritte">
							<li>{{ t('erechnung', 'Steps: read the agreement (download it if you like), enter the details, check this overview, confirm the two declarations, click the button and confirm with your Nextcloud password.') }}</li>
							<li>{{ t('erechnung', 'Until you click the button you can correct every entry with “Change details”. Nothing is sent before that.') }}</li>
							<li>{{ t('erechnung', 'Nexthosting stores the agreement with your details and sends it to the email address above. You can download it here at any time.') }}</li>
							<li>{{ t('erechnung', 'The agreement is available in German and English. The German version is binding.') }}</li>
							<li>{{ t('erechnung', 'The check service only starts after you have confirmed your email address with the link in the email.') }}</li>
						</ol>
					</NcNoteCard>
					<NcCheckboxRadioSwitch v-model="gelesen" data-test="avv-gelesen">
						{{ t('erechnung', 'I have read the agreement and conclude it on behalf of the controller named above.') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch v-model="beruflich" data-test="avv-beruflich">
						{{ t('erechnung', 'I am authorised to represent the controller. The check service is used for professional or business purposes, not purely private ones.') }}
					</NcCheckboxRadioSwitch>
				</template>
			</template>
			<!-- E2E 19.12.: steht unter dem Formular; bei einem Fehler in den sichtbaren Bereich holen -->
			<div ref="fehlerKarte" role="alert">
				<NcNoteCard v-if="fehler" type="error" data-test="avv-fehler">
					{{ fehler }}
				</NcNoteCard>
			</div>
		</div>
		<template #actions>
			<NcButton type="button" @click="emit('update:open', false)">
				{{ t('erechnung', 'Cancel') }}
			</NcButton>
			<NcButton v-if="schritt === 'angaben'"
				variant="primary"
				:disabled="!vorlage"
				data-test="avv-weiter"
				@click="weiter">
				{{ t('erechnung', 'Continue to overview') }}
			</NcButton>
			<NcButton v-else
				variant="primary"
				:disabled="!gelesen || !beruflich || laeuft"
				data-test="avv-abschliessen"
				@click="abschliessen">
				{{ t('erechnung', 'Conclude agreement (binding)') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { getLanguage } from '@nextcloud/l10n'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AvvZeile from './AvvZeile.vue'
import { t } from '../dienste/l10n.ts'
import { fehlerAus, holen, sendenMitPasswort, speichern } from '../dienste/api.ts'
import { avvFehlerText, avvFeldText } from '../dienste/fehler.ts'
import { type Angaben, angabenFehler, bloecke, kopieHtml, LAENDER, landName, werteAus } from '../dienste/avvText.ts'

interface Vorlage { fassung: string, datum: string, sprache: string, sha256: string, text: string, adresse: string }

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{
	'update:open': [boolean]
	abgeschlossen: []
}>()

const SPRACHEN = ['de', 'en'] as const
const uiSprache = getLanguage()
const sprache = ref<'de' | 'en'>(uiSprache.startsWith('de') ? 'de' : 'en')
const texte = reactive<Record<string, Vorlage>>({})
const laedt = ref(false)
const laeuft = ref(false)
const fehler = ref<string | null>(null)
const fehlerKarte = ref<HTMLElement | null>(null)
watch(fehler, async (f) => {
	if (f !== null) {
		await nextTick()
		fehlerKarte.value?.scrollIntoView?.({ block: 'nearest' })
	}
})
const feld = ref<string | null>(null)
const schritt = ref<'angaben' | 'uebersicht'>('angaben')
const a = reactive<Angaben>({ name: '', land: '', email: '', anschrift: '', dsb: '', vertreter: '', rolle: '', auftraggeber: '' })
const genehmigung = ref(false)
const gelesen = ref(false)
const beruflich = ref(false)

const vorlage = computed<Vorlage | null>(() => texte[sprache.value] ?? null)
const bloeckeJetzt = computed(() => vorlage.value === null ? [] : bloecke(vorlage.value.text, werteAus(a, sprache.value, { adresse: vorlage.value.adresse })))
const laender = computed(() => LAENDER.map((code) => ({ code, name: landName(code, uiSprache) })).sort((x, y) => x.name.localeCompare(y.name)))

async function laden(s: 'de' | 'en'): Promise<void> {
	if (texte[s] !== undefined) {
		return
	}
	laedt.value = true
	fehler.value = null
	try {
		texte[s] = await holen<Vorlage>('/admin/avv/text', { sprache: s })
	} catch (e) {
		fehler.value = avvFehlerText(fehlerAus(e).code)
	} finally {
		laedt.value = false
	}
}

function spracheWaehlen(s: 'de' | 'en'): void {
	sprache.value = s
	laden(s)
}

watch(() => props.open, (o) => {
	if (o) {
		schritt.value = 'angaben'
		gelesen.value = false
		beruflich.value = false
		laden(sprache.value)
	}
}, { immediate: true })

function herunterladenVorher(): void {
	if (vorlage.value === null) {
		return
	}
	const fuss = (sprache.value === 'de' ? 'Fassung ' : 'Version ') + vorlage.value.fassung + ' · SHA-256 ' + vorlage.value.sha256
		+ '\n' + (sprache.value === 'de' ? 'Noch nicht abgeschlossen.' : 'Not yet concluded.')
	const html = kopieHtml(vorlage.value.text, werteAus(a, sprache.value, { adresse: vorlage.value.adresse }), sprache.value, fuss)
	speichern(new Blob([html], { type: 'text/html;charset=utf-8' }), 'AVV-Pruefdienst-' + vorlage.value.fassung + '-' + sprache.value + '.html')
}

function weiter(): void {
	feld.value = angabenFehler(a, genehmigung.value)
	fehler.value = feld.value === null ? null : avvFeldText(feld.value)
	if (feld.value === null) {
		schritt.value = 'uebersicht'
	}
}

async function abschliessen(): Promise<void> {
	if (vorlage.value === null) {
		return
	}
	laeuft.value = true
	fehler.value = null
	try {
		await sendenMitPasswort('/admin/avv/abschluss', {
			fassung: vorlage.value.fassung,
			sprache: sprache.value,
			sha256: vorlage.value.sha256,
			name: a.name.trim(),
			land: a.land,
			email: a.email.trim(),
			anschrift: a.anschrift.trim(),
			dsb: a.dsb.trim(),
			vertreter: a.vertreter.trim(),
			rolle: a.rolle,
			auftraggeber: a.rolle === 'auftragsverarbeiter' ? a.auftraggeber.trim() : '',
			genehmigung: a.rolle === 'auftragsverarbeiter' && genehmigung.value,
			gelesen: gelesen.value,
			vertretung_beruflich: beruflich.value,
		})
		emit('abgeschlossen')
		emit('update:open', false)
	} catch (e) {
		const f = fehlerAus(e)
		if (f.code === 'abgebrochen') {
			return
		}
		if (f.code === 'avv_fassung_alt') {
			// neue Fassung: Text neu laden, Admin liest und bestätigt erneut
			delete texte.de
			delete texte.en
			schritt.value = 'angaben'
			laden(sprache.value)
		}
		fehler.value = avvFehlerText(f.code)
	} finally {
		laeuft.value = false
	}
}
</script>

<style scoped lang="scss">
.avv {
	display: flex;
	flex-direction: column;
	gap: 12px;

	&__kopf {
		display: flex;
		flex-wrap: wrap;
		justify-content: space-between;
		align-items: center;
		gap: 8px;
	}

	&__sprachen {
		display: flex;
		gap: 4px;
	}

	&__dezent {
		color: var(--color-text-maxcontrast);
	}

	&__text {
		max-height: 45vh;
		overflow-y: auto;
		padding: 8px 16px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		line-height: 1.5;

		:deep(h3), :deep(h4) {
			margin-top: 1em;
		}

		:deep(ol) {
			list-style: decimal;
			padding-inline-start: 1.5em;
		}

		:deep(ul) {
			list-style: disc;
			padding-inline-start: 1.5em;
		}
	}

	&__felder {
		display: flex;
		flex-direction: column;
		gap: 8px;
	}

	&__auswahl {
		display: flex;
		flex-direction: column;
		gap: 2px;

		select {
			width: 100%;
		}
	}

	&__gruppe {
		border: 0;
		padding: 0;

		legend {
			font-weight: bold;
		}
	}

	&__uebersicht {
		display: grid;
		grid-template-columns: max-content 1fr;
		gap: 4px 16px;

		dt {
			color: var(--color-text-maxcontrast);
		}
	}

	&__zeile {
		display: block;
	}

	&__schritte {
		list-style: decimal;
		padding-inline-start: 1.5em;
	}
}
</style>
