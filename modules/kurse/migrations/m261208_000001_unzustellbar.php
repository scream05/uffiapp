<?php

use yii\db\Migration;

/** Rückläufer an der Anmeldung vermerken (Teilnehmerliste zeigt „Mail kam zurück“, bis Adresse geändert oder Mail erneut gesendet) */
class m261208_000001_unzustellbar extends Migration
{
    public function safeUp()
    {
        $this->addColumn('kurs_anmeldung', 'unzustellbar_am', $this->dateTime()->null());
        $this->addColumn('kurs_anmeldung', 'unzustellbar_grund', $this->string(255)->null());
    }

    public function safeDown()
    {
        $this->dropColumn('kurs_anmeldung', 'unzustellbar_grund');
        $this->dropColumn('kurs_anmeldung', 'unzustellbar_am');
    }
}
