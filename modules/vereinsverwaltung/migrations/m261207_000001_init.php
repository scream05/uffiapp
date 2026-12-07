<?php

use yii\db\Migration;

/**
 * Vereinsverwaltung: alles hängt am Space (space_id), damit weitere Vereine denselben Code nutzen können.
 * Beträge in Cent (Ganzzahl), keine Gleitkommazahlen.
 */
class m261207_000001_init extends Migration
{
    public function safeUp()
    {
        $o = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';

        // Rollen im Verein (Vorsitz, Schatzmeister, Schriftführung, Beisitz, Kassenprüfung) je Plattform-Konto
        $this->createTable('vv_rolle', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'user_id' => $this->integer()->notNull(),
            'rolle' => $this->string(20)->notNull(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
        ], $o);
        $this->createIndex('ux_vv_rolle', 'vv_rolle', ['space_id', 'user_id', 'rolle'], true);
        $this->addForeignKey('fk_vv_rolle_space', 'vv_rolle', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_rolle_user', 'vv_rolle', 'user_id', 'user', 'id', 'CASCADE', 'CASCADE');

        // Beitragssätze laut Beitragsordnung
        $this->createTable('vv_beitragssatz', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'art' => $this->string(20)->notNull(),
            'bezeichnung' => $this->string(200)->notNull(),
            'betrag' => $this->integer()->notNull()->defaultValue(0),
            'mindestbetrag' => $this->boolean()->notNull()->defaultValue(false),
            'stimmrecht' => $this->boolean()->notNull()->defaultValue(true),
            'sortierung' => $this->smallInteger()->notNull()->defaultValue(0),
        ], $o);
        $this->createIndex('ux_vv_beitragssatz', 'vv_beitragssatz', ['space_id', 'art'], true);
        $this->addForeignKey('fk_vv_beitragssatz_space', 'vv_beitragssatz', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');

        $this->createTable('vv_mitglied', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'nr' => $this->integer()->notNull(),
            // antrag | aktiv | ausgetreten | abgelehnt | geloescht
            'status' => $this->string(20)->notNull()->defaultValue('aktiv'),
            'art' => $this->string(20)->notNull(),
            'vorname' => $this->string(100)->null(),
            'nachname' => $this->string(100)->null(),
            'organisation' => $this->string(200)->null(),
            'vertreten_durch' => $this->string(200)->null(),
            'strasse' => $this->string(200)->null(),
            'plz' => $this->string(10)->null(),
            'ort' => $this->string(100)->null(),
            'email' => $this->string(150)->null(),
            'telefon' => $this->string(50)->null(),
            'geburtsdatum' => $this->date()->null(),
            'user_id' => $this->integer()->null(),
            'antrag_am' => $this->date()->null(),
            'eintritt' => $this->date()->null(),
            'austritt' => $this->date()->null(),
            'austritt_grund' => $this->string(20)->null(),
            'beitrag_abweichend' => $this->integer()->null(),
            'zahlweise' => $this->string(20)->notNull()->defaultValue('ueberweisung'),
            'kontoinhaber' => $this->string(150)->null(),
            'iban' => $this->string(40)->null(),
            'bic' => $this->string(15)->null(),
            'mandat_ref' => $this->string(35)->null(),
            'mandat_datum' => $this->date()->null(),
            'mandat_genutzt' => $this->boolean()->notNull()->defaultValue(false),
            'bemerkung' => $this->text()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
            'updated_at' => $this->dateTime()->null(),
            'updated_by' => $this->integer()->null(),
        ], $o);
        $this->createIndex('ux_vv_mitglied_nr', 'vv_mitglied', ['space_id', 'nr'], true);
        $this->addForeignKey('fk_vv_mitglied_space', 'vv_mitglied', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_mitglied_user', 'vv_mitglied', 'user_id', 'user', 'id', 'SET NULL', 'CASCADE');

        // Kassenbuch: unveränderlich, Korrektur nur per Storno (Gegenbuchung)
        $this->createTable('vv_buchung', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'beleg_nr' => $this->string(20)->notNull(),
            'datum' => $this->date()->notNull(),
            // bank | bar
            'konto' => $this->string(10)->notNull(),
            // positiv Einnahme, negativ Ausgabe (Cent)
            'betrag' => $this->integer()->notNull(),
            'text' => $this->string(255)->notNull(),
            'partner' => $this->string(150)->null(),
            // ideell | vermoegen | zweck | wirtschaft | transit
            'sphaere' => $this->string(12)->notNull(),
            'kategorie' => $this->string(40)->notNull(),
            'mitglied_id' => $this->integer()->null(),
            'storno_von' => $this->integer()->null(),
            'storniert_durch' => $this->integer()->null(),
            'beleg_datei' => $this->string(255)->null(),
            'beleg_name' => $this->string(255)->null(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
        ], $o);
        $this->createIndex('ux_vv_buchung_beleg', 'vv_buchung', ['space_id', 'beleg_nr'], true);
        $this->createIndex('ix_vv_buchung_datum', 'vv_buchung', ['space_id', 'datum']);
        $this->addForeignKey('fk_vv_buchung_space', 'vv_buchung', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_buchung_mitglied', 'vv_buchung', 'mitglied_id', 'vv_mitglied', 'id', 'SET NULL', 'CASCADE');

        // Lastschrift-Sammler (eine XML-Datei für die Bank)
        $this->createTable('vv_lastschrift', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'msg_id' => $this->string(35)->notNull(),
            'einzug_am' => $this->date()->notNull(),
            'anzahl' => $this->integer()->notNull(),
            'summe' => $this->integer()->notNull(),
            'vorab_gesendet' => $this->integer()->notNull()->defaultValue(0),
            // vorbereitet | eingezogen | verworfen
            'status' => $this->string(12)->notNull()->defaultValue('vorbereitet'),
            'buchung_id' => $this->integer()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
        ], $o);
        $this->addForeignKey('fk_vv_lastschrift_space', 'vv_lastschrift', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');

        // Sollstellung: ein Beitrag je Mitglied und Jahr
        $this->createTable('vv_forderung', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'mitglied_id' => $this->integer()->notNull(),
            'jahr' => $this->smallInteger()->notNull(),
            'betrag' => $this->integer()->notNull(),
            'faellig' => $this->date()->notNull(),
            // offen | lastschrift | bezahlt | erlassen
            'status' => $this->string(12)->notNull()->defaultValue('offen'),
            'bezahlt_am' => $this->date()->null(),
            'buchung_id' => $this->integer()->null(),
            'lastschrift_id' => $this->integer()->null(),
            'mahnstufe' => $this->smallInteger()->notNull()->defaultValue(0),
            'gemahnt_am' => $this->date()->null(),
            'notiz' => $this->string(255)->null(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
            'updated_at' => $this->dateTime()->null(),
        ], $o);
        $this->createIndex('ux_vv_forderung', 'vv_forderung', ['mitglied_id', 'jahr'], true);
        $this->addForeignKey('fk_vv_forderung_space', 'vv_forderung', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_forderung_mitglied', 'vv_forderung', 'mitglied_id', 'vv_mitglied', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_forderung_buchung', 'vv_forderung', 'buchung_id', 'vv_buchung', 'id', 'SET NULL', 'CASCADE');
        $this->addForeignKey('fk_vv_forderung_lastschrift', 'vv_forderung', 'lastschrift_id', 'vv_lastschrift', 'id', 'SET NULL', 'CASCADE');

        // Kassenprüfung je Geschäftsjahr
        $this->createTable('vv_pruefung', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'jahr' => $this->smallInteger()->notNull(),
            'geprueft_am' => $this->date()->notNull(),
            'pruefer' => $this->string(255)->notNull(),
            'ergebnis' => $this->string(20)->notNull(),
            'bericht' => $this->text()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
        ], $o);
        $this->addForeignKey('fk_vv_pruefung_space', 'vv_pruefung', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');

        // Versammlungen und Sitzungen
        $this->createTable('vv_versammlung', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            // mv | amv | vorstand
            'art' => $this->string(12)->notNull(),
            'titel' => $this->string(200)->notNull(),
            'beginn' => $this->dateTime()->notNull(),
            'ort' => $this->string(255)->null(),
            // praesenz | virtuell | hybrid
            'form' => $this->string(12)->notNull()->defaultValue('praesenz'),
            'zugang' => $this->string(500)->null(),
            'tagesordnung' => $this->text()->notNull(),
            'einladung_text' => $this->text()->null(),
            'eingeladen_am' => $this->dateTime()->null(),
            'eingeladen_von' => $this->integer()->null(),
            'leitung' => $this->string(150)->null(),
            'protokollfuehrung' => $this->string(150)->null(),
            'anwesend' => $this->text()->null(),
            'gaeste' => $this->smallInteger()->null(),
            'protokoll' => $this->text()->null(),
            // entwurf | freigegeben
            'protokoll_status' => $this->string(12)->notNull()->defaultValue('entwurf'),
            'protokoll_freigegeben_am' => $this->dateTime()->null(),
            'protokoll_freigegeben_von' => $this->integer()->null(),
            'protokoll_versandt_am' => $this->dateTime()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
            'updated_at' => $this->dateTime()->null(),
            'updated_by' => $this->integer()->null(),
        ], $o);
        $this->addForeignKey('fk_vv_versammlung_space', 'vv_versammlung', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');

        // Versandnachweis (Einladung gilt als zugegangen, wenn an die letzte Adresse gerichtet – § 11 Abs. 2)
        $this->createTable('vv_versand', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            // einladung | protokoll | vorabinfo | mahnung | rundschreiben
            'anlass' => $this->string(20)->notNull(),
            'bezug_id' => $this->integer()->null(),
            'mitglied_id' => $this->integer()->null(),
            'user_id' => $this->integer()->null(),
            'email' => $this->string(150)->null(),
            'betreff' => $this->string(255)->notNull(),
            'ok' => $this->boolean()->notNull(),
            'gesendet_am' => $this->dateTime()->notNull(),
            'gesendet_von' => $this->integer()->null(),
        ], $o);
        $this->createIndex('ix_vv_versand', 'vv_versand', ['space_id', 'anlass', 'bezug_id']);
        $this->addForeignKey('fk_vv_versand_space', 'vv_versand', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_versand_mitglied', 'vv_versand', 'mitglied_id', 'vv_mitglied', 'id', 'SET NULL', 'CASCADE');

        // Änderungsprotokoll (wer hat wann was gemacht)
        $this->createTable('vv_log', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'zeit' => $this->dateTime()->notNull(),
            'user_id' => $this->integer()->null(),
            'aktion' => $this->string(40)->notNull(),
            'text' => $this->string(500)->null(),
        ], $o);
        $this->createIndex('ix_vv_log', 'vv_log', ['space_id', 'zeit']);
        $this->addForeignKey('fk_vv_log_space', 'vv_log', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        foreach (['vv_log', 'vv_versand', 'vv_versammlung', 'vv_pruefung', 'vv_forderung', 'vv_lastschrift', 'vv_buchung', 'vv_mitglied', 'vv_beitragssatz', 'vv_rolle'] as $t) {
            $this->dropTable($t);
        }
    }
}
