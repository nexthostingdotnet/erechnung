// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Dateiaktionen in der Dateien-App (Nextcloud 34/35, gratis). Wird von lib/Listener/SkripteLaden.php als Init-Skript
// geladen, damit die DAV-Eigenschaft vor der ersten Abfrage der Dateiliste angemeldet ist. Die Ansicht selbst wird
// erst beim ersten Öffnen nachgeladen. Ab Nextcloud 36 kommt ein Viewer-Handler dazu (Arbeitspaket A5).
import type { ActionContext, ActionContextSingle, INode } from '@nextcloud/files'

import { mdiReceiptTextOutline } from '@mdi/js'
import { DefaultType, registerFileAction } from '@nextcloud/files'
import { registerDavProperty } from '@nextcloud/files/dav'
import { t } from './dienste/l10n.ts'
import { DAV_EIGENSCHAFT, pdfAktiv, standardAktiv, versuchAktiv } from './dateiAktion.ts'

const SYMBOL = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="${mdiReceiptTextOutline}"/></svg>`

registerDavProperty(DAV_EIGENSCHAFT, { nc: 'http://nextcloud.org/ns' })

async function oeffnen(node: INode, versuch: boolean): Promise<null> {
	const { oeffneRechnung } = await import('./ansicht/oeffnen.ts')
	await oeffneRechnung({ fileId: node.fileid ?? 0, quelle: node.source, versuch })
	return null
}

registerFileAction({
	id: 'erechnung-anzeigen',
	displayName: () => t('erechnung', 'Show as e-invoice'),
	iconSvgInline: () => SYMBOL,
	enabled: ({ nodes, view }: ActionContext) => standardAktiv(nodes, view?.id),
	exec: ({ nodes }: ActionContextSingle) => oeffnen(nodes[0], false),
	default: DefaultType.DEFAULT,
	order: -20,
})

registerFileAction({
	id: 'erechnung-anzeigen-pdf',
	displayName: () => t('erechnung', 'Show as e-invoice'),
	iconSvgInline: () => SYMBOL,
	enabled: ({ nodes, view }: ActionContext) => pdfAktiv(nodes, view?.id),
	exec: ({ nodes }: ActionContextSingle) => oeffnen(nodes[0], false),
	order: -20,
})

registerFileAction({
	id: 'erechnung-oeffnen',
	displayName: () => t('erechnung', 'Open as e-invoice'),
	iconSvgInline: () => SYMBOL,
	enabled: ({ nodes, view }: ActionContext) => versuchAktiv(nodes, view?.id),
	exec: ({ nodes }: ActionContextSingle) => oeffnen(nodes[0], true),
	order: 80,
})
