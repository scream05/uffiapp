<?php

namespace humhub\modules\vereinsverwaltung\models;

use yii\db\ActiveRecord;

/** Ein Lastschrift-Sammler (eine Datei für die Bank) */
class Lastschrift extends ActiveRecord
{
    public static function tableName()
    {
        return 'vv_lastschrift';
    }

    public function getForderungen()
    {
        return $this->hasMany(Forderung::class, ['lastschrift_id' => 'id']);
    }
}
