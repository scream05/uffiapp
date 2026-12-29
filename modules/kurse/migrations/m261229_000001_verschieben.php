<?php

use yii\db\Migration;

/**
 * Teilnehmer in einen anderen Kurs verschieben: warteliste_ab = Zeitpunkt für die Reihenfolge der Warteliste (sonst zählt
 * bestaetigt_am; das bleibt als Nachweis der E-Mail-Bestätigung unverändert), verschoben_aus = bisheriger Kurs (ohne
 * Fremdschlüssel, der alte Kurs darf gelöscht werden).
 */
class m261229_000001_verschieben extends Migration
{
    public function safeUp()
    {
        $this->addColumn('kurs_anmeldung', 'warteliste_ab', $this->dateTime()->null());
        $this->addColumn('kurs_anmeldung', 'verschoben_am', $this->dateTime()->null());
        $this->addColumn('kurs_anmeldung', 'verschoben_aus', $this->integer()->null());
    }

    public function safeDown()
    {
        $this->dropColumn('kurs_anmeldung', 'verschoben_aus');
        $this->dropColumn('kurs_anmeldung', 'verschoben_am');
        $this->dropColumn('kurs_anmeldung', 'warteliste_ab');
    }
}
