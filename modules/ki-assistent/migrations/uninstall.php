<?php

use yii\db\Migration;

class uninstall extends Migration
{
    public function up()
    {
        $this->dropTable('ki_feedback');
        $this->dropTable('ki_uebersetzung');
        $this->dropTable('rc_nachricht');
        $this->dropTable('rc_gespraech');
        $this->dropTable('rc_anwesenheit');
    }

    public function down()
    {
        return false;
    }
}
