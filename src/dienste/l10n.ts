// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// t()/n() für Text-Ausgaben in Vue. @nextcloud/l10n maskiert Platzhalter-Werte standardmäßig als HTML (für v-html);
// Vue maskiert Text aber selbst, sonst stünde aus „Müller & Söhne“ ein „Müller &amp; Söhne“ auf dem Bildschirm.
// Diese App gibt nie HTML aus (vue/no-v-html), daher hier ohne zweites Maskieren. Aufrufe bleiben t('erechnung', '…'),
// damit ops/l10n.mjs sie sammelt.
import { n as nextcloudN, t as nextcloudT } from '@nextcloud/l10n'

type Werte = Record<string, string | number>

const ALS_TEXT = { escape: false, sanitize: false }

export function t(app: string, text: string, werte?: Werte, anzahl?: number): string {
	return nextcloudT(app, text, werte, anzahl, ALS_TEXT)
}

export function n(app: string, einzahl: string, mehrzahl: string, anzahl: number, werte?: Werte): string {
	return nextcloudN(app, einzahl, mehrzahl, anzahl, werte, ALS_TEXT)
}
