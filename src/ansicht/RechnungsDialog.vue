<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Vollbild-Dialog um die Rechnungsansicht (Dateien-App, Nextcloud 34/35).
-->
<template>
	<NcModal size="full"
		:label-id="titelId"
		:set-return-focus="rueckFokus"
		@close="emit('close')">
		<RechnungsAnsicht :file-id="fileId"
			:quelle="quelle"
			:daten="daten"
			:titel-id="titelId"
			@loaded="emit('loaded')"
			@errored="emit('errored', $event)" />
	</NcModal>
</template>

<script setup lang="ts">
import type { RechnungsAntwort } from '../dienste/typen.ts'

import { useId } from 'vue'
import NcModal from '@nextcloud/vue/components/NcModal'
import RechnungsAnsicht from './RechnungsAnsicht.vue'

defineProps<{
	fileId: number
	quelle?: string
	daten?: RechnungsAntwort | null
}>()

const emit = defineEmits<{
	close: []
	loaded: []
	errored: [code: string]
}>()

// Kein Name in der Kopfleiste (lag über dem Logo der Nextcloud-Leiste); die Überschrift der Ansicht benennt den Dialog
const titelId = useId()
// Nach dem Schließen den Fokus dorthin zurück, wo er vor dem Öffnen war (Dateiliste)
const rueckFokus = document.activeElement instanceof HTMLElement ? document.activeElement : undefined
</script>
