<?php

use yii\db\Migration;

class m261211_000001_nachbarn extends Migration
{
    public function safeUp()
    {
        // Ein Eintrag = ein Beitrag oder eine Veranstaltung einer Nachbargemeinde bei Heimat-Info
        $this->createTable('nachbar_eintrag', [
            'id' => $this->primaryKey(),
            'hi_id' => $this->string(36)->notNull(),
            'gemeinde' => $this->string(60)->notNull(),
            'typ' => $this->string(20)->notNull(),
            'art' => $this->string(20)->notNull(),
            'titel' => $this->string(255)->notNull(),
            'anriss' => $this->text()->null(),
            'absender' => $this->string(255)->null(),
            'kategorie' => $this->string(100)->null(),
            'ort' => $this->string(255)->null(),
            'beginn' => $this->dateTime()->null(),
            'ende' => $this->dateTime()->null(),
            'anhaenge' => $this->text()->null(),
            'erstellt' => $this->dateTime()->notNull(),
            'abgerufen' => $this->dateTime()->notNull(),
        ], 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->createIndex('ux_nachbar_eintrag_hi', 'nachbar_eintrag', 'hi_id', true);
        $this->createIndex('idx_nachbar_eintrag_erstellt', 'nachbar_eintrag', ['gemeinde', 'erstellt']);
        $this->createIndex('idx_nachbar_eintrag_beginn', 'nachbar_eintrag', 'beginn');
    }

    public function safeDown()
    {
        $this->dropTable('nachbar_eintrag');
    }
}
