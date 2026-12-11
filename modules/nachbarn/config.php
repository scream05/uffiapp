<?php

use humhub\modules\nachbarn\Events;
use humhub\modules\space\widgets\Menu;

return [
    'id' => 'nachbarn',
    'class' => 'humhub\modules\nachbarn\Module',
    'namespace' => 'humhub\modules\nachbarn',
    'consoleControllerMap' => [
        'nachbarn' => 'humhub\modules\nachbarn\commands\NachbarnController',
    ],
    'events' => [
        ['class' => Menu::class, 'event' => Menu::EVENT_INIT, 'callback' => [Events::class, 'onSpaceMenuInit']],
        ['class' => Menu::class, 'event' => Menu::EVENT_RUN, 'callback' => [Events::class, 'onSpaceMenuRun']],
    ],
];
