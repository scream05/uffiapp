<?php

use yii\db\Migration;

/** Von Admins korrigierte Bekanntmachungen: wer/wann und der ursprünglich erkannte Titel (zum Wiederfinden beim erneuten Auslesen) */
class m261222_000001_bekanntmachung_bearbeiten extends Migration
{
    public function safeUp()
    {
        $this->addColumn('mb_bekanntmachung', 'ki_titel', $this->string(300)->null());
        $this->addColumn('mb_bekanntmachung', 'bearbeitet_am', $this->dateTime()->null());
        $this->addColumn('mb_bekanntmachung', 'bearbeitet_von', $this->integer()->null());
    }

    public function safeDown()
    {
        $this->dropColumn('mb_bekanntmachung', 'bearbeitet_von');
        $this->dropColumn('mb_bekanntmachung', 'bearbeitet_am');
        $this->dropColumn('mb_bekanntmachung', 'ki_titel');
    }
}
