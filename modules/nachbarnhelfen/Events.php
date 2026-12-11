<?php

namespace humhub\modules\nachbarnhelfen;

use humhub\modules\nachbarnhelfen\models\Eintrag;
use humhub\modules\nachbarnhelfen\models\Meldung;
use humhub\modules\ui\menu\MenuLink;
use Yii;

class Events
{
    public static function onSpaceMenuInit($event)
    {
        try {
            $space = $event->sender->space;
            if (!$space->moduleManager->isEnabled('nachbarnhelfen')) {
                return;
            }
            $c = Yii::$app->controller;
            $aktiv = ($c->module->id ?? null) === 'nachbarnhelfen';
            $event->sender->addEntry(new MenuLink([
                'label' => Yii::t('NachbarnhelfenModule.base', 'Suchen & Bieten'),
                'url' => $space->createUrl('/nachbarnhelfen/index/index'),
                'icon' => 'handshake-o',
                'isActive' => $aktiv && $c->action->id !== 'hinweise',
                'sortOrder' => 90,
            ]));
            $event->sender->addEntry(new MenuLink([
                'label' => Yii::t('NachbarnhelfenModule.base', 'Gut zu wissen'),
                'url' => $space->createUrl('/nachbarnhelfen/index/hinweise'),
                'icon' => 'info-circle',
                'isActive' => $aktiv && $c->action->id === 'hinweise',
                'sortOrder' => 91,
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'nachbarnhelfen');
        }
    }

    /** Kein Menüpunkt „Stream“: im Space gibt es keine Beiträge, nur die Seite des Moduls */
    public static function onSpaceMenuRun($event)
    {
        try {
            $menu = $event->sender;
            if (!$menu->space->moduleManager->isEnabled('nachbarnhelfen')) {
                return;
            }
            $stream = $menu->space->createUrl('/space/space/home');
            foreach ($menu->getEntries() as $entry) {
                if ($entry instanceof MenuLink && $entry->getUrl() === $stream) {
                    $menu->removeEntry($entry);
                }
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'nachbarnhelfen');
        }
    }

    public static function onUserLoeschen($event)
    {
        try {
            $id = (int)$event->sender->id;
            if (Yii::$app->db->getTableSchema('nh_eintrag') === null) {
                return;
            }
            Meldung::deleteAll(['user_id' => $id]);
            Eintrag::deleteAll(['created_by' => $id]);
        } catch (\Throwable $e) {
            Yii::error($e, 'nachbarnhelfen');
        }
    }
}
