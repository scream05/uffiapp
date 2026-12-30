<?php

namespace humhub\modules\designwahl\controllers;

use humhub\components\access\ControllerAccess;
use humhub\components\Controller;
use humhub\modules\notification\models\Notification;
use Yii;

/**
 * Aktuelle Zähler des eigenen Kontos für die Zahl am App-Symbol (resources/kennzeichen/kennzeichen.js): ungesehene
 * Glockenmeldungen und ungelesene Unterhaltungen. Nur lesen, nichts wird als gesehen markiert.
 */
class KennzeichenController extends Controller
{
    /** Auch ohne Anmeldung erreichbar: Bei abgelaufener Sitzung kommt „null“ statt einer Weiterleitung zur Anmeldung */
    public $access = ControllerAccess::class;

    public function actionIndex()
    {
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        if (Yii::$app->user->isGuest) {
            return $this->asJson(null);
        }
        return $this->asJson([
            'meldungen' => (int)Notification::findUnseen()->count(),
            'unterhaltungen' => Yii::$app->getModule('mail')
                ? (int)\humhub\modules\mail\models\UserMessage::getNewMessageCount() : 0,
        ]);
    }
}
