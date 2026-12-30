<?php

namespace humhub\modules\designwahl\assets;

use yii\helpers\Url;
use yii\web\AssetBundle;

/** Zahl am Symbol der Web-App bei geöffneter Seite nachführen, Push-Anmeldung vom Server bestätigen lassen (angemeldete Besucher) */
class KennzeichenAsset extends AssetBundle
{
    public $sourcePath = '@designwahl/resources/kennzeichen';
    public $js = ['kennzeichen.js', 'push-bestaetigung.js'];
    public $depends = ['humhub\assets\AppAsset'];

    public static function register($view)
    {
        $view->registerJsConfig('designwahl.kennzeichen', ['url' => Url::to(['/designwahl/kennzeichen/index'])]);
        return parent::register($view);
    }
}
