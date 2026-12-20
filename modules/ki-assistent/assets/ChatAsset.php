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
            // Als data-URI statt publish(): einzelne Dateien veröffentlicht der AssetManager der Gemeinde-Instanzen in einen
            // falschen Unterordner (/data/assets/data/assets/…, 404); das SVG ist klein und wird ohnehin überall gebraucht
            return 'data:image/svg+xml;base64,' . base64_encode((string)file_get_contents($eigen));
        }
        return self::register($view)->baseUrl . '/avatar.svg';
    }
}
