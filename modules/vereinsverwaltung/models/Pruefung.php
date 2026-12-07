<?php

namespace humhub\modules\vereinsverwaltung\models;

use yii\db\ActiveRecord;

/** Prüfvermerk der Kassenprüfung (§ 14 der Satzung) */
class Pruefung extends ActiveRecord
{
    public const ERGEBNIS = [
        'ohne' => 'ohne Beanstandungen',
        'hinweise' => 'mit Hinweisen',
        'beanstandet' => 'mit Beanstandungen',
    ];

    public static function tableName()
    {
        return 'vv_pruefung';
    }
}
