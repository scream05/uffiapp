<?php

namespace humhub\modules\audioguide;

use Yii;

class Events
{
    /** /audioguide = Start und Schatzbuch, /audioguide/<nr> = Station (Adresse auf dem QR-Code) */
    public static function onBeforeRequest($event)
    {
        try {
            Yii::$app->urlManager->addRules([
                'audioguide' => 'audioguide/station/start',
                'audioguide/<nr:\d{1,2}>' => 'audioguide/station/index',
            ], false);
        } catch (\Throwable $e) {
            Yii::error($e, 'audioguide');
        }
    }
}
