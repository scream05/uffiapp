<?php

use yii\db\Migration;

/** Versammlungen mit eigener Bezeichnung (z. B. Gründungsversammlung) und wählbarem Teilnehmerkreis */
class m261207_000002_versammlung_eigene extends Migration
{
    public function safeUp()
    {
        // nur bei art = sonstige: frei gewählte Bezeichnung
        $this->addColumn('vv_versammlung', 'art_name', $this->string(100)->null()->after('art'));
        // nur bei art = sonstige: mitglieder | vorstand
        $this->addColumn('vv_versammlung', 'kreis', $this->string(12)->null()->after('art_name'));
    }

    public function safeDown()
    {
        $this->dropColumn('vv_versammlung', 'kreis');
        $this->dropColumn('vv_versammlung', 'art_name');
    }
}
