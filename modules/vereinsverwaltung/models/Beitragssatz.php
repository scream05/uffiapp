<?php

namespace humhub\modules\vereinsverwaltung\models;

use yii\db\ActiveRecord;

class Beitragssatz extends ActiveRecord
{
    public static function tableName()
    {
        return 'vv_beitragssatz';
    }
}
