// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Einstieg für die App-Seite „Eingang“ (PageController::index).
import { createApp } from 'vue'
import App from './App.vue'

const ziel = document.getElementById('erechnung')
if (ziel) {
	createApp(App).mount(ziel)
}
