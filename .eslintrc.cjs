// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
module.exports = {
	extends: [
		// Vue 3 mit <script setup lang="ts"> braucht die vue3-Fassung (der Standard '@nextcloud' ist Vue 2)
		'@nextcloud/eslint-config/vue3',
	],
	rules: {
		'jsdoc/require-jsdoc': 'off',
		'jsdoc/require-param': 'off',
		'vue/first-attribute-linebreak': 'off',
		// Rechnungen sind fremde Daten: nie als HTML ausgeben (PLAN-B 5.1)
		'vue/no-v-html': 'error',
	},
	overrides: [
		{
			// Auch im Code kein innerHTML (Tests dürfen das DOM so lesen)
			files: ['src/**/*.ts', 'src/**/*.vue'],
			excludedFiles: ['src/**/*.spec.ts', 'src/**/tests/**'],
			rules: {
				'no-restricted-properties': ['error', { property: 'innerHTML', message: 'Fremde Daten nur als Text ausgeben.' }],
			},
		},
	],
}
