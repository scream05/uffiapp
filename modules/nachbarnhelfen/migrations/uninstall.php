<?php

use yii\db\Migration;

class uninstall extends Migration
{
    public function up()
    {
        $this->dropTable('nh_meldung');
        $this->dropTable('nh_eintrag');
    }

    public function down()
    {
        return false;
    }
}
