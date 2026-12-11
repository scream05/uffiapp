<?php

use yii\db\Migration;

class m261211_000002_nachbarnhelfen extends Migration
{
    public function safeUp()
    {
        // Ein Eintrag = ein Gesuch („suche“) oder Angebot („biete“). Keine Adresse, nur Ortsteil.
        $this->createTable('nh_eintrag', [
            'id' => $this->primaryKey(),
            'art' => $this->string(10)->notNull(),
            'kategorie' => $this->string(20)->notNull(),
            'text' => $this->string(400)->notNull(),
            'wann' => $this->string(20)->notNull(),
            'datum' => $this->date()->null(),
            'ortsteil' => $this->string(40)->notNull(),
            'fuer_andere' => $this->boolean()->notNull()->defaultValue(0),
            'status' => $this->string(10)->notNull()->defaultValue('offen'),
            'laeuft_bis' => $this->date()->notNull(),
            'erledigt_am' => $this->dateTime()->null(),
            'created_by' => $this->integer()->notNull(),
            'created_at' => $this->dateTime()->notNull(),
        ], 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->createIndex('idx_nh_eintrag_liste', 'nh_eintrag', ['status', 'laeuft_bis']);
        $this->createIndex('idx_nh_eintrag_user', 'nh_eintrag', 'created_by');

        // Meldung eines Eintrags an die Koordination
        $this->createTable('nh_meldung', [
            'id' => $this->primaryKey(),
            'eintrag_id' => $this->integer()->notNull(),
            'user_id' => $this->integer()->notNull(),
            'grund' => $this->string(300)->notNull(),
            'created_at' => $this->dateTime()->notNull(),
        ], 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addForeignKey('fk_nh_meldung_eintrag', 'nh_meldung', 'eintrag_id', 'nh_eintrag', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('ux_nh_meldung', 'nh_meldung', ['eintrag_id', 'user_id'], true);
    }

    public function safeDown()
    {
        $this->dropTable('nh_meldung');
        $this->dropTable('nh_eintrag');
    }
}
