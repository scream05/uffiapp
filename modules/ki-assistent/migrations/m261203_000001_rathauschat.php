<?php

use yii\db\Migration;

/**
 * Rathaus-Chat: Bürger schreiben aus Uffi heraus direkt mit Mitarbeitenden der Stadt (Rolle „RathausChat“).
 * Gespräche werden 30 Tage nach der letzten Nachricht gelöscht (Events::onCronDaily).
 */
class m261203_000001_rathauschat extends Migration
{
    public function safeUp()
    {
        $opt = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
        $this->createTable('rc_gespraech', [
            'id' => $this->primaryKey(),
            'token_hash' => $this->char(64)->notNull(),          // SHA-256 des Browser-Schlüssels, der Schlüssel selbst nur im Browser
            'user_id' => $this->integer()->null(),               // angemeldete Bürger, sonst Gast
            'name' => $this->string(80)->notNull(),
            'email' => $this->string(190)->null(),               // freiwillig: Bescheid, wenn eine Antwort kommt
            'stelle' => $this->string(30)->notNull(),
            'status' => $this->string(15)->notNull(),            // wartend | aktiv | nachricht | beantwortet | geschlossen
            'mitarbeiter_id' => $this->integer()->null(),
            'ki_erlaubt' => $this->boolean()->notNull()->defaultValue(0), // KI-Einwilligung beim Start (Uffi-Antworten, Vorschläge)
            'sprache' => $this->string(8)->notNull()->defaultValue('de'),
            'created_at' => $this->dateTime()->notNull(),
            'angenommen_at' => $this->dateTime()->null(),
            'geschlossen_at' => $this->dateTime()->null(),
            'letzte_aktivitaet' => $this->dateTime()->notNull(),
            'buerger_gesehen_at' => $this->dateTime()->null(),   // letzter Abruf durch den Bürger (Mail nur, wenn er nicht da ist)
            'mail_at' => $this->dateTime()->null(),
        ], $opt);
        $this->createIndex('ux_rc_gespraech_token', 'rc_gespraech', 'token_hash', true);
        $this->createIndex('ix_rc_gespraech_status', 'rc_gespraech', ['status', 'stelle', 'created_at']);
        $this->createIndex('ix_rc_gespraech_aktiv', 'rc_gespraech', 'letzte_aktivitaet');

        $this->createTable('rc_nachricht', [
            'id' => $this->primaryKey(),
            'gespraech_id' => $this->integer()->notNull(),
            'von' => $this->string(10)->notNull(),               // buerger | team | ki | system
            'user_id' => $this->integer()->null(),
            'text' => $this->text()->notNull(),
            'created_at' => $this->dateTime()->notNull(),
        ], $opt);
        $this->createIndex('ix_rc_nachricht_gespraech', 'rc_nachricht', ['gespraech_id', 'id']);
        $this->addForeignKey('fk_rc_nachricht_gespraech', 'rc_nachricht', 'gespraech_id', 'rc_gespraech', 'id', 'CASCADE', 'CASCADE');

        $this->createTable('rc_anwesenheit', [
            'user_id' => $this->integer()->notNull(),
            'status' => $this->string(10)->notNull(),            // da | pause
            'zuletzt' => $this->dateTime()->notNull(),
            'PRIMARY KEY(user_id)',
        ], $opt);
    }

    public function safeDown()
    {
        $this->dropTable('rc_nachricht');
        $this->dropTable('rc_gespraech');
        $this->dropTable('rc_anwesenheit');
    }
}
