<?php

namespace humhub\modules\kiAssistent;

use Yii;
use humhub\modules\ui\menu\MenuLink;
use yii\helpers\Url;

class Events
{
    /** Täglich: Bewertungen nach Feedback::KEEP_DAYS löschen (Datenschutzerklärung Abschnitt 10) */
    public static function onCronDaily($event)
    {
        try {
            \humhub\modules\kiAssistent\models\Feedback::cleanup();
            components\Uebersetzer::cleanup();
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Kontolöschung: eigene Rathaus-Chat-Gespräche löschen (Nachrichten per CASCADE), als Mitarbeitende nur den Bezug entfernen */
    public static function onUserLoeschen($event)
    {
        try {
            $user = $event->user ?? $event->sender;
            $db = Yii::$app->db;
            $db->createCommand()->delete('rc_gespraech', ['user_id' => $user->id])->execute();
            $db->createCommand()->update('rc_gespraech', ['mitarbeiter_id' => null], ['mitarbeiter_id' => $user->id])->execute();
            $db->createCommand()->update('rc_nachricht', ['user_id' => null], ['user_id' => $user->id])->execute();
            $db->createCommand()->delete('rc_anwesenheit', ['user_id' => $user->id])->execute();
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
    }

    /** Stündlich: ausgefüllte Formular-PDFs löschen, die älter als Formulare::TTL sind (Datenschutzerklärung Abschnitt 10) */
    public static function onCronHourly($event)
    {
        try {
            components\Formulare::cleanup();
            components\Rathauschat::aufraeumen(); // verwaiste Gespräche schließen, nach 30 Tagen löschen
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
    }

    public static function onTopMenuInit($event)
    {
        try {
            $event->sender->addEntry(new MenuLink([
                'label' => \humhub\modules\designwahl\components\Gemeinde::assistent('de'),
                'url' => Url::to(['/ki-assistent/chat']),
                'icon' => 'comments',
                'isActive' => Yii::$app->controller->module && Yii::$app->controller->module->id === 'ki-assistent'
                    && Yii::$app->controller->id !== 'admin',
                'sortOrder' => 900,
            ]));
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Administration → KI-Anbieter */
    public static function onAdminMenuInit($event)
    {
        try {
            $event->sender->addEntry(new MenuLink([
                'id' => 'ki-anbieter',
                'label' => Yii::t('KiAssistentModule.base', 'KI-Anbieter'),
                'url' => ['/ki-assistent/admin/index'],
                'icon' => 'magic',
                'sortOrder' => 160,
                'isActive' => \humhub\helpers\ControllerHelper::isActivePath('ki-assistent', 'admin'),
                'isVisible' => Yii::$app->user->isAdmin(),
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
    }

    /** Avatar-Knopf mit Chatfenster unten rechts, nur beim vollen Seitenaufbau (PJAX lässt ihn stehen) */
    public static function onLayoutAddons($event)
    {
        try {
            if (Yii::$app->request->isPjax) {
                return;
            }
            $event->sender->addWidget(widgets\FloatingChat::class);
            $event->sender->addWidget(widgets\RathauschatConfig::class); // Rathaus-Chat im Uffi-Fenster (wenn sichtbar)
            // „Übersetzen“ unter Inhalten, wenn die eingestellte Sprache nicht Deutsch ist
            if (components\Uebersetzer::ziel() !== null && Yii::$app->getModule('ki-assistent')->getApiKey() !== null) {
                $event->sender->addWidget(widgets\UebersetzenConfig::class);
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Space „Rathaus-Chat“: Menüpunkt „Anfragen“ (nur Rolle RathausChat und Systemadmins) */
    public static function onSpaceMenuInit($event)
    {
        try {
            $space = $event->sender->space;
            if ($space->url !== components\Rathauschat::SPACE_URL || !components\Rathauschat::darfBedienen()) {
                return;
            }
            $event->sender->addEntry(new MenuLink([
                'label' => 'Anfragen',
                'url' => $space->createUrl('/ki-assistent/rathauschat-team/index'),
                'icon' => 'comments',
                'sortOrder' => 50,
                'isActive' => Yii::$app->controller?->id === 'rathauschat-team',
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
    }
}
