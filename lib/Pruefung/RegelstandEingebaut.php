<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Pruefung;

/**
 * Eingebauter Regelstand (Rückfall ohne Plus, ohne Netz oder ohne gültiges Paket). Formate, Neuerungen und Fristen
 * entsprechen dem Inhaltspaket regelstand Version 1 (lizenz-server/src/inhalte/erechnung/regelstand/0001.json);
 * die Regeln sind nur die bisherigen Pflichtangaben des Schnellchecks. Die XRechnung-Regeln (BR-DE-…) kommen mit
 * Plus über das Paket. Beim Pflegen hier nur ändern, wenn auch eine neue App-Version erscheint.
 */
final class RegelstandEingebaut {
	public const STAND = '2026-12-21';

	private const JSON = <<<'JSON'
{
	"quelle": "KoSIT XRechnung 3.0.2 (Schematron 2.6.0, Validator-Konfiguration 2026-08-31), CEN EN 16931 1.3.17, xeinkauf.de, BMF",
	"regelwerk": {
		"xrechnung": "3.0.2",
		"schematron": "2.6.0",
		"konfiguration": "2026-08-31",
		"cen": "1.3.17"
	},
	"formate": [
		{
			"familie": "xrechnung",
			"version": "1.0",
			"name": "XRechnung 1.0",
			"gilt_ab": "2017-06-01",
			"gilt_bis": "2017-11-30",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "1.1",
			"name": "XRechnung 1.1",
			"gilt_ab": "2017-12-01",
			"gilt_bis": "2019-06-30",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "1.2",
			"name": "XRechnung 1.2",
			"gilt_ab": "2019-07-01",
			"gilt_bis": "2020-12-31",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "2.0",
			"name": "XRechnung 2.0",
			"gilt_ab": "2021-01-01",
			"gilt_bis": "2022-01-31",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "2.1",
			"name": "XRechnung 2.1",
			"gilt_ab": "2022-02-01",
			"gilt_bis": "2022-07-31",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "2.2",
			"name": "XRechnung 2.2",
			"gilt_ab": "2022-02-01",
			"gilt_bis": "2023-07-31",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "2.3",
			"name": "XRechnung 2.3",
			"gilt_ab": "2023-08-01",
			"gilt_bis": "2024-01-31",
			"angekuendigt": false,
			"hinweis": null
		},
		{
			"familie": "xrechnung",
			"version": "3.0",
			"name": "XRechnung 3.0",
			"gilt_ab": "2023-08-01",
			"gilt_bis": null,
			"angekuendigt": false,
			"hinweis": {
				"en": "The only valid version since 1 February 2024 (current release 3.0.2). According to KoSIT it stays in force at least until 31 July 2027.",
				"de": "Seit 01.02.2024 die einzige gültige Version (aktuelle Fassung 3.0.2). Laut KoSIT bleibt sie mindestens bis 31.07.2027 in Kraft.",
				"da": "Den eneste gyldige version siden 1. februar 2024 (aktuel udgave 3.0.2). Ifølge KoSIT forbliver den i kraft mindst til 31. juli 2027.",
				"es": "La única versión válida desde el 1 de febrero de 2024 (versión actual 3.0.2). Según KoSIT, seguirá en vigor al menos hasta el 31 de julio de 2027.",
				"fr": "La seule version valide depuis le 1er février 2024 (version actuelle 3.0.2). Selon KoSIT, elle reste en vigueur au moins jusqu'au 31 juillet 2027.",
				"it": "L'unica versione valida dal 1° febbraio 2024 (versione attuale 3.0.2). Secondo KoSIT resta in vigore almeno fino al 31 luglio 2027.",
				"nl": "De enige geldige versie sinds 1 februari 2024 (huidige uitgave 3.0.2). Volgens KoSIT blijft deze minstens tot 31 juli 2027 van kracht.",
				"pl": "Jedyna obowiązująca wersja od 1 lutego 2024 r. (aktualne wydanie 3.0.2). Według KoSIT pozostaje w mocy co najmniej do 31 lipca 2027 r."
			}
		},
		{
			"familie": "xrechnung",
			"version": "4.0",
			"name": "XRechnung 4.0",
			"gilt_ab": null,
			"gilt_bis": null,
			"angekuendigt": true,
			"hinweis": {
				"en": "Pre-version published in September 2026. According to KoSIT the final version is expected in spring 2027. No date of entry into force yet.",
				"de": "Vorversion seit September 2026. Die endgültige Fassung erwartet die KoSIT im Frühjahr 2027. Ein Datum für das Inkrafttreten gibt es noch nicht.",
				"da": "Forversion offentliggjort i september 2026. Ifølge KoSIT forventes den endelige version i foråret 2027. Der er endnu ingen dato for ikrafttræden.",
				"es": "Versión preliminar publicada en septiembre de 2026. Según KoSIT, la versión final se espera para la primavera de 2027. Todavía no hay fecha de entrada en vigor.",
				"fr": "Préversion publiée en septembre 2026. Selon KoSIT, la version finale est attendue au printemps 2027. Il n'y a pas encore de date d'entrée en vigueur.",
				"it": "Versione preliminare pubblicata a settembre 2026. Secondo KoSIT la versione finale è attesa per la primavera 2027. Non c'è ancora una data di entrata in vigore.",
				"nl": "Voorversie gepubliceerd in september 2026. Volgens KoSIT wordt de definitieve versie in het voorjaar van 2027 verwacht. Er is nog geen datum voor de inwerkingtreding.",
				"pl": "Wersja wstępna opublikowana we wrześniu 2026 r. Według KoSIT wersja ostateczna jest oczekiwana wiosną 2027 r. Data wejścia w życie nie jest jeszcze znana."
			}
		},
		{
			"familie": "zugferd",
			"version": "2",
			"name": "ZUGFeRD 2 / Factur-X 1",
			"gilt_ab": null,
			"gilt_bis": null,
			"angekuendigt": false,
			"hinweis": {
				"en": "In Germany all profiles except MINIMUM and BASIC WL count as e-invoices.",
				"de": "In Deutschland gelten alle Profile außer MINIMUM und BASIC WL als E-Rechnung.",
				"da": "I Tyskland gælder alle profiler undtagen MINIMUM og BASIC WL som e-fakturaer.",
				"es": "En Alemania, todos los perfiles excepto MINIMUM y BASIC WL cuentan como facturas electrónicas.",
				"fr": "En Allemagne, tous les profils sauf MINIMUM et BASIC WL sont considérés comme des factures électroniques.",
				"it": "In Germania tutti i profili tranne MINIMUM e BASIC WL contano come fatture elettroniche.",
				"nl": "In Duitsland gelden alle profielen behalve MINIMUM en BASIC WL als e-facturen.",
				"pl": "W Niemczech wszystkie profile poza MINIMUM i BASIC WL są uznawane za e-faktury."
			}
		},
		{
			"familie": "peppol",
			"version": "3.0",
			"name": "Peppol BIS Billing 3.0",
			"gilt_ab": null,
			"gilt_bis": null,
			"angekuendigt": false,
			"hinweis": {
				"en": "Peppol publishes corrections in spring and autumn. The version identifier stays 3.0.",
				"de": "Peppol veröffentlicht im Frühjahr und Herbst Korrekturen. Die Versionskennung bleibt 3.0.",
				"da": "Peppol offentliggør rettelser om foråret og efteråret. Versionsbetegnelsen forbliver 3.0.",
				"es": "Peppol publica correcciones en primavera y otoño. El identificador de versión sigue siendo 3.0.",
				"fr": "Peppol publie des corrections au printemps et à l'automne. L'identifiant de version reste 3.0.",
				"it": "Peppol pubblica correzioni in primavera e in autunno. L'identificativo della versione resta 3.0.",
				"nl": "Peppol publiceert correcties in het voorjaar en het najaar. De versie-aanduiding blijft 3.0.",
				"pl": "Peppol publikuje poprawki wiosną i jesienią. Identyfikator wersji pozostaje 3.0."
			}
		}
	],
	"neuerungen": [
		{
			"datum": "2026-10-13",
			"art": "stand",
			"betrifft": "XRechnung 3.0.2",
			"regeln": [],
			"text": {
				"en": "KoSIT corrected the visualization. The rules did not change.",
				"de": "Die KoSIT hat die Darstellung korrigiert. Die Regeln haben sich nicht geändert.",
				"da": "KoSIT har rettet visningen. Reglerne er ikke ændret.",
				"es": "KoSIT corrigió la visualización. Las reglas no han cambiado.",
				"fr": "KoSIT a corrigé l'affichage. Les règles n'ont pas changé.",
				"it": "KoSIT ha corretto la visualizzazione. Le regole non sono cambiate.",
				"nl": "KoSIT heeft de weergave gecorrigeerd. De regels zijn niet gewijzigd.",
				"pl": "KoSIT poprawił sposób wyświetlania. Reguły się nie zmieniły."
			}
		},
		{
			"datum": "2026-10-12",
			"art": "stand",
			"betrifft": "EN 16931 (CEN 1.3.17)",
			"regeln": [],
			"text": {
				"en": "New release of the CEN validation rules and code lists. The validation service of Plus uses it.",
				"de": "Neue Fassung der CEN-Prüfregeln und Codelisten. Der Prüfdienst von Plus nutzt sie.",
				"da": "Ny udgave af CEN's valideringsregler og kodelister. Valideringstjenesten i Plus bruger den.",
				"es": "Nueva versión de las reglas de validación y las listas de códigos del CEN. El servicio de validación de Plus la utiliza.",
				"fr": "Nouvelle version des règles de validation et des listes de codes du CEN. Le service de validation de Plus l'utilise.",
				"it": "Nuova versione delle regole di validazione e degli elenchi di codici del CEN. Il servizio di validazione di Plus la utilizza.",
				"nl": "Nieuwe uitgave van de CEN-validatieregels en codelijsten. De validatiedienst van Plus gebruikt deze.",
				"pl": "Nowe wydanie reguł walidacji i list kodów CEN. Usługa walidacji w Plus z niego korzysta."
			}
		},
		{
			"datum": "2026-09-15",
			"art": "angekuendigt",
			"betrifft": "XRechnung 4.0",
			"regeln": [],
			"text": {
				"en": "KoSIT published a pre-version of XRechnung 4.0. The final version is expected in spring 2027. XRechnung 3.0 stays in force at least until 31 July 2027.",
				"de": "Die KoSIT hat eine Vorversion von XRechnung 4.0 veröffentlicht. Die endgültige Fassung wird im Frühjahr 2027 erwartet. XRechnung 3.0 bleibt mindestens bis 31.07.2027 in Kraft.",
				"da": "KoSIT har offentliggjort en forversion af XRechnung 4.0. Den endelige version forventes i foråret 2027. XRechnung 3.0 forbliver i kraft mindst til 31. juli 2027.",
				"es": "KoSIT ha publicado una versión preliminar de XRechnung 4.0. La versión final se espera para la primavera de 2027. XRechnung 3.0 seguirá en vigor al menos hasta el 31 de julio de 2027.",
				"fr": "KoSIT a publié une préversion de XRechnung 4.0. La version finale est attendue au printemps 2027. XRechnung 3.0 reste en vigueur au moins jusqu'au 31 juillet 2027.",
				"it": "KoSIT ha pubblicato una versione preliminare di XRechnung 4.0. La versione finale è attesa per la primavera 2027. XRechnung 3.0 resta in vigore almeno fino al 31 luglio 2027.",
				"nl": "KoSIT heeft een voorversie van XRechnung 4.0 gepubliceerd. De definitieve versie wordt in het voorjaar van 2027 verwacht. XRechnung 3.0 blijft minstens tot 31 juli 2027 van kracht.",
				"pl": "KoSIT opublikował wersję wstępną XRechnung 4.0. Wersja ostateczna jest oczekiwana wiosną 2027 r. XRechnung 3.0 pozostaje w mocy co najmniej do 31 lipca 2027 r."
			}
		},
		{
			"datum": "2026-08-31",
			"art": "stand",
			"betrifft": "XRechnung 3.0.2",
			"regeln": [],
			"text": {
				"en": "Summer 2026 bug fix release (Schematron 2.6.0, validator configuration 2026-08-31). Same version 3.0.2 with corrected rules. The validation service of Plus uses it.",
				"de": "Fehlerbehebung Sommer 2026 (Schematron 2.6.0, Validator-Konfiguration 2026-08-31). Gleiche Version 3.0.2 mit korrigierten Regeln. Der Prüfdienst von Plus nutzt sie.",
				"da": "Fejlrettelse sommer 2026 (Schematron 2.6.0, validatorkonfiguration 2026-08-31). Samme version 3.0.2 med rettede regler. Valideringstjenesten i Plus bruger den.",
				"es": "Corrección de errores del verano de 2026 (Schematron 2.6.0, configuración del validador 2026-08-31). Misma versión 3.0.2 con reglas corregidas. El servicio de validación de Plus la utiliza.",
				"fr": "Correctif de l'été 2026 (Schematron 2.6.0, configuration du validateur 2026-08-31). Même version 3.0.2 avec des règles corrigées. Le service de validation de Plus l'utilise.",
				"it": "Correzione di errori dell'estate 2026 (Schematron 2.6.0, configurazione del validatore 2026-08-31). Stessa versione 3.0.2 con regole corrette. Il servizio di validazione di Plus la utilizza.",
				"nl": "Foutherstel zomer 2026 (Schematron 2.6.0, validatorconfiguratie 2026-08-31). Dezelfde versie 3.0.2 met gecorrigeerde regels. De validatiedienst van Plus gebruikt deze.",
				"pl": "Poprawka błędów z lata 2026 r. (Schematron 2.6.0, konfiguracja walidatora 2026-08-31). Ta sama wersja 3.0.2 z poprawionymi regułami. Usługa walidacji w Plus z niej korzysta."
			}
		},
		{
			"datum": "2024-02-01",
			"art": "entfallen",
			"betrifft": "XRechnung 2.3",
			"regeln": [],
			"text": {
				"en": "XRechnung 2.3 is no longer valid. Only XRechnung 3.0 applies.",
				"de": "XRechnung 2.3 gilt nicht mehr. Es gilt nur noch XRechnung 3.0.",
				"da": "XRechnung 2.3 er ikke længere gyldig. Kun XRechnung 3.0 gælder.",
				"es": "XRechnung 2.3 ya no es válida. Solo se aplica XRechnung 3.0.",
				"fr": "XRechnung 2.3 n'est plus valide. Seule XRechnung 3.0 s'applique.",
				"it": "XRechnung 2.3 non è più valida. Vale solo XRechnung 3.0.",
				"nl": "XRechnung 2.3 is niet meer geldig. Alleen XRechnung 3.0 geldt.",
				"pl": "XRechnung 2.3 nie obowiązuje już. Obowiązuje tylko XRechnung 3.0."
			}
		},
		{
			"datum": "2023-08-01",
			"art": "neu",
			"betrifft": "XRechnung 3.0",
			"regeln": [
				"PEPPOL-EN16931-R020",
				"PEPPOL-EN16931-R010"
			],
			"text": {
				"en": "The electronic addresses of seller (BT-34) and buyer (BT-49) are required.",
				"de": "Die elektronischen Adressen von Verkäufer (BT-34) und Käufer (BT-49) sind Pflicht.",
				"da": "De elektroniske adresser på sælger (BT-34) og køber (BT-49) er obligatoriske.",
				"es": "Las direcciones electrónicas del vendedor (BT-34) y del comprador (BT-49) son obligatorias.",
				"fr": "Les adresses électroniques du vendeur (BT-34) et de l'acheteur (BT-49) sont obligatoires.",
				"it": "Gli indirizzi elettronici del venditore (BT-34) e dell'acquirente (BT-49) sono obbligatori.",
				"nl": "De elektronische adressen van verkoper (BT-34) en koper (BT-49) zijn verplicht.",
				"pl": "Adresy elektroniczne sprzedawcy (BT-34) i nabywcy (BT-49) są obowiązkowe."
			}
		}
	],
	"fristen": [
		{
			"land": "DE",
			"ab": "2020-11-27",
			"bis": null,
			"art": "b2g",
			"text": {
				"en": "Suppliers to federal authorities must send e-invoices. The federal states have their own rules.",
				"de": "Wer an Bundesbehörden liefert, muss E-Rechnungen schicken. Die Länder haben eigene Regeln.",
				"da": "Leverandører til føderale myndigheder skal sende e-fakturaer. Delstaterne har deres egne regler.",
				"es": "Quien suministra a autoridades federales debe enviar facturas electrónicas. Los estados federados tienen sus propias normas.",
				"fr": "Les fournisseurs des autorités fédérales doivent envoyer des factures électroniques. Les Länder ont leurs propres règles.",
				"it": "Chi fornisce le autorità federali deve inviare fatture elettroniche. I Länder hanno regole proprie.",
				"nl": "Leveranciers van federale overheidsinstanties moeten e-facturen versturen. De deelstaten hebben eigen regels.",
				"pl": "Dostawcy organów federalnych muszą wysyłać e-faktury. Kraje związkowe mają własne przepisy."
			}
		},
		{
			"land": "DE",
			"ab": "2025-01-01",
			"bis": null,
			"art": "empfang",
			"text": {
				"en": "Every business in Germany must be able to receive e-invoices from other businesses.",
				"de": "Jedes Unternehmen in Deutschland muss E-Rechnungen von anderen Unternehmen empfangen können.",
				"da": "Alle virksomheder i Tyskland skal kunne modtage e-fakturaer fra andre virksomheder.",
				"es": "Toda empresa en Alemania debe poder recibir facturas electrónicas de otras empresas.",
				"fr": "Toute entreprise en Allemagne doit pouvoir recevoir des factures électroniques d'autres entreprises.",
				"it": "Ogni impresa in Germania deve poter ricevere fatture elettroniche da altre imprese.",
				"nl": "Elk bedrijf in Duitsland moet e-facturen van andere bedrijven kunnen ontvangen.",
				"pl": "Każde przedsiębiorstwo w Niemczech musi móc odbierać e-faktury od innych przedsiębiorstw."
			}
		},
		{
			"land": "DE",
			"ab": "2025-01-01",
			"bis": "2026-12-31",
			"art": "uebergang",
			"text": {
				"en": "Transition: paper invoices and other electronic formats are still allowed for issuing (other electronic formats only with the recipient's consent).",
				"de": "Übergang: Papierrechnungen und andere elektronische Formate sind beim Ausstellen noch erlaubt (andere elektronische Formate nur mit Zustimmung des Empfängers).",
				"da": "Overgang: Papirfakturaer og andre elektroniske formater er stadig tilladt ved udstedelse (andre elektroniske formater kun med modtagerens samtykke).",
				"es": "Transición: al emitir facturas, todavía se permiten las facturas en papel y otros formatos electrónicos (otros formatos electrónicos solo con el consentimiento del destinatario).",
				"fr": "Transition : les factures papier et d'autres formats électroniques restent autorisés à l'émission (d'autres formats électroniques seulement avec l'accord du destinataire).",
				"it": "Transizione: per l'emissione sono ancora ammesse le fatture cartacee e altri formati elettronici (altri formati elettronici solo con il consenso del destinatario).",
				"nl": "Overgang: papieren facturen en andere elektronische formaten zijn bij het uitreiken nog toegestaan (andere elektronische formaten alleen met toestemming van de ontvanger).",
				"pl": "Okres przejściowy: przy wystawianiu faktur nadal dozwolone są faktury papierowe i inne formaty elektroniczne (inne formaty elektroniczne tylko za zgodą odbiorcy)."
			}
		},
		{
			"land": "DE",
			"ab": "2027-01-01",
			"bis": "2027-12-31",
			"art": "ausstellen",
			"text": {
				"en": "Businesses with a turnover of more than 800,000 euros in the previous year must issue e-invoices. Smaller businesses, and EDI by agreement, may continue as before until the end of 2027.",
				"de": "Unternehmen mit mehr als 800.000 Euro Umsatz im Vorjahr müssen E-Rechnungen ausstellen. Kleinere Unternehmen und EDI nach Vereinbarung dürfen bis Ende 2027 wie bisher weitermachen.",
				"da": "Virksomheder med en omsætning på over 800.000 euro i det foregående år skal udstede e-fakturaer. Mindre virksomheder og EDI efter aftale må fortsætte som hidtil til udgangen af 2027.",
				"es": "Las empresas con una facturación de más de 800.000 euros en el año anterior deben emitir facturas electrónicas. Las empresas más pequeñas y el EDI por acuerdo pueden seguir como hasta ahora hasta finales de 2027.",
				"fr": "Les entreprises dont le chiffre d'affaires de l'année précédente dépasse 800 000 euros doivent émettre des factures électroniques. Les petites entreprises et l'EDI par accord peuvent continuer comme avant jusqu'à fin 2027.",
				"it": "Le imprese con un fatturato superiore a 800.000 euro nell'anno precedente devono emettere fatture elettroniche. Le imprese più piccole e l'EDI su accordo possono continuare come finora fino alla fine del 2027.",
				"nl": "Bedrijven met een omzet van meer dan 800.000 euro in het voorgaande jaar moeten e-facturen uitreiken. Kleinere bedrijven en EDI op basis van een afspraak mogen tot eind 2027 doorgaan zoals tot nu toe.",
				"pl": "Przedsiębiorstwa z obrotem powyżej 800 000 euro w poprzednim roku muszą wystawiać e-faktury. Mniejsze przedsiębiorstwa i EDI za porozumieniem mogą do końca 2027 r. działać jak dotychczas."
			}
		},
		{
			"land": "DE",
			"ab": "2028-01-01",
			"bis": null,
			"art": "ausstellen",
			"text": {
				"en": "All invoices between businesses in Germany must be e-invoices. Exceptions: invoices from small businesses exempt from VAT (Kleinunternehmer), small invoices up to 250 euros, tickets and certain VAT-exempt supplies (section 4 no. 8 to 29 of the German VAT Act).",
				"de": "Alle Rechnungen zwischen Unternehmen in Deutschland müssen E-Rechnungen sein. Ausnahmen: Rechnungen von Kleinunternehmern, Kleinbetragsrechnungen bis 250 Euro, Fahrausweise und bestimmte steuerfreie Umsätze (§ 4 Nr. 8 bis 29 UStG).",
				"da": "Alle fakturaer mellem virksomheder i Tyskland skal være e-fakturaer. Undtagelser: fakturaer fra små virksomheder, der er fritaget for moms (Kleinunternehmer), småbeløbsfakturaer op til 250 euro, billetter og visse momsfritagne leverancer (§ 4 nr. 8 til 29 i den tyske momslov, UStG).",
				"es": "Todas las facturas entre empresas en Alemania deben ser facturas electrónicas. Excepciones: facturas de pequeñas empresas exentas del IVA (Kleinunternehmer), facturas de pequeño importe de hasta 250 euros, billetes de transporte y determinadas operaciones exentas del IVA (art. 4, n.º 8 a 29 de la ley alemana del IVA, UStG).",
				"fr": "Toutes les factures entre entreprises en Allemagne doivent être des factures électroniques. Exceptions : les factures des petites entreprises exonérées de TVA (Kleinunternehmer), les factures de faible montant jusqu'à 250 euros, les titres de transport et certaines opérations exonérées de TVA (§ 4, n° 8 à 29 de la loi allemande sur la TVA, UStG).",
				"it": "Tutte le fatture tra imprese in Germania devono essere fatture elettroniche. Eccezioni: le fatture delle piccole imprese esenti da IVA (Kleinunternehmer), le fatture di importo ridotto fino a 250 euro, i titoli di viaggio e determinate operazioni esenti da IVA (§ 4, n. 8-29 della legge tedesca sull'IVA, UStG).",
				"nl": "Alle facturen tussen bedrijven in Duitsland moeten e-facturen zijn. Uitzonderingen: facturen van kleine ondernemers die van btw zijn vrijgesteld (Kleinunternehmer), kleinbedragfacturen tot 250 euro, vervoersbewijzen en bepaalde btw-vrijgestelde prestaties (§ 4 nr. 8 tot en met 29 van de Duitse btw-wet, UStG).",
				"pl": "Wszystkie faktury między przedsiębiorstwami w Niemczech muszą być e-fakturami. Wyjątki: faktury małych przedsiębiorców zwolnionych z VAT (Kleinunternehmer), faktury na małe kwoty do 250 euro, bilety oraz niektóre czynności zwolnione z VAT (§ 4 pkt 8–29 niemieckiej ustawy o VAT, UStG)."
			}
		},
		{
			"land": "BE",
			"ab": "2026-01-01",
			"bis": null,
			"art": "ausstellen",
			"text": {
				"en": "Belgium: e-invoices between businesses are mandatory (Peppol).",
				"de": "Belgien: E-Rechnungen zwischen Unternehmen sind Pflicht (Peppol).",
				"da": "Belgien: E-fakturaer mellem virksomheder er obligatoriske (Peppol).",
				"es": "Bélgica: las facturas electrónicas entre empresas son obligatorias (Peppol).",
				"fr": "Belgique : les factures électroniques entre entreprises sont obligatoires (Peppol).",
				"it": "Belgio: le fatture elettroniche tra imprese sono obbligatorie (Peppol).",
				"nl": "België: e-facturen tussen bedrijven zijn verplicht (Peppol).",
				"pl": "Belgia: e-faktury między przedsiębiorstwami są obowiązkowe (Peppol)."
			}
		},
		{
			"land": "HR",
			"ab": "2026-01-01",
			"bis": null,
			"art": "ausstellen",
			"text": {
				"en": "Croatia: e-invoices between VAT-registered businesses are mandatory. Small businesses outside the VAT system must issue them from 1 January 2027.",
				"de": "Kroatien: E-Rechnungen zwischen umsatzsteuerpflichtigen Unternehmen sind Pflicht. Kleine Unternehmen ohne Umsatzsteuer müssen sie ab 01.01.2027 ausstellen.",
				"da": "Kroatien: E-fakturaer mellem momsregistrerede virksomheder er obligatoriske. Små virksomheder uden for momssystemet skal udstede dem fra 1. januar 2027.",
				"es": "Croacia: las facturas electrónicas entre empresas registradas a efectos del IVA son obligatorias. Las pequeñas empresas fuera del sistema del IVA deben emitirlas desde el 1 de enero de 2027.",
				"fr": "Croatie : les factures électroniques entre entreprises assujetties à la TVA sont obligatoires. Les petites entreprises en dehors du système de TVA doivent en émettre à partir du 1er janvier 2027.",
				"it": "Croazia: le fatture elettroniche tra imprese soggette a IVA sono obbligatorie. Le piccole imprese al di fuori del sistema IVA devono emetterle dal 1° gennaio 2027.",
				"nl": "Kroatië: e-facturen tussen btw-plichtige bedrijven zijn verplicht. Kleine bedrijven buiten het btw-systeem moeten ze vanaf 1 januari 2027 uitreiken.",
				"pl": "Chorwacja: e-faktury między przedsiębiorstwami zarejestrowanymi jako podatnicy VAT są obowiązkowe. Małe przedsiębiorstwa poza systemem VAT muszą je wystawiać od 1 stycznia 2027 r."
			}
		},
		{
			"land": "PL",
			"ab": "2026-02-01",
			"bis": null,
			"art": "ausstellen",
			"text": {
				"en": "Poland: invoices go through the national system KSeF, first for large businesses, from 1 April 2026 for the others and from 1 January 2027 for the smallest.",
				"de": "Polen: Rechnungen laufen über das staatliche System KSeF, zuerst für große Unternehmen, ab 01.04.2026 für die übrigen und ab 01.01.2027 für die kleinsten.",
				"da": "Polen: Fakturaer går via det statslige system KSeF, først for store virksomheder, fra 1. april 2026 for de øvrige og fra 1. januar 2027 for de mindste.",
				"es": "Polonia: las facturas pasan por el sistema estatal KSeF, primero para las grandes empresas, desde el 1 de abril de 2026 para las demás y desde el 1 de enero de 2027 para las más pequeñas.",
				"fr": "Pologne : les factures passent par le système national KSeF, d'abord pour les grandes entreprises, à partir du 1er avril 2026 pour les autres et à partir du 1er janvier 2027 pour les plus petites.",
				"it": "Polonia: le fatture passano attraverso il sistema statale KSeF, prima per le grandi imprese, dal 1° aprile 2026 per le altre e dal 1° gennaio 2027 per le più piccole.",
				"nl": "Polen: facturen lopen via het nationale systeem KSeF, eerst voor grote bedrijven, vanaf 1 april 2026 voor de overige en vanaf 1 januari 2027 voor de kleinste.",
				"pl": "Polska: faktury przechodzą przez państwowy system KSeF, najpierw dla dużych przedsiębiorstw, od 1 kwietnia 2026 r. dla pozostałych i od 1 stycznia 2027 r. dla najmniejszych."
			}
		},
		{
			"land": "FR",
			"ab": "2026-09-01",
			"bis": null,
			"art": "empfang",
			"text": {
				"en": "France: all businesses must be able to receive e-invoices, large and mid-sized ones must issue them. Small businesses must issue them from 1 September 2027.",
				"de": "Frankreich: Alle Unternehmen müssen E-Rechnungen empfangen können, große und mittlere müssen sie ausstellen. Kleine Unternehmen müssen ab 01.09.2027 ausstellen.",
				"da": "Frankrig: Alle virksomheder skal kunne modtage e-fakturaer, store og mellemstore skal udstede dem. Små virksomheder skal udstede dem fra 1. september 2027.",
				"es": "Francia: todas las empresas deben poder recibir facturas electrónicas; las grandes y medianas deben emitirlas. Las pequeñas empresas deben emitirlas desde el 1 de septiembre de 2027.",
				"fr": "France : toutes les entreprises doivent pouvoir recevoir des factures électroniques, les grandes et moyennes doivent en émettre. Les petites entreprises doivent en émettre à partir du 1er septembre 2027.",
				"it": "Francia: tutte le imprese devono poter ricevere fatture elettroniche, quelle grandi e medie devono emetterle. Le piccole imprese devono emetterle dal 1° settembre 2027.",
				"nl": "Frankrijk: alle bedrijven moeten e-facturen kunnen ontvangen, grote en middelgrote bedrijven moeten ze uitreiken. Kleine bedrijven moeten ze vanaf 1 september 2027 uitreiken.",
				"pl": "Francja: wszystkie przedsiębiorstwa muszą móc odbierać e-faktury, duże i średnie muszą je wystawiać. Małe przedsiębiorstwa muszą je wystawiać od 1 września 2027 r."
			}
		},
		{
			"land": "EU",
			"ab": "2030-07-01",
			"bis": null,
			"art": "info",
			"text": {
				"en": "EU (ViDA): e-invoices and digital reporting for business between EU countries.",
				"de": "EU (ViDA): E-Rechnungen und digitale Meldungen für Geschäfte zwischen EU-Ländern.",
				"da": "EU (ViDA): E-fakturaer og digital indberetning for handel mellem EU-lande.",
				"es": "UE (ViDA): facturas electrónicas y declaración digital para las operaciones entre países de la UE.",
				"fr": "UE (ViDA) : factures électroniques et déclaration numérique pour les échanges entre pays de l'UE.",
				"it": "UE (ViDA): fatture elettroniche e comunicazione digitale per le operazioni tra paesi dell'UE.",
				"nl": "EU (ViDA): e-facturen en digitale rapportage voor handel tussen EU-landen.",
				"pl": "UE (ViDA): e-faktury i cyfrowe raportowanie dla transakcji między krajami UE."
			}
		}
	],
	"regeln": [
		{
			"id": "BR-02",
			"art": "pflicht",
			"felder": [
				"BT-1"
			],
			"stufe": "warnung",
			"code": "fehlt_nummer"
		},
		{
			"id": "BR-03",
			"art": "pflicht",
			"felder": [
				"BT-2"
			],
			"stufe": "warnung",
			"code": "fehlt_datum"
		},
		{
			"id": "BR-04",
			"art": "pflicht",
			"felder": [
				"BT-3"
			],
			"stufe": "warnung",
			"code": "fehlt_belegtyp"
		},
		{
			"id": "BR-05",
			"art": "pflicht",
			"felder": [
				"BT-5"
			],
			"stufe": "warnung",
			"code": "fehlt_waehrung"
		},
		{
			"id": "BR-06",
			"art": "pflicht",
			"felder": [
				"BT-27"
			],
			"stufe": "warnung",
			"code": "fehlt_verkaeufer"
		},
		{
			"id": "BR-07",
			"art": "pflicht",
			"felder": [
				"BT-44"
			],
			"stufe": "warnung",
			"code": "fehlt_kaeufer"
		},
		{
			"id": "NH-STEUERKENNUNG",
			"art": "pflicht",
			"felder": [
				"BT-31",
				"BT-32",
				"BT-63"
			],
			"stufe": "warnung",
			"code": "fehlt_steuerkennung"
		},
		{
			"id": "BR-16",
			"art": "pflicht",
			"felder": [
				"BG-25"
			],
			"stufe": "warnung",
			"code": "fehlt_position",
			"ausser_profile": [
				"facturx-minimum",
				"facturx-basicwl"
			]
		}
	]
}
JSON;

	/** @var array<string, mixed>|null */
	private static ?array $inhalt = null;

	/** @return array<string, mixed> */
	public static function inhalt(): array {
		if (self::$inhalt === null) {
			/** @var array<string, mixed> $j */
			$j = json_decode(self::JSON, true, 32, JSON_THROW_ON_ERROR);
			self::$inhalt = $j;
		}
		return self::$inhalt;
	}
}
