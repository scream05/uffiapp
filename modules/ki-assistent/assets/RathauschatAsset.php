<?php

namespace humhub\modules\kiAssistent\assets;

use yii\web\AssetBundle;

/** Rathaus-Chat für Bürger (Knopf und Ansicht im Uffi-Fenster bzw. auf der Uffi-Seite) */
class RathauschatAsset extends AssetBundle
{
    public $sourcePath = '@ki-assistent/resources';
    public $css = ['rathauschat.css'];
    public $js = ['rathauschat.js'];
    public $depends = [ChatAsset::class];
}
