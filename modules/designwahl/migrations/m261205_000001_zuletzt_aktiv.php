<?php

use yii\db\Migration;

/**
 * Zuletzt aktiv je Konto: nur Konto-Nr. und Zeitpunkt der letzten Nutzung (wird überschrieben, höchstens alle 5 Min.).
 * Sichtbar nur in Administration → Benutzer. Gelöscht mit dem Konto (Fremdschlüssel bzw. beforeSoftDelete).
 */
class m261205_000001_zuletzt_aktiv extends Migration
{
    public function safeUp()
    {
        $this->createTable('designwahl_zuletzt_aktiv', [
            'user_id' => $this->integer()->notNull(),
            'zeit' => $this->dateTime()->notNull(),
        ], 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addPrimaryKey('pk_designwahl_zuletzt_aktiv', 'designwahl_zuletzt_aktiv', 'user_id');
        $this->addForeignKey('fk_designwahl_zuletzt_aktiv_user', 'designwahl_zuletzt_aktiv', 'user_id', 'user', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('idx_designwahl_zuletzt_aktiv_zeit', 'designwahl_zuletzt_aktiv', 'zeit');
    }

    public function safeDown()
    {
        $this->dropTable('designwahl_zuletzt_aktiv');
    }
}
