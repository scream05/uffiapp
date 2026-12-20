<?php

use yii\db\Migration;

/**
 * Anmeldung zu Sitzungen per Link (ohne Konto): Vorname, Name, Begleitpersonen, freiwillig E-Mail.
 * Anmeldungen werden 30 Tage nach der Sitzung automatisch gelöscht (Events::onCronDaily).
 */
class m261220_000001_anmeldung extends Migration
{
    public function safeUp()
    {
        $o = $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;

        $this->addColumn('vv_versammlung', 'anmeldung_aktiv', $this->boolean()->notNull()->defaultValue(0));
        // geheimer Teil des öffentlichen Anmeldelinks; neu erzeugen macht alte Links ungültig
        $this->addColumn('vv_versammlung', 'anmeldung_token', $this->string(64)->null());
        $this->addColumn('vv_versammlung', 'anmeldung_bis', $this->dateTime()->null());
        // Höchstzahl Personen einschließlich Begleitung, NULL = unbegrenzt
        $this->addColumn('vv_versammlung', 'anmeldung_max', $this->smallInteger()->null());
        $this->createIndex('ux_vv_versammlung_anmeldung_token', 'vv_versammlung', 'anmeldung_token', true);

        $this->createTable('vv_anmeldung', [
            'id' => $this->primaryKey(),
            'space_id' => $this->integer()->notNull(),
            'versammlung_id' => $this->integer()->notNull(),
            'vorname' => $this->string(100)->notNull(),
            'nachname' => $this->string(100)->notNull(),
            'begleitung' => $this->smallInteger()->notNull()->defaultValue(0),
            'email' => $this->string(255)->null(),
            // persönlicher Link zum Ändern/Abmelden (nur mit E-Mail verschickt)
            'token' => $this->string(64)->notNull(),
            // link | hand
            'quelle' => $this->string(8)->notNull()->defaultValue('link'),
            'created_at' => $this->dateTime()->notNull(),
            'created_by' => $this->integer()->null(),
            'updated_at' => $this->dateTime()->null(),
        ], $o);
        $this->createIndex('ux_vv_anmeldung_token', 'vv_anmeldung', 'token', true);
        $this->createIndex('ix_vv_anmeldung_versammlung', 'vv_anmeldung', 'versammlung_id');
        $this->addForeignKey('fk_vv_anmeldung_versammlung', 'vv_anmeldung', 'versammlung_id', 'vv_versammlung', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_vv_anmeldung_space', 'vv_anmeldung', 'space_id', 'space', 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        $this->dropTable('vv_anmeldung');
        $this->dropIndex('ux_vv_versammlung_anmeldung_token', 'vv_versammlung');
        foreach (['anmeldung_max', 'anmeldung_bis', 'anmeldung_token', 'anmeldung_aktiv'] as $s) {
            $this->dropColumn('vv_versammlung', $s);
        }
    }
}
