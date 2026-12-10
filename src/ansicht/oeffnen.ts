// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Wird erst beim ersten Öffnen einer Rechnung aus der Dateien-App nachgeladen (eigener Chunk).
import type { RechnungsAntwort } from '../dienste/typen.ts'

import { showError } from '@nextcloud/dialogs'
import { createApp } from 'vue'
import RechnungsDialog from './RechnungsDialog.vue'
import { fehlerAus, holen } from '../dienste/api.ts'
import { fehlerText, keineRechnungText } from '../dienste/fehler.ts'

export interface Oeffnen {
	fileId: number
	/** DAV-Adresse der Datei */
	quelle?: string
	/** Datei ist (noch) nicht als Rechnung erkannt: erst lesen, bei Misserfolg nur eine Meldung zeigen. */
	versuch?: boolean
}

export async function oeffneRechnung(o: Oeffnen): Promise<void> {
	let daten: RechnungsAntwort | null = null
	if (o.versuch) {
		try {
			daten = await holen<RechnungsAntwort>(`/rechnung/${o.fileId}`)
		} catch (e) {
			const f = fehlerAus(e)
			showError(f.code === 'keine_rechnung' ? keineRechnungText(f.grund) : fehlerText(f.code))
			return
		}
	}
	const ziel = document.createElement('div')
	ziel.className = 'erechnung-dialog-wurzel'
	document.body.appendChild(ziel)
	const app = createApp(RechnungsDialog, {
		fileId: o.fileId,
		quelle: o.quelle,
		daten,
		onClose: () => {
			app.unmount()
			ziel.remove()
		},
	})
	app.mount(ziel)
}
