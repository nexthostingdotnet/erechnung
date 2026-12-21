// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Antwortformen der App-API (lib/Controller/*, lib/Modell/Rechnung.php, lib/Db/*::alsListe/alsDetail/alsArray).
// Alle Texte aus Rechnungen sind fremde Eingaben und werden nur als Text ausgegeben (kein v-html).

export interface Anschrift {
	strasse: string | null
	zusatz: string | null
	plz: string | null
	ort: string | null
	region: string | null
	land: string | null
}

export interface Partei {
	name: string | null
	handelsname: string | null
	kennung: string | null
	register: string | null
	ust_id: string | null
	steuernr: string | null
	e_adresse: string | null
	anschrift: Anschrift
	kontakt: { name: string | null, telefon: string | null, email: string | null }
}

export interface Konto {
	iban: string | null
	name: string | null
	bic: string | null
}

export interface Zahlung {
	art_code: string | null
	art_text: string | null
	verwendungszweck: string | null
	konten: Konto[]
	karte: string | null
	mandat: string | null
	glaeubiger_id: string | null
	belastetes_konto: string | null
	bedingungen: string | null
}

export interface ZuAbschlag {
	zuschlag: boolean
	betrag: string | null
	basis: string | null
	prozent: string | null
	grund: string | null
	grund_code: string | null
	steuerkategorie: string | null
	steuersatz: string | null
}

export interface Steuer {
	kategorie: string | null
	satz: string | null
	basis: string | null
	betrag: string | null
	befreiungsgrund: string | null
	befreiungs_code: string | null
}

export interface Summen {
	positionen: string | null
	abschlaege: string | null
	zuschlaege: string | null
	netto: string | null
	steuer: string | null
	steuer_steuerwaehrung: string | null
	brutto: string | null
	vorausbezahlt: string | null
	rundung: string | null
	zahlbetrag: string | null
}

export interface Position {
	id: string | null
	notiz: string | null
	menge: string | null
	einheit: string | null
	netto: string | null
	preis: string | null
	preisbasis: string | null
	name: string | null
	beschreibung: string | null
	artikelnr: string | null
	kaeufer_artikelnr: string | null
	steuerkategorie: string | null
	steuersatz: string | null
	von: string | null
	bis: string | null
	bestellposition: string | null
	art: string | null
	eltern: string | null
}

export interface Anhang {
	nr: number
	id: string | null
	beschreibung: string | null
	url: string | null
	dateiname: string | null
	mime: string | null
	groesse: number
}

export interface Rechnung {
	belegtyp: string | null
	nummer: string | null
	datum: string | null
	faellig: string | null
	waehrung: string | null
	steuerwaehrung: string | null
	kaeufer_referenz: string | null
	bestellnr: string | null
	auftragsnr: string | null
	vertragsnr: string | null
	projekt: string | null
	vorherige_rechnung: string | null
	vorherige_datum: string | null
	prozess: string | null
	kennung: string | null
	bemerkungen: string[]
	leistungsdatum: string | null
	zeitraum_von: string | null
	zeitraum_bis: string | null
	verkaeufer: Partei
	kaeufer: Partei
	zahlungsempfaenger: Partei | null
	steuervertreter: Partei | null
	lieferung: { name: string | null, ort_kennung: string | null, anschrift: Anschrift }
	zahlung: Zahlung
	zuabschlaege: ZuAbschlag[]
	steuern: Steuer[]
	summen: Summen
	positionen: Position[]
	positionen_gekuerzt: boolean
	anhaenge: Anhang[]
}

export interface Erkennung {
	syntax: string
	profil: string
	version: string
	gutschrift: boolean
	kennung: string | null
	format: string
	nur_buchungshilfe: boolean
	eingeschraenkt: boolean
}

/** Auffälligkeit des lokalen Schnellchecks (lib/Pruefung/Schnellcheck.php). */
export interface Auffaelligkeit {
	code: string
	stufe: 'warnung' | 'hinweis'
	feld: string | null
	soll?: string | null
	ist?: string | null
	/** Kennung der Regel aus dem Regelstand (z. B. „BR-DE-15“) */
	regel?: string
	/** regel_fehlt: alle Felder, von denen eines genügt (nur bei mehreren) */
	felder?: string[]
	/** Stichtag bei version_veraltet (angenommen bis) und version_neu (gilt ab) */
	datum?: string | null
}

export interface Meldung {
	id: string
	stufe: 'fehler' | 'warnung' | 'hinweis'
	klasse: 'format' | 'geschaeftsregel'
	ort: string | null
	text: string
}

export interface Regelwerk {
	kennung?: string
	bezeichnung?: string
	version?: string
	validator?: string
	[k: string]: unknown
}

/** Gespeicherter Prüfbericht (lib/Db/Bericht.php::alsArray). */
export interface Bericht {
	id: number
	ergebnis: 'gueltig' | 'gueltig_mit_hinweisen' | 'ungueltig' | string
	szenario: string | null
	regelwerk: {
		regelwerk: Regelwerk | null
		hinweis: string | null
		zaehlung: { format?: number, geschaeftsregel?: number, warnung?: number, hinweis?: number } | null
		geprueft_am: string | null
	} | null
	meldungen: Meldung[]
	xml_sha256: string
	erstellt: number
	/** Bericht passt nicht mehr zum aktuellen Inhalt der Datei (Datei seit der Prüfung verändert) */
	veraltet?: boolean
}

export type BelegStatus = 'neu' | 'geprueft' | 'freigegeben' | 'bezahlt' | 'abgelehnt' | 'dublette' | 'verworfen'

/** Kurzangabe zum Beleg einer Datei (GET /api/v1/rechnung/{fileId} → beleg) */
export interface BelegKurz {
	id: number
	ablage_id: number
	status: BelegStatus
}

/** Text eines Inhaltspakets in mehreren Sprachen (en und de immer da) */
export type MehrsprachigerText = Record<string, string>

/** Regelstand der lokalen Prüfung (Regelstand::info) */
export interface RegelstandInfo {
	quelle: 'paket' | 'eingebaut'
	stand: string
	version: number | null
	zustand: string
	regeln: number
	uebersprungen: number
}

export interface RegelstandFormat {
	familie: string
	version: string
	name: string
	gilt_ab: string | null
	gilt_bis: string | null
	angekuendigt: boolean
	hinweis: MehrsprachigerText | null
	status: 'gilt' | 'veraltet' | 'kuenftig' | 'angekuendigt'
}

export interface RegelstandNeuerung {
	datum: string
	art: 'neu' | 'geaendert' | 'entfallen' | 'angekuendigt' | 'stand'
	betrifft: string
	regeln: string[]
	text: MehrsprachigerText
}

export interface RegelstandFrist {
	land: string
	ab: string
	bis: string | null
	art: 'empfang' | 'ausstellen' | 'uebergang' | 'b2g' | 'info'
	text: MehrsprachigerText
}

/** GET /api/v1/admin/stand → regelstand (Regelstand::uebersicht) */
export interface RegelstandUebersicht extends RegelstandInfo {
	herkunft: string
	regelwerk: Record<string, string>
	formate: RegelstandFormat[]
	neuerungen: RegelstandNeuerung[]
	fristen: RegelstandFrist[]
}

/** GET /api/v1/rechnung/{fileId} und /api/v1/belege/{id}/rechnung */
export interface RechnungsAntwort {
	datei: { id: number, name: string, mime: string, groesse: number, pdf: boolean }
	erkennung: Erkennung
	rechnung: Rechnung | null
	auffaellig: Auffaelligkeit[]
	/** Regelstand, mit dem der Schnellcheck lief (fehlt bei älteren Antworten) */
	regelstand?: RegelstandInfo | null
	xml: string | null
	bericht?: Bericht | null
	pruefen_moeglich?: boolean
	/** Beleg im Eingang zu dieser Datei, nur wenn der Nutzer die Ablage lesen darf */
	beleg?: BelegKurz | null
}

export type PruefErgebnis = 'keine' | 'wartet' | 'ok' | 'hinweise' | 'fehler' | 'unbekannt' | 'dienst_fehler'

/** lib/Db/Beleg.php::alsListe */
export interface BelegListe {
	id: number
	ablage_id: number
	file_id: number
	art: 'erechnung' | 'sonstig'
	format: string | null
	profil: string | null
	quelle: string
	lieferant_id: number | null
	lieferant: string | null
	nummer: string | null
	belegtyp: string | null
	datum: string | null
	faellig: string | null
	waehrung: string | null
	netto: string | null
	brutto: string | null
	zahlbetrag: string | null
	status: BelegStatus
	pruef_ergebnis: PruefErgebnis
	dublette_von: number | null
	dublette_art: string | null
	iban_neu: boolean
	eingegangen_am: number
	exportiert_am: number | null
}

/** lib/Db/Beleg.php::alsDetail */
export interface BelegDetail extends BelegListe {
	ust_id: string | null
	steuer: string | null
	kaeufer_referenz: string | null
	bestellnr: string | null
	iban: string | null
	pruef_zeit: number | null
	schnellcheck: Auffaelligkeit[]
	geprueft_von: string | null
	geprueft_von_name?: string | null
	geprueft_am: number | null
	freigegeben_von: string | null
	freigegeben_von_name?: string | null
	freigegeben_am: number | null
	bezahlt_am: string | null
	bezahlt_notiz: string | null
	abgelehnt_grund: string | null
	sha256: string
}

export interface Moeglich {
	erlaubt: boolean
	grund: string | null
}

export type Aktion = 'pruefen' | 'freigeben' | 'bezahlt' | 'ablehnen' | 'behalten' | 'verwerfen' | 'zurueck'

export interface Verlauf {
	id: number
	uid: string | null
	/** Anzeigename des Nutzers (vom Server); fehlt er, gilt die ID. */
	uid_name?: string | null
	aktion: string
	alt: string | null
	neu: string | null
	notiz: string | null
	zeit: number
}

/** GET /api/v1/belege/{id} */
export interface BelegAntwort {
	beleg: BelegDetail
	ablage: { id: number, name: string, vier_augen: boolean }
	aktionen: Record<Aktion, Moeglich>
	felder_moeglich: boolean
	pruefen_moeglich: boolean
	/** Prüfdienst in den Einstellungen eingeschaltet (unterscheidet „aus“ von „Rolle darf nicht prüfen“) */
	pruefdienst_an: boolean
	original: BelegListe | null
	bericht: Bericht | null
	verlauf: Verlauf[]
}

export type Rolle = 'bearbeiter' | 'freigeber' | 'buchhaltung' | 'leser'

/** GET /api/v1/ablagen */
export interface AblageKurz {
	id: number
	name: string
	vier_augen: boolean
	rechte: Record<string, boolean>
	rollen: Rolle[]
}

export interface AblagenAntwort {
	ablagen: AblageKurz[]
	zaehlung: Record<string, number>
	plus: { eingang: boolean, freigabe: boolean, export: boolean, pruefdienst: boolean }
}

export interface RolleEintrag {
	typ: 'user' | 'group'
	wer: string
	rolle: Rolle
}

/** GET /api/v1/admin/stand → ablagen[] */
export interface AblageVoll {
	id: number
	name: string
	besitzer: string
	eingang_file_id: number
	ablage_file_id: number
	muster: string
	frist_jahre: number
	sperre_aktiv: boolean
	vier_augen: boolean
	auto_pruefung: boolean
	eingang_pfad: string | null
	ablage_pfad: string | null
	rollen: RolleEintrag[]
	belege: number
	exporte: { id: number, uid: string, art: string, von: string | null, bis: string | null, anzahl: number, erstellt: number }[]
}

export interface AdminStand {
	ablagen: AblageVoll[]
	plus: { eingang: boolean, pruefdienst: boolean, sperre: boolean, mail: boolean, inhalte?: boolean }
	plaetze: { genutzt: number, grenze: number | null, ueberschritten: boolean }
	pruefdienst: { an: boolean, test?: boolean, test_freigabe?: boolean, test_je_tag?: number, zustimmung: { uid?: string, name?: string | null, zeit?: number } | null, schluessel_da: boolean, avv_noetig?: boolean, avv_grund?: string | null, avv_laeuft?: boolean }
	muster_standard: string
	scan_laeuft: boolean
	/** false bei delegierten Admins: Ablage löschen, Sperre aufheben und Prüfdienst einschalten gehen dann nicht. */
	echter_admin: boolean
	regelstand?: RegelstandUebersicht
}

export interface Sperre {
	id: number
	file_id: number
	ablage_id: number
	gesperrt_bis: string
	sha256: string
	groesse: number
	gesetzt_am: number
	geprueft_am: number | null
	pruef_stand: 'ok' | 'fehlt' | 'veraendert' | string
	aufgehoben_von: string | null
	aufgehoben_von_name?: string | null
	aufgehoben_am: number | null
	aufgehoben_grund: string | null
	pfad: string | null
}

export interface Postfach {
	id: number
	ablage_id: number
	name: string
	host: string
	port: number
	tls: 'ssl' | 'starttls'
	benutzer: string
	passwort_gesetzt: boolean
	ordner: string
	nach_abruf: 'verschieben' | 'gelesen'
	ziel_ordner: string | null
	eml_ablegen: boolean
	letzter_abruf: number | null
	letzter_fehler: string | null
	fehler_zaehler: number
	aktiv: boolean
	/** Mails, deren Verarbeitung zweimal abbrach und die übersprungen wurden (nur in der Liste) */
	abgebrochen?: number
	/** Mails, die nicht verarbeitet werden konnten (z. B. Speicher voll); sie liegen unberührt im Postfach (nur in der Liste) */
	nicht_verarbeitet?: number
}

export interface Treffer {
	typ: 'user' | 'group'
	wer: string
	name: string
}
