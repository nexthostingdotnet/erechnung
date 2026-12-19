<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eine dezente Zeile „gibt es mit Plus“, dahinter das Testangebot bzw. der Link zur Plus-Seite (PlusTestZeile,
  - Beschluss Reichweite 19.12., 1.4). Kein Pop-up.
-->
<template>
	<p class="plus-hinweis" data-test="plus-hinweis">
		<span>{{ text || t('erechnung', 'This function is part of Plus.') }}</span>
		<PlusTestZeile :ohne-test="ohneTest" />
	</p>
</template>

<script setup lang="ts">
import { t } from '../dienste/l10n.ts'
import PlusTestZeile from '../lizenz/PlusTestZeile.vue'

defineProps<{
	text?: string
	/** Im kostenlosen Test nicht enthalten (Prüfdienst ohne Freigabe des Lizenzservers) */
	ohneTest?: boolean
}>()
</script>

<style scoped lang="scss">
.plus-hinweis {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 8px;
	color: var(--color-text-maxcontrast);
	margin: 4px 0;

	a {
		color: var(--color-main-text);
		text-decoration: underline;
	}
}
</style>
