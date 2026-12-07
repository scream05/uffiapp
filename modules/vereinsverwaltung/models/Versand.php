<?php

namespace humhub\modules\vereinsverwaltung\models;

use yii\db\ActiveRecord;

class Versand extends ActiveRecord
{
    public static function tableName()
    {
        return 'vv_versand';
    }
}
