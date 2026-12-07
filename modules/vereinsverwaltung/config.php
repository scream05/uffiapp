<?php

use humhub\modules\space\widgets\Menu;
use humhub\modules\vereinsverwaltung\Events;

return [
    'id' => 'vereinsverwaltung',
    'class' => 'humhub\modules\vereinsverwaltung\Module',
    'namespace' => 'humhub\modules\vereinsverwaltung',
    'consoleControllerMap' => [
        'vereinsverwaltung' => 'humhub\modules\vereinsverwaltung\commands\VereinsverwaltungController',
    ],
    'events' => [
        ['class' => Menu::class, 'event' => Menu::EVENT_INIT, 'callback' => [Events::class, 'onSpaceMenuInit']],
    ],
];
