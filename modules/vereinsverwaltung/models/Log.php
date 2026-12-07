<?php

namespace humhub\modules\vereinsverwaltung\models;

use yii\db\ActiveRecord;

class Log extends ActiveRecord
{
    public static function tableName()
    {
        return 'vv_log';
    }
}
