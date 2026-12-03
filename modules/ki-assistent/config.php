<?php

use humhub\modules\kiAssistent\Events;
use humhub\widgets\LayoutAddons;
use humhub\widgets\TopMenu;

return [
    'id' => 'ki-assistent',
    'class' => 'humhub\modules\kiAssistent\Module',
    'namespace' => 'humhub\modules\kiAssistent',
    'consoleControllerMap' => [
        'rathauschat' => 'humhub\modules\kiAssistent\commands\RathauschatController',
    ],
    'events' => [
        ['class' => TopMenu::class, 'event' => TopMenu::EVENT_INIT, 'callback' => [Events::class, 'onTopMenuInit']],
        ['class' => \humhub\modules\admin\widgets\AdminMenu::class, 'event' => \humhub\modules\admin\widgets\AdminMenu::EVENT_INIT, 'callback' => [Events::class, 'onAdminMenuInit']],
        ['class' => \humhub\modules\space\widgets\Menu::class, 'event' => \humhub\modules\space\widgets\Menu::EVENT_INIT, 'callback' => [Events::class, 'onSpaceMenuInit']],
        ['class' => LayoutAddons::class, 'event' => LayoutAddons::EVENT_BEFORE_RUN, 'callback' => [Events::class, 'onLayoutAddons']],
        // Täglicher HumHub-Cron: Bewertungen nach 180 Tagen löschen
        ['class' => 'humhub\commands\CronController', 'event' => 'daily', 'callback' => [Events::class, 'onCronDaily']],
        // Stündlich: ausgefüllte Formular-PDFs nach einer Stunde löschen (nicht erst beim nächsten Formular)
        ['class' => 'humhub\commands\CronController', 'event' => 'hourly', 'callback' => [Events::class, 'onCronHourly']],
        // Kontolöschung: Rathaus-Chat-Gespräche des Kontos löschen, Mitarbeitenden-Bezug entfernen
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeSoftDelete', 'callback' => [Events::class, 'onUserLoeschen']],
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeDelete', 'callback' => [Events::class, 'onUserLoeschen']],
    ],
];
