<?php

use yii\db\Migration;

/**
 * Handynummer der Bauhof-Mitarbeiter optional: Solange der Bauhof-Messenger aus ist (seit 04.12.2026),
 * werden keine Nummern gespeichert. Wer den Messenger wieder einschaltet, trägt die Nummern neu ein
 * (mit neuer Einwilligung).
 */
class m261207_000001_mitarbeiter_ohne_nummer extends Migration
{
    public function safeUp()
    {
        $this->alterColumn('bauhof_mitarbeiter', 'telefon', $this->string(32)->null());
    }

    public function safeDown()
    {
        $this->update('bauhof_mitarbeiter', ['telefon' => new \yii\db\Expression("CONCAT('0', id)")], ['telefon' => null]);
        $this->alterColumn('bauhof_mitarbeiter', 'telefon', $this->string(32)->notNull());
    }
}
