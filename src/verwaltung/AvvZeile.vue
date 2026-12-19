<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eine Zeile des AVV-Texts: fett und eingesetzte Werte (hervorgehoben), alles als Text.
-->
<template>
	<template v-for="(teil, i) in zeile" :key="i">
		<strong v-if="teil.fett" :class="{ 'avv-wert': teil.wert }">{{ teil.text }}</strong>
		<mark v-else-if="teil.wert" class="avv-wert">{{ teil.text }}</mark>
		<span v-else>{{ teil.text }}</span>
	</template>
</template>

<script setup lang="ts">
import type { Zeile } from '../dienste/avvText.ts'

defineProps<{ zeile: Zeile }>()
</script>

<style scoped lang="scss">
.avv-wert {
	background-color: var(--color-primary-element-light);
	color: inherit;
	padding: 0 2px;
	border-radius: 2px;
}
</style>
