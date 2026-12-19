// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Vertrag zur Auftragsverarbeitung (AVV Prüfdienst): Vorlage vom Lizenzserver (Markdown mit Platzhaltern {{name}}) in
// Blöcke zerlegen, damit der Dialog sie ohne v-html darstellt, und die Kopie vor dem Abschluss als HTML-Datei bauen.
// Gleiche Regeln wie lib/Pruefung/AvvKopie.php und lizenz-server AvvText: #-Überschriften, Absätze (Zeilenumbruch
// bleibt), nummerierte und Strich-Listen, ---, **fett**.

export interface Teil { text: string, fett: boolean, wert: boolean }
export type Zeile = Teil[]
export type Block =
	| { typ: 'h', stufe: number, zeile: Zeile }
	| { typ: 'hr' }
	| { typ: 'p', zeilen: Zeile[] }
	| { typ: 'ol' | 'ul', punkte: Zeile[] }

export type Werte = Record<string, string>

/** Inline: **fett** und {{platzhalter}} (Wert aus werte; fehlt er, bleibt [platzhalter] sichtbar). */
export function zeile(text: string, werte: Werte): Zeile {
	const aus: Zeile = []
	const teile = text.split(/(\*\*.+?\*\*)/)
	for (const t of teile) {
		if (t === '') {
			continue
		}
		const fett = t.length > 4 && t.startsWith('**') && t.endsWith('**')
		const roh = fett ? t.slice(2, -2) : t
		for (const s of roh.split(/(\{\{[a-z_]{1,40}\}\})/)) {
			if (s === '') {
				continue
			}
			const m = /^\{\{([a-z_]{1,40})\}\}$/.exec(s)
			if (m !== null) {
				const w = werte[m[1]]
				aus.push({ text: w !== undefined && w !== '' ? w : '[' + m[1] + ']', fett, wert: true })
			} else {
				aus.push({ text: s, fett, wert: false })
			}
		}
	}
	return aus
}

export function bloecke(md: string, werte: Werte): Block[] {
	const text = md.replace(/\r\n/g, '\n').replace(/<!--[\s\S]*?-->/g, '').trim()
	const aus: Block[] = []
	for (const block of text.split(/\n\s*\n/)) {
		const zeilen = block.trim().split('\n').map((z) => z.trimEnd()).filter((z) => z !== '')
		if (zeilen.length === 0) {
			continue
		}
		const h = zeilen.length === 1 ? /^(#{1,4})\s+(.*)$/.exec(zeilen[0]) : null
		if (h !== null) {
			aus.push({ typ: 'h', stufe: h[1].length, zeile: zeile(h[2], werte) })
		} else if (zeilen.length === 1 && /^-{3,}$/.test(zeilen[0])) {
			aus.push({ typ: 'hr' })
		} else if (zeilen.every((z) => /^\d+\.\s+/.test(z))) {
			aus.push({ typ: 'ol', punkte: zeilen.map((z) => zeile(z.replace(/^\d+\.\s+/, ''), werte)) })
		} else if (zeilen.every((z) => /^[-*]\s+/.test(z))) {
			aus.push({ typ: 'ul', punkte: zeilen.map((z) => zeile(z.replace(/^[-*]\s+/, ''), werte)) })
		} else {
			aus.push({ typ: 'p', zeilen: zeilen.map((z) => zeile(z, werte)) })
		}
	}
	return aus
}

export function maskieren(s: string): string {
	return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;')
}

function zeileHtml(z: Zeile): string {
	return z.map((t) => t.fett ? '<strong>' + maskieren(t.text) + '</strong>' : maskieren(t.text)).join('')
}

/** Vollständiges HTML-Dokument (Datei zum Herunterladen, auch schon vor dem Abschluss). */
export function kopieHtml(md: string, werte: Werte, sprache: string, fussnote: string): string {
	const titel = sprache === 'de' ? 'Vertrag zur Auftragsverarbeitung – Prüfdienst' : 'Data Processing Agreement – Validation Service'
	let rumpf = ''
	for (const b of bloecke(md, werte)) {
		if (b.typ === 'h') {
			rumpf += `<h${b.stufe}>${zeileHtml(b.zeile)}</h${b.stufe}>\n`
		} else if (b.typ === 'hr') {
			rumpf += '<hr>\n'
		} else if (b.typ === 'p') {
			rumpf += '<p>' + b.zeilen.map(zeileHtml).join('<br>') + '</p>\n'
		} else {
			rumpf += `<${b.typ}>` + b.punkte.map((p) => '<li>' + zeileHtml(p) + '</li>').join('') + `</${b.typ}>\n`
		}
	}
	return '<!DOCTYPE html><html lang="' + (sprache === 'de' ? 'de' : 'en') + '"><head><meta charset="utf-8"><title>' + maskieren(titel) + '</title>'
		+ '<style>body{font-family:sans-serif;max-width:46em;margin:2em auto;line-height:1.5;padding:0 1em}h1{font-size:1.5em}h2{font-size:1.2em;margin-top:1.6em}footer{margin-top:3em;font-size:.85em;color:#555}</style></head><body>'
		+ rumpf + '<footer>' + maskieren(fussnote).replace(/\n/g, '<br>') + '</footer></body></html>'
}

/** Angaben im Dialog → Werte der Platzhalter (gleiche Wörter wie AvvKopie::werte). */
export interface Angaben {
	name: string
	land: string
	email: string
	anschrift: string
	dsb: string
	vertreter: string
	rolle: '' | 'verantwortlicher' | 'auftragsverarbeiter'
	auftraggeber: string
}

export function werteAus(a: Angaben, sprache: string, mehr: { adresse?: string, nachweis_id?: string, zeit?: string } = {}): Werte {
	const rollen: Record<string, Record<string, string>> = {
		de: { verantwortlicher: 'Verantwortlicher', auftragsverarbeiter: 'Auftragsverarbeiter für einen Auftraggeber' },
		en: { verantwortlicher: 'Controller', auftragsverarbeiter: 'Processor on behalf of a client' },
	}
	const oder = (v: string): string => v.trim() !== '' ? v.trim() : '–'
	return {
		verantwortlicher_name: a.name.trim(),
		verantwortlicher_anschrift: oder(a.anschrift),
		verantwortlicher_land: a.land,
		verantwortlicher_email: a.email.trim().toLowerCase(),
		verantwortlicher_dsb: oder(a.dsb),
		verantwortlicher_vertreter: oder(a.vertreter),
		nextcloud_adresse: oder(mehr.adresse ?? ''),
		rolle: rollen[sprache === 'en' ? 'en' : 'de'][a.rolle] ?? '–',
		auftraggeber_name: a.rolle === 'auftragsverarbeiter' ? oder(a.auftraggeber) : '–',
		nachweis_id: mehr.nachweis_id ?? '',
		abschluss_zeit: mehr.zeit ?? '',
	}
}

/** Länder nach ISO 3166-1 alpha-2 (Pflichtfeld „Land“). */
export const LAENDER = ('AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ '
	+ 'CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE '
	+ 'GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP '
	+ 'KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF '
	+ 'NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN '
	+ 'SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA '
	+ 'ZM ZW').split(' ')

/** Ländername in der Sprache der Oberfläche (Intl), sonst der Code. */
export function landName(code: string, sprache: string): string {
	try {
		return new Intl.DisplayNames([sprache], { type: 'region' }).of(code) ?? code
	} catch {
		return code
	}
}

/** Prüfungen wie der Lizenzserver (Avv::angabenPruefen), damit Fehler schon im Dialog auffallen. null = in Ordnung. */
export function angabenFehler(a: Angaben, genehmigung: boolean): keyof Angaben | 'genehmigung' | null {
	const n = a.name.trim()
	if (n.length < 2 || n.length > 200) {
		return 'name'
	}
	if (!LAENDER.includes(a.land)) {
		return 'land'
	}
	const e = a.email.trim()
	if (e.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(e)) {
		return 'email'
	}
	if (a.anschrift.trim().length > 300 || a.anschrift.trim().split('\n').length > 6) {
		return 'anschrift'
	}
	if (a.dsb.trim().length > 300) {
		return 'dsb'
	}
	if (a.vertreter.trim().length > 300) {
		return 'vertreter'
	}
	if (a.rolle !== 'verantwortlicher' && a.rolle !== 'auftragsverarbeiter') {
		return 'rolle'
	}
	if (a.rolle === 'auftragsverarbeiter') {
		const g = a.auftraggeber.trim()
		if (g.length < 2 || g.length > 200) {
			return 'auftraggeber'
		}
		if (!genehmigung) {
			return 'genehmigung'
		}
	}
	return null
}
