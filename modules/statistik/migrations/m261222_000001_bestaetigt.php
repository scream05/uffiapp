<?php

use yii\db\Migration;

/**
 * statistik_aufruf.bestaetigt: Hat der Browser nach der Seite auch deren Gestaltung geladen? Programme, die sich als Browser
 * ausgeben, holen meist nur die Seite. 1 = ja (zählt), 0 = nein (zählt nicht), NULL = Aufruf von vor der Umstellung (ungeprüft, zählt).
 */
class m261222_000001_bestaetigt extends Migration
{
    public function safeUp()
    {
        $this->addColumn('statistik_aufruf', 'bestaetigt', $this->boolean()->null()->defaultValue(null));
    }

    public function safeDown()
    {
        $this->dropColumn('statistik_aufruf', 'bestaetigt');
    }
}
