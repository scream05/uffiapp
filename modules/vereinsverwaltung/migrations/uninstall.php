<?php

use yii\db\Migration;

class uninstall extends Migration
{
    public function up()
    {
        foreach (['vv_anmeldung', 'vv_log', 'vv_versand', 'vv_versammlung', 'vv_pruefung', 'vv_forderung', 'vv_lastschrift', 'vv_buchung', 'vv_mitglied', 'vv_beitragssatz', 'vv_rolle'] as $t) {
            $this->dropTable($t);
        }
    }

    public function down()
    {
        return false;
    }
}
