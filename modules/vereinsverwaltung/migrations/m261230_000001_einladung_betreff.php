<?php

use yii\db\Migration;

/** Betreff der Einladung speichern (Entwurf vor dem Versand); NULL = Vorlage */
class m261230_000001_einladung_betreff extends Migration
{
    public function safeUp()
    {
        $this->addColumn('vv_versammlung', 'einladung_betreff', $this->string(200)->null()->after('tagesordnung'));
    }

    public function safeDown()
    {
        $this->dropColumn('vv_versammlung', 'einladung_betreff');
    }
}
