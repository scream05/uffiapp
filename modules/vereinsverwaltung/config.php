<?php

use humhub\commands\CronController;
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
        ['class' => CronController::class, 'event' => CronController::EVENT_ON_DAILY_RUN, 'callback' => [Events::class, 'onCronDaily']],
    ],
];
