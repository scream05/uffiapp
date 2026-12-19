<?php

namespace humhub\modules\kiAssistent\assets;

use yii\web\AssetBundle;

/** Chat-Logik und -Aussehen, gemeinsam für Chat-Seite und Chatfenster */
class ChatAsset extends AssetBundle
{
    public $sourcePath = '@ki-assistent/resources';
    public $css = ['ki-chat.css'];
    public $js = ['ki-chat.js'];
    public $depends = ['humhub\assets\AppAsset'];

    /** Bild des Assistenten: eigenes aus dem Gemeinde-Profil (gemeinden/<slug>/assistent.svg), sonst der Uffenheimer Löwe */
    public static function avatarUrl(\yii\web\View $view): string
    {
        $eigen = \humhub\modules\designwahl\components\Gemeinde::assistentBild();
        if ($eigen !== null) {
            return \Yii::$app->assetManager->publish($eigen)[1];
        }
        return self::register($view)->baseUrl . '/avatar.svg';
    }
}
