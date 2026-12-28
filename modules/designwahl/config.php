<?php

use humhub\modules\designwahl\Events;
use humhub\modules\user\widgets\AccountTopMenu;
use humhub\widgets\LayoutAddons;
use humhub\widgets\FooterMenu;
use humhub\widgets\TopMenu;
use yii\web\Application;

return [
    'id' => 'designwahl',
    'class' => 'humhub\modules\designwahl\Module',
    'namespace' => 'humhub\modules\designwahl',
    'consoleControllerMap' => [
        'designwahl' => 'humhub\modules\designwahl\commands\DesignwahlController',
    ],
    'events' => [
        ['class' => AccountTopMenu::class, 'event' => AccountTopMenu::EVENT_INIT, 'callback' => [Events::class, 'onAccountTopMenuInit']],
        ['class' => \humhub\modules\user\widgets\AccountMenu::class, 'event' => 'init', 'callback' => [Events::class, 'onAccountMenuInit']],
        ['class' => Application::class, 'event' => Application::EVENT_BEFORE_REQUEST, 'callback' => [Events::class, 'onBeforeRequest']],
        // Übersetzungen auch in der Konsole (Warteschlange) – Ereignis der gemeinsamen Basisklasse
        ['class' => \yii\base\Application::class, 'event' => \yii\base\Application::EVENT_BEFORE_REQUEST, 'callback' => [Events::class, 'uebersetzungenRegistrieren']],
        ['class' => Application::class, 'event' => Application::EVENT_BEFORE_ACTION, 'callback' => [Events::class, 'onAppBeforeAction']],
        ['class' => FooterMenu::class, 'event' => FooterMenu::EVENT_INIT, 'callback' => [Events::class, 'onFooterMenuInit']],
        ['class' => TopMenu::class, 'event' => TopMenu::EVENT_RUN, 'callback' => [Events::class, 'onTopMenuRun']],
        // Klasse als Text: das Kalendermodul ist beim Laden dieser Konfiguration evtl. noch nicht registriert
        ['class' => 'humhub\modules\calendar\widgets\CalendarTypeLegend', 'event' => 'afterRun', 'callback' => [Events::class, 'onCalendarTypeLegend']],
        ['class' => 'humhub\modules\calendar\widgets\CalendarFilterBar', 'event' => 'beforeRun', 'callback' => [Events::class, 'onCalendarFilterBar']],
        ['class' => 'humhub\modules\calendar\widgets\FullCalendar', 'event' => 'beforeRun', 'callback' => [Events::class, 'onFullCalendar']],
        ['class' => 'humhub\components\Controller', 'event' => 'beforeAction', 'callback' => [Events::class, 'onControllerBeforeAction']],
        ['class' => 'humhub\components\Controller', 'event' => 'afterAction', 'callback' => [Events::class, 'onControllerAfterAction']],
        // Startseite im neuen Design: Termine nicht im Beitragsstrom und nicht in der Seitenleiste – dafür „Was steht an?“
        ['class' => 'humhub\modules\dashboard\stream\DashboardStreamQuery', 'event' => 'afterFilter', 'callback' => [Events::class, 'onDashboardStreamFilter']],
        ['class' => 'humhub\modules\dashboard\widgets\Sidebar', 'event' => 'run', 'callback' => [Events::class, 'onDashboardSidebarRun']],
        ['class' => 'humhub\modules\content\widgets\WallEntryControls', 'event' => 'init', 'callback' => [Events::class, 'onWallEntryControlsInit']],
        ['class' => 'humhub\modules\content\widgets\WallEntryControls', 'event' => 'run', 'callback' => [Events::class, 'onWallEntryControlsRun']],
        // Kommentare plattformweit aus (Module::$kommentareErlaubt): Link „Kommentieren“ und Kommentarliste entfernen
        ['class' => 'humhub\modules\content\widgets\WallEntryLinks', 'event' => 'run', 'callback' => [Events::class, 'onWallEntryLinksRun']],
        ['class' => 'humhub\modules\content\widgets\WallEntryAddons', 'event' => 'run', 'callback' => [Events::class, 'onWallEntryAddonsRun']],
        // Gäste: eingebettete Inhalte (YouTube …) nur als Link, der Kern lädt sie für Gäste ohne Rückfrage
        ['class' => 'humhub\models\UrlOembed', 'event' => 'fetch', 'callback' => [Events::class, 'onOembedFetch']],
        ['class' => 'yii\web\Response', 'event' => 'beforeSend', 'callback' => [Events::class, 'onResponseBeforeSend']],
        ['class' => LayoutAddons::class, 'event' => LayoutAddons::EVENT_BEFORE_RUN, 'callback' => [Events::class, 'onLayoutAddons']],
        // Zahl am App-Symbol auch bei neuen Meldungen/Nachrichten per stiller Nachricht nachziehen (siehe Events::kennzeichenNachziehen)
        ['class' => 'humhub\modules\notification\models\Notification', 'event' => 'afterInsert', 'callback' => [Events::class, 'onNotificationInsert']],
        // Zahl am Symbol der Web-App (PWA) bei jedem Push setzen
        ['class' => 'humhub\modules\web\pwa\controllers\ServiceWorkerController', 'event' => 'init', 'callback' => [Events::class, 'onServiceWorkerInit']],
        ['class' => 'humhub\modules\mail\models\MessageEntry', 'event' => 'afterInsert', 'callback' => [Events::class, 'onMessageEntryInsert']],
        // Registrierung: Hinweis zu erlaubten Zeichen im Benutzernamen und genauere Fehlermeldung
        ['class' => 'humhub\modules\user\models\forms\Registration', 'event' => 'afterSetForm', 'callback' => [Events::class, 'onRegistrationSetForm']],
        ['class' => 'humhub\modules\user\models\User', 'event' => 'afterValidate', 'callback' => [Events::class, 'onUserAfterValidate']],
        ['class' => 'humhub\modules\user\models\User', 'event' => 'beforeSoftDelete', 'callback' => [Events::class, 'onUserSoftDelete']],
        ['class' => Application::class, 'event' => Application::EVENT_AFTER_REQUEST, 'callback' => ['humhub\modules\designwahl\components\ZuletztAktiv', 'erfassen']],
        // Keine Mails an Platzhalteradressen (.invalid: Mitteilungsblatt-, Facebook-, Website-, Gastkonten) – für jeden Versand
        ['class' => 'yii\mail\BaseMailer', 'event' => 'beforeSend', 'callback' => [Events::class, 'onMailBeforeSend']],
    ],
];
