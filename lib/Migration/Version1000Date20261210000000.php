<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Erste Fassung aller Tabellen (App ist noch nie ausgeliefert worden, deshalb eine Migration für alle Pakete; ab der
 * ersten Auslieferung gilt: jede Änderung = neue Migration, nie eine bestehende ändern).
 * Läuft auf SQLite, MySQL/MariaDB, PostgreSQL: keine JSON-Typen (JSON als Text), keine Teil-Indizes, Wahrheitswerte als
 * smallint 0/1, Daten als ISO-Text (JJJJ-MM-TT), Zeiten als Unix-Sekunden.
 *
 * @psalm-api
 */
class Version1000Date20261210000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('erechnung_ablage')) {
			$t = $schema->createTable('erechnung_ablage');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('name', Types::STRING, ['length' => 200, 'notnull' => true]);
			$t->addColumn('besitzer_uid', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('eingang_file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('ablage_file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('muster', Types::STRING, ['length' => 500, 'notnull' => true]);
			$t->addColumn('frist_jahre', Types::SMALLINT, ['notnull' => true, 'default' => 8]);
			$t->addColumn('sperre_aktiv', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('vier_augen', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('auto_pruefung', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['eingang_file_id'], 'erech_abl_eingang');
		}

		if (!$schema->hasTable('erechnung_rolle')) {
			$t = $schema->createTable('erechnung_rolle');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('typ', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('wer', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('rolle', Types::STRING, ['length' => 20, 'notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['ablage_id'], 'erech_rolle_ablage');
			$t->addIndex(['typ', 'wer'], 'erech_rolle_wer');
		}

		if (!$schema->hasTable('erechnung_lieferant')) {
			$t = $schema->createTable('erechnung_lieferant');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('schluessel', Types::STRING, ['length' => 200, 'notnull' => true]);
			$t->addColumn('name', Types::STRING, ['length' => 300, 'notnull' => true]);
			$t->addColumn('ust_id', Types::STRING, ['length' => 60, 'notnull' => false]);
			$t->addColumn('steuernr', Types::STRING, ['length' => 60, 'notnull' => false]);
			$t->addColumn('ordnername', Types::STRING, ['length' => 120, 'notnull' => true]);
			$t->addColumn('kreditor_konto', Types::STRING, ['length' => 30, 'notnull' => false]);
			$t->addColumn('letzte_iban', Types::STRING, ['length' => 60, 'notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['ablage_id', 'schluessel'], 'erech_lief_schl');
		}

		if (!$schema->hasTable('erechnung_beleg')) {
			$t = $schema->createTable('erechnung_beleg');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('art', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('format', Types::STRING, ['length' => 40, 'notnull' => false]);
			$t->addColumn('profil', Types::STRING, ['length' => 40, 'notnull' => false]);
			$t->addColumn('quelle', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('mail_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('sha256_datei', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('sha256_xml', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('lieferant_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('lieferant_name', Types::STRING, ['length' => 300, 'notnull' => false]);
			$t->addColumn('lieferant_ust_id', Types::STRING, ['length' => 60, 'notnull' => false]);
			$t->addColumn('rechnungsnr', Types::STRING, ['length' => 200, 'notnull' => false]);
			$t->addColumn('rechnungsnr_norm', Types::STRING, ['length' => 200, 'notnull' => false]);
			$t->addColumn('belegtyp', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('rechnungsdatum', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('faellig_am', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('waehrung', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('netto', Types::DECIMAL, ['precision' => 18, 'scale' => 2, 'notnull' => false]);
			$t->addColumn('steuer', Types::DECIMAL, ['precision' => 18, 'scale' => 2, 'notnull' => false]);
			$t->addColumn('brutto', Types::DECIMAL, ['precision' => 18, 'scale' => 2, 'notnull' => false]);
			$t->addColumn('zahlbetrag', Types::DECIMAL, ['precision' => 18, 'scale' => 2, 'notnull' => false]);
			$t->addColumn('kaeufer_referenz', Types::STRING, ['length' => 200, 'notnull' => false]);
			$t->addColumn('bestellnr', Types::STRING, ['length' => 200, 'notnull' => false]);
			$t->addColumn('iban', Types::STRING, ['length' => 60, 'notnull' => false]);
			$t->addColumn('status', Types::STRING, ['length' => 20, 'notnull' => true]);
			$t->addColumn('dublette_von', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('dublette_art', Types::STRING, ['length' => 20, 'notnull' => false]);
			$t->addColumn('iban_neu', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('pruef_ergebnis', Types::STRING, ['length' => 20, 'notnull' => true, 'default' => 'keine']);
			$t->addColumn('pruef_zeit', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('pruef_versuche', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('schnellcheck', Types::TEXT, ['notnull' => false]);
			$t->addColumn('geprueft_von', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('geprueft_am', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('freigegeben_von', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('freigegeben_am', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('bezahlt_am', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('bezahlt_notiz', Types::STRING, ['length' => 500, 'notnull' => false]);
			$t->addColumn('abgelehnt_grund', Types::STRING, ['length' => 500, 'notnull' => false]);
			$t->addColumn('eingegangen_am', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('exportiert_am', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['file_id'], 'erech_beleg_file');
			$t->addIndex(['ablage_id', 'status'], 'erech_beleg_status');
			$t->addIndex(['ablage_id', 'lieferant_id', 'rechnungsnr_norm'], 'erech_beleg_nr');
			$t->addIndex(['sha256_xml'], 'erech_beleg_shax');
			$t->addIndex(['sha256_datei'], 'erech_beleg_shad');
			$t->addIndex(['ablage_id', 'rechnungsdatum'], 'erech_beleg_datum');
		}

		if (!$schema->hasTable('erechnung_bericht')) {
			$t = $schema->createTable('erechnung_bericht');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('beleg_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('quelle', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('ergebnis', Types::STRING, ['length' => 30, 'notnull' => true]);
			$t->addColumn('szenario', Types::STRING, ['length' => 300, 'notnull' => false]);
			$t->addColumn('regelwerk', Types::TEXT, ['notnull' => false]);
			$t->addColumn('meldungen', Types::TEXT, ['notnull' => false]);
			$t->addColumn('xml_sha256', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('signatur', Types::TEXT, ['notnull' => false]);
			$t->addColumn('uid', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['beleg_id'], 'erech_bericht_beleg');
			$t->addIndex(['file_id'], 'erech_bericht_file');
		}

		if (!$schema->hasTable('erechnung_verlauf')) {
			$t = $schema->createTable('erechnung_verlauf');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('beleg_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('uid', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('aktion', Types::STRING, ['length' => 30, 'notnull' => true]);
			$t->addColumn('alt', Types::STRING, ['length' => 30, 'notnull' => false]);
			$t->addColumn('neu', Types::STRING, ['length' => 30, 'notnull' => false]);
			$t->addColumn('notiz', Types::TEXT, ['notnull' => false]);
			$t->addColumn('zeit', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('kette', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['beleg_id'], 'erech_verl_beleg');
			$t->addIndex(['ablage_id', 'zeit'], 'erech_verl_zeit');
		}

		if (!$schema->hasTable('erechnung_sperre')) {
			$t = $schema->createTable('erechnung_sperre');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('storage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('gesperrt_bis', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('sha256', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('groesse', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('gesetzt_von', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('gesetzt_am', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('geprueft_am', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('pruef_stand', Types::STRING, ['length' => 20, 'notnull' => true, 'default' => 'ok']);
			$t->addColumn('aufgehoben_von', Types::STRING, ['length' => 64, 'notnull' => false]);
			$t->addColumn('aufgehoben_am', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('aufgehoben_grund', Types::STRING, ['length' => 500, 'notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['file_id'], 'erech_sperre_file');
			$t->addIndex(['storage_id'], 'erech_sperre_storage');
			$t->addIndex(['gesperrt_bis'], 'erech_sperre_bis');
		}

		if (!$schema->hasTable('erechnung_postfach')) {
			$t = $schema->createTable('erechnung_postfach');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('name', Types::STRING, ['length' => 200, 'notnull' => true]);
			$t->addColumn('host', Types::STRING, ['length' => 255, 'notnull' => true]);
			$t->addColumn('port', Types::INTEGER, ['notnull' => true]);
			$t->addColumn('tls', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('benutzer', Types::STRING, ['length' => 255, 'notnull' => true]);
			$t->addColumn('passwort_enc', Types::TEXT, ['notnull' => false]);
			$t->addColumn('ordner', Types::STRING, ['length' => 200, 'notnull' => true]);
			$t->addColumn('nach_abruf', Types::STRING, ['length' => 12, 'notnull' => true]);
			$t->addColumn('ziel_ordner', Types::STRING, ['length' => 200, 'notnull' => false]);
			$t->addColumn('eml_ablegen', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('uidvalidity', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('letzte_uid', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('letzter_abruf', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('letzter_fehler', Types::STRING, ['length' => 100, 'notnull' => false]);
			$t->addColumn('fehler_zaehler', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('aktiv', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['ablage_id'], 'erech_pf_ablage');
		}

		if (!$schema->hasTable('erechnung_mail')) {
			$t = $schema->createTable('erechnung_mail');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('postfach_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('msgid_hash', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('uid', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('absender', Types::STRING, ['length' => 255, 'notnull' => false]);
			$t->addColumn('betreff', Types::STRING, ['length' => 255, 'notnull' => false]);
			$t->addColumn('datum', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('eml_file_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('anhaenge', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('status', Types::STRING, ['length' => 20, 'notnull' => true]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['postfach_id', 'msgid_hash'], 'erech_mail_msgid');
		}

		if (!$schema->hasTable('erechnung_export')) {
			$t = $schema->createTable('erechnung_export');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('ablage_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('uid', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('art', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('von', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('bis', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('anzahl', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['ablage_id'], 'erech_export_ablage');
		}

		return $schema;
	}

}
