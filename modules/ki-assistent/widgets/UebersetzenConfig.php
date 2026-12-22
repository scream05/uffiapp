<?php

namespace humhub\modules\kiAssistent\widgets;

use humhub\components\Widget;
use humhub\helpers\Html;
use humhub\modules\kiAssistent\assets\UebersetzenAsset;
use Yii;
use yii\helpers\Url;

/** Beschriftungen und Adressen für resources/uebersetzen.js; nur eingebunden, wenn die Sprache nicht Deutsch ist */
class UebersetzenConfig extends Widget
{
    public function run()
    {
        UebersetzenAsset::register($this->view);
        $t = fn($s) => Yii::t('KiAssistentModule.base', $s);
        return Html::tag('div', '', [
            'id' => 'ki-uebersetzen-cfg',
            'style' => 'display:none',
            'data-url' => Url::to(['/ki-assistent/uebersetzung/text']),
            'data-age-url' => Url::to(['/ki-assistent/chat/confirm-age']),
            'data-widerruf-url' => Url::to(['/ki-assistent/chat/widerrufen']),
            'data-labels' => json_encode([
                'uebersetzen' => $t('Übersetzen'),
                'original' => $t('Original anzeigen'),
                'laedt' => $t('Wird übersetzt …'),
                'hinweis' => $t('Maschinell übersetzt (KI), Fehler möglich'),
                'widerrufen' => $t('Einwilligung widerrufen'),
                'widerrufenOk' => $t('Einwilligung widerrufen. Vor der nächsten Übersetzung fragen wir dich wieder.'),
                'fehler' => $t('Die Übersetzung hat nicht geklappt. Bitte versuch es später noch einmal.'),
                'alter' => Yii::t('KiAssistentModule.base', 'Die Übersetzung nutzt die KI {anbieter}. Dafür wird der Text dieses Inhalts an {firma} übermittelt, eine Verarbeitung in den USA ist möglich. Die Einwilligung gilt nur für das Übersetzen. Du kannst sie jederzeit unter einem übersetzten Text widerrufen. Bist du mindestens 18 Jahre alt und damit einverstanden?', [
                    'anbieter' => Yii::$app->getModule('ki-assistent')->getAnbieterName(),
                    'firma' => Yii::$app->getModule('ki-assistent')->getAnbieterFirma(),
                ]),
            ], JSON_UNESCAPED_UNICODE),
        ]);
    }
}
