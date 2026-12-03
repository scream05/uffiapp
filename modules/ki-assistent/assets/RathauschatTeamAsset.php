<?php

namespace humhub\modules\kiAssistent\assets;

use yii\web\AssetBundle;

/** Rathaus-Chat für Mitarbeitende (Seite „Anfragen“ im Space „Rathaus-Chat“) */
class RathauschatTeamAsset extends AssetBundle
{
    public $sourcePath = '@ki-assistent/resources';
    public $css = ['rathauschat.css'];
    public $js = ['rathauschat-team.js'];
    public $depends = ['humhub\assets\AppAsset'];
}
