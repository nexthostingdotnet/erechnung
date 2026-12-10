<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eine dezente Zeile „gibt es mit Plus“ mit Link zur Plus-Seite (nur Admins können sie öffnen). Kein Pop-up.
-->
<template>
	<p class="plus-hinweis" data-test="plus-hinweis">
		<span>{{ text || t('erechnung', 'This function is part of Plus.') }}</span>
		<a v-if="admin" :href="plusSeite">{{ t('erechnung', 'Learn more about Plus') }}</a>
		<span v-else>{{ t('erechnung', 'Your administrator can activate Plus.') }}</span>
	</p>
</template>

<script setup lang="ts">
import { getCurrentUser } from '@nextcloud/auth'
import { t } from '../dienste/l10n.ts'
import { generateUrl } from '@nextcloud/router'

defineProps<{
	text?: string
}>()

const admin = getCurrentUser()?.isAdmin === true
const plusSeite = generateUrl('/settings/admin/erechnung')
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
