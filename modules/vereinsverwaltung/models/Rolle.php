<?php

namespace humhub\modules\vereinsverwaltung\models;

use humhub\modules\user\models\User;
use yii\db\ActiveRecord;

class Rolle extends ActiveRecord
{
    public static function tableName()
    {
        return 'vv_rolle';
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }
}
