// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Ein verständlicher Satz je Fehlercode der App-API. Codes: lib/Controller/*, lib/Pruefung/DienstClient.php,
// lib/Pruefung/BerichtService.php, docs/SCHNITTSTELLE-pruefdienst.md.
import { t } from './l10n.ts'
import { pruefdienstTestText } from './pruefdienstTest.ts'

/** Fehler der Normprüfung (POST …/rechnung/{fileId}/pruefen und …/belege/{id}/pruefen). */
export function pruefFehlerText(code: string): string {
	switch (code) {
	case 'plus_noetig':
		return t('erechnung', 'Checking against EN 16931 is part of Plus.')
	case 'keine_pruefung':
		return t('erechnung', 'Your Nextcloud has not checked its license for more than 48 hours. The check is being repeated now; please try again in a few minutes.')
	case 'dienst_aus':
		return t('erechnung', 'The check service is switched off. An administrator can switch it on in the settings.')
	case 'test_ohne_pruefdienst':
		return pruefdienstTestText()
	case 'avv_fehlt':
	case 'avv_email_offen':
		return avvFehlerText(code)
	case 'nicht_berechtigt':
		return t('erechnung', 'The license does not allow the check service at the moment. An administrator can look at the Plus page in the settings.')
	case 'rolle':
		return t('erechnung', 'Your role in this inbox does not allow this action.')
	case 'schluessel_fehlt':
		return t('erechnung', 'No license key is stored.')
	case 'kein_xml':
		return t('erechnung', 'This file contains no readable invoice data.')
	case 'keine_rechnung':
		return t('erechnung', 'This file is not an e-invoice in a supported format.')
	case 'format_unbekannt':
		return t('erechnung', 'This invoice format cannot be checked yet.')
	case 'zu_gross':
		return t('erechnung', 'The file is too large for the check.')
	case 'grenze_minute':
		return t('erechnung', 'Too many checks in a short time. Please try again in a minute.')
	case 'grenze_tag':
		return t('erechnung', 'The daily quota of checks is used up. It starts again at midnight.')
	case 'ausgelastet':
		return t('erechnung', 'The check service is busy. Please try again in a few seconds.')
	case 'zeitlimit':
		return t('erechnung', 'The check took too long. Please try again later.')
	case 'signatur':
	case 'bericht_passt_nicht':
		return t('erechnung', 'The check result could not be verified and was discarded. Please try again later.')
	case 'nicht_gefunden':
		return t('erechnung', 'The file was not found or you no longer have access to it.')
	case 'nicht_erreichbar':
	case 'lizenzserver':
	case 'validator':
	default:
		return t('erechnung', 'The check service is not available right now. Please try again later.')
	}
}

/** Grund, warum eine Datei nicht als Rechnung gelesen werden konnte (KeineRechnung::grund). */
export function keineRechnungText(grund: string | null | undefined): string {
	const g = grund ?? ''
	if (g === 'pdf_ohne_xml') {
		return t('erechnung', 'This PDF contains no embedded e-invoice.')
	}
	if (g.startsWith('pdf_')) {
		return t('erechnung', 'This PDF could not be read.')
	}
	if (g.startsWith('xml_')) {
		return t('erechnung', 'This XML file could not be read safely.')
	}
	return t('erechnung', 'This file is not an e-invoice in a supported format.')
}

/** Allgemeine Fehler (Eingang, Status, Verwaltung). */
export function fehlerText(code: string): string {
	switch (code) {
	case 'avv_fehlt':
	case 'avv_email_offen':
	case 'zustimmung':
		return avvFehlerText(code)
	case 'plus_noetig':
		return t('erechnung', 'This function is part of Plus.')
	case 'nicht_gefunden':
		return t('erechnung', 'Not found, or you no longer have access.')
	case 'keine_rechnung':
		return t('erechnung', 'This file is not an e-invoice in a supported format.')
	case 'zu_gross':
		return t('erechnung', 'The file is too large (at most 50 MB).')
	case 'zu_viele':
		return t('erechnung', 'Too many invoices for one export (at most 5,000). Please choose a shorter period.')
	case 'zu_gross_server':
		return t('erechnung', 'The file is larger than this server accepts. An administrator can raise the PHP limits upload_max_filesize and post_max_size.')
	case 'rolle':
	case 'verboten':
		return t('erechnung', 'Your role does not allow this action.')
	case 'vier_augen':
		return t('erechnung', 'You checked this invoice yourself. Another person has to approve it.')
	case 'grund_fehlt':
		return t('erechnung', 'Please enter a reason.')
	case 'datum_ungueltig':
	case 'datum':
		return t('erechnung', 'Please enter a valid date.')
	case 'status':
		return t('erechnung', 'The status has changed in the meantime. Please reload.')
	case 'datei_veraendert':
		return t('erechnung', 'The invoice file was changed or removed after it arrived. It can no longer be checked, approved or marked as paid. Please compare it with the supplier and reject it if needed.')
	case 'aktion':
		return t('erechnung', 'This action is not possible.')
	case 'felder':
		return t('erechnung', 'Please fill in supplier, number, date and gross amount correctly.')
	case 'upload':
		return t('erechnung', 'The upload failed.')
	case 'dateityp':
		return t('erechnung', 'Only XML, PDF and image files can be uploaded.')
	case 'plaetze':
		return t('erechnung', 'Your Plus plan has no free seats for more people with a working role.')
	case 'name':
		return t('erechnung', 'Please enter a name (up to 200 characters).')
	case 'besitzer':
		return t('erechnung', 'This account does not exist.')
	case 'pfad':
		return t('erechnung', 'This folder path is not valid or cannot be written.')
	case 'ordner_verschachtelt':
		return t('erechnung', 'The inbox folder and the archive folder must not be inside each other.')
	case 'eingang_belegt':
		return t('erechnung', 'This inbox folder already belongs to another inbox.')
	case 'ordner_nicht_leer':
		return t('erechnung', 'Please choose a new or empty folder. Files that are already in it are not taken over.')
	case 'pfad_freigabe':
		return t('erechnung', 'This folder is shared with you by another account. Please choose a folder of your own.')
	case 'besitzer_fremd':
		return t('erechnung', 'With delegated administration you can only create inboxes in your own account.')
	case 'selbst':
		return t('erechnung', 'With delegated administration you cannot give yourself a role. Please ask an administrator.')
	case 'muster':
		return t('erechnung', 'The filing pattern contains an unknown placeholder.')
	case 'frist':
		return t('erechnung', 'The retention period must be between 0 and 30 years.')
	case 'hat_belege':
		return t('erechnung', 'This inbox still contains documents and cannot be deleted.')
	case 'gruppe_verwaltet':
		return t('erechnung', 'This group has group administrators. They could add accounts to it, so it cannot get a role. Please choose the people directly or a group without group administrators.')
	case 'nutzer_verwaltet':
		return t('erechnung', 'A selected person is in a group with group administrators. They could set a new password for this person and sign in as them, so this person cannot get a role. Please remove the group administrators or choose someone else.')
	case 'wer':
		return t('erechnung', 'A selected user or group no longer exists.')
	case 'schon_aufgehoben':
		return t('erechnung', 'This lock has already been lifted.')
	case 'abgebrochen':
		return t('erechnung', 'Cancelled.')
	case 'passwort':
		return t('erechnung', 'Please confirm your password.')
	case 'gedrosselt':
		return t('erechnung', 'Too many requests. Please wait a moment.')
	case 'verbindung':
		return t('erechnung', 'The server could not be reached. Please check your connection.')
	case 'nicht_erreichbar':
		return t('erechnung', 'The check service could not be reached.')
	default:
		return t('erechnung', 'Something went wrong. Please try again.')
	}
}

/** Fehler beim Testen eines Postfachs (POST …/postfaecher/{id}/testen). */
export function postfachFehlerText(code: string): string {
	switch (code) {
	case 'verbindung':
		return t('erechnung', 'The mail server could not be reached. Please check server and port.')
	case 'zertifikat':
		return t('erechnung', 'The certificate of the mail server is not valid.')
	case 'anmeldung':
		return t('erechnung', 'Login failed. Please check user name and password.')
	case 'ordner_fehlt':
		return t('erechnung', 'The folder does not exist in this mailbox.')
	case 'tls_pflicht':
		return t('erechnung', 'The connection must be encrypted (SSL/TLS or STARTTLS).')
	case 'eingabe':
		return t('erechnung', 'Please check the entries.')
	case 'laeuft':
		return t('erechnung', 'This mailbox is being collected right now. Please try again in a minute.')
	case 'ablage_fehlt':
		return t('erechnung', 'The inbox folder of this inbox no longer exists.')
	case 'besitzer_fehlt':
		return t('erechnung', 'The owner account of this inbox was deleted. The mailbox is paused and its password was removed.')
	default:
		return fehlerText(code)
	}
}

/** Welches Feld eines Postfachs nicht passt (Antwort {fehler:'eingabe', feld}). */
export function postfachFeldText(feld: unknown): string {
	switch (feld) {
	case 'name': return t('erechnung', 'Please enter a name.')
	case 'host': return t('erechnung', 'Please enter a valid server name. Internal addresses are not allowed.')
	case 'port': return t('erechnung', 'Only the IMAP ports 143 (STARTTLS) and 993 (SSL/TLS) are allowed.')
	case 'tls': return t('erechnung', 'Please choose SSL/TLS or STARTTLS.')
	case 'benutzer': return t('erechnung', 'Please enter the user name.')
	case 'passwort': return t('erechnung', 'Please enter the password.')
	case 'ordner': return t('erechnung', 'Please enter the folder to collect from.')
	case 'nach_abruf': return t('erechnung', 'Please choose what happens with collected mails.')
	case 'ziel_ordner': return t('erechnung', 'Please enter a target folder that differs from the folder to collect from.')
	default: return t('erechnung', 'Please check the entries.')
	}
}

/** AVV Prüfdienst: Fehler beim Abschluss, Stand, Ende (lib/Controller/AvvController.php, lib/Pruefung/AvvFehler.php). */
export function avvFehlerText(code: string): string {
	switch (code) {
	case 'avv_fehlt':
		return t('erechnung', 'The check service needs a data processing agreement. An administrator can conclude it in the settings.')
	case 'avv_email_offen':
		return t('erechnung', 'The email address of the data processing agreement is not confirmed yet. Please open the link in the email.')
	case 'zustimmung':
		return t('erechnung', 'Please agree to the data processing first.')
	case 'avv_laeuft':
		return t('erechnung', 'An agreement is already in force for this Nextcloud.')
	case 'avv_fassung_alt':
		return t('erechnung', 'A new version of the agreement has been published. Please read it again; your entries are kept.')
	case 'eingabe':
		return t('erechnung', 'Please check the entries.')
	case 'unbekannt':
		return t('erechnung', 'The license server does not offer the agreement for this Nextcloud: the check service needs Plus or an active free trial with the check service.')
	case 'kein_vertrag':
	case 'nachweis_unbekannt':
		return t('erechnung', 'No agreement is in force for this Nextcloud.')
	case 'schluessel_fehlt':
		return t('erechnung', 'No license key is stored.')
	case 'server_429':
		return t('erechnung', 'Too many requests. Please try again later.')
	case 'signatur':
	case 'text_passt_nicht':
		return t('erechnung', 'The answer of the license server could not be verified. Please try again later.')
	default:
		return t('erechnung', 'The license server cannot be reached at the moment. Please try again later.')
	}
}

/** AVV Prüfdienst: Feld mit falscher Eingabe (dienste/avvText.ts angabenFehler, Lizenzserver 422 feld). */
export function avvFeldText(feld: string): string {
	switch (feld) {
	case 'name': return t('erechnung', 'Please enter the name or company of the controller (2 to 200 characters).')
	case 'land': return t('erechnung', 'Please choose the country.')
	case 'email': return t('erechnung', 'Please enter a valid email address.')
	case 'anschrift': return t('erechnung', 'The postal address is too long (at most 300 characters, 6 lines).')
	case 'dsb':
	case 'vertreter': return t('erechnung', 'At most 300 characters.')
	case 'rolle': return t('erechnung', 'Please choose the role.')
	case 'auftraggeber': return t('erechnung', 'Please enter the name of your client (2 to 200 characters).')
	case 'genehmigung': return t('erechnung', 'Please confirm that your client has approved Nexthosting as a further processor.')
	default: return t('erechnung', 'Please check the entries.')
	}
}
