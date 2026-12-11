<?php

use humhub\modules\nachbarnhelfen\Events;
use humhub\modules\space\widgets\Menu;

return [
    'id' => 'nachbarnhelfen',
    'class' => 'humhub\modules\nachbarnhelfen\Module',
    'namespace' => 'humhub\modules\nachbarnhelfen',
    'events' => [
        ['class' => Menu::class, 'event' => Menu::EVENT_INIT, 'callback' => [Events::class, 'onSpaceMenuInit']],
        ['class' => Menu::class, 'event' => Menu::EVENT_RUN, 'callback' => [Events::class, 'onSpaceMenuRun']],
        // Kontolöschung: eigene Einträge und Meldungen entfernen
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeSoftDelete', 'callback' => [Events::class, 'onUserLoeschen']],
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeDelete', 'callback' => [Events::class, 'onUserLoeschen']],
    ],
];
