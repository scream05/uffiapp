<?php

namespace humhub\modules\nachbarn;

use humhub\modules\ui\menu\MenuLink;
use Yii;

class Events
{
    public static function onSpaceMenuInit($event)
    {
        try {
            $space = $event->sender->space;
            if (!$space->moduleManager->isEnabled('nachbarn')) {
                return;
            }
            $c = Yii::$app->controller;
            $event->sender->addEntry(new MenuLink([
                'label' => Yii::t('NachbarnModule.base', 'Neuigkeiten & Termine'),
                'url' => $space->createUrl('/nachbarn/index/index'),
                'icon' => 'home',
                'isActive' => ($c->module->id ?? null) === 'nachbarn',
                'sortOrder' => 90,
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'nachbarn');
        }
    }

    /** Kein Menüpunkt „Stream“: im Space gibt es keine Beiträge, nur die Seite des Moduls */
    public static function onSpaceMenuRun($event)
    {
        try {
            $menu = $event->sender;
            if (!$menu->space->moduleManager->isEnabled('nachbarn')) {
                return;
            }
            $stream = $menu->space->createUrl('/space/space/home');
            foreach ($menu->getEntries() as $entry) {
                if ($entry instanceof MenuLink && $entry->getUrl() === $stream) {
                    $menu->removeEntry($entry);
                }
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'nachbarn');
        }
    }
}
