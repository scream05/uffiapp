<?php

use yii\db\Migration;

/** Verknüpfung Mitglied ↔ Plattform-Konto entfernt (Wunsch des Vorstands, 08.12.2026): Spalte und Fremdschlüssel weg */
class m261208_000001_mitglied_ohne_konto extends Migration
{
    public function safeUp()
    {
        $this->dropForeignKey('fk_vv_mitglied_user', 'vv_mitglied');
        $this->dropColumn('vv_mitglied', 'user_id');
    }

    public function safeDown()
    {
        $this->addColumn('vv_mitglied', 'user_id', $this->integer()->null());
        $this->addForeignKey('fk_vv_mitglied_user', 'vv_mitglied', 'user_id', 'user', 'id', 'SET NULL', 'CASCADE');
    }
}
