<?php

use humhub\modules\content\widgets\WallEntryAddons;
use humhub\modules\maengelmelder\Events;
use humhub\modules\space\widgets\Menu;

return [
    'id' => 'maengelmelder',
    'class' => 'humhub\modules\maengelmelder\Module',
    'namespace' => 'humhub\modules\maengelmelder',
    'consoleControllerMap' => [
        'bauhof' => 'humhub\modules\maengelmelder\commands\BauhofController',
    ],
    'events' => [
        // Datenschutz: Namen der Meldenden nur für Bauhof und Admins (components/Anonym)
        ['class' => \yii\web\Application::class, 'event' => \yii\web\Application::EVENT_BEFORE_REQUEST, 'callback' => [Events::class, 'onBeforeRequest']],
        ['class' => \yii\base\Application::class, 'event' => \yii\base\Application::EVENT_BEFORE_REQUEST, 'callback' => [Events::class, 'onJedeAnwendung']],
        ['class' => 'humhub\modules\stream\models\StreamQuery', 'event' => 'afterFilter', 'callback' => ['humhub\modules\maengelmelder\components\Anonym', 'onStreamAfterFilter']],
        ['class' => 'humhub\modules\notification\models\Notification', 'event' => 'beforeInsert', 'callback' => ['humhub\modules\maengelmelder\components\Anonym', 'onBenachrichtigung']],
        // Kontolöschung: Kontaktdaten/Telefonnummer, „Betrifft mich auch“; Absender im Bauhof-Verlauf anonymisieren
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeSoftDelete', 'callback' => [Events::class, 'onUserLoeschen']],
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeDelete', 'callback' => [Events::class, 'onUserLoeschen']],
        // WhatsApp-Nachrichten von Bauhof-Mitarbeitern (Klassen als Text: WhatsApp-Modul evtl. noch nicht geladen)
        ['class' => 'humhub\modules\whatsapp\components\Verarbeitung', 'event' => 'empfangen',
            'callback' => ['humhub\modules\maengelmelder\components\Bauhof', 'onEmpfangen']],
        ['class' => 'humhub\modules\whatsapp\components\Verarbeitung', 'event' => 'empfangen',
            'callback' => ['humhub\modules\maengelmelder\components\Buergerinfo', 'onEmpfangen']],
        ['class' => 'humhub\modules\whatsapp\components\Verarbeitung', 'event' => 'status',
            'callback' => ['humhub\modules\maengelmelder\components\Bauhof', 'onStatus']],
        ['class' => Menu::class, 'event' => Menu::EVENT_INIT, 'callback' => [Events::class, 'onSpaceMenuInit']],
        // Gäste: kein Stream im Mängelmelder (nur Melden + Karte)
        ['class' => Menu::class, 'event' => Menu::EVENT_RUN, 'callback' => [Events::class, 'onSpaceMenuRun']],
        ['class' => 'humhub\modules\space\controllers\SpaceController', 'event' => 'beforeAction', 'callback' => [Events::class, 'onSpaceBeforeAction']],
        ['class' => WallEntryAddons::class, 'event' => WallEntryAddons::EVENT_INIT, 'callback' => [Events::class, 'onWallEntryAddonsInit']],
        // Übersicht: Mängel nur für Bauhof und Admins (Einstellung „In Übersicht anzeigen“ für alle anderen fest aus)
        ['class' => 'humhub\modules\space\models\Membership', 'event' => 'beforeInsert', 'callback' => [Events::class, 'onMitgliedschaftSpeichern']],
        ['class' => 'humhub\modules\space\models\Membership', 'event' => 'beforeUpdate', 'callback' => [Events::class, 'onMitgliedschaftSpeichern']],
        ['class' => 'humhub\modules\space\widgets\HeaderControlsMenu', 'event' => 'run', 'callback' => [Events::class, 'onHeaderControlsRun']],
    ],
];
