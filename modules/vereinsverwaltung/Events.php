<?php

namespace humhub\modules\vereinsverwaltung;

use humhub\modules\ui\menu\MenuLink;
use humhub\modules\vereinsverwaltung\components\Rechte;
use Yii;

class Events
{
    /** Menüpunkt „Vereinsverwaltung“ im Vereins-Space, nur für Rolleninhaber und Space-Admins */
    public static function onSpaceMenuInit($event)
    {
        try {
            $space = $event->sender->space;
            $modul = Yii::$app->getModule('vereinsverwaltung');
            if (!$modul->istVereinsSpace($space) || Yii::$app->user->isGuest) {
                return;
            }
            $r = new Rechte($space, Yii::$app->user->getIdentity());
            if (!$r->sichtbar()) {
                return;
            }
            $event->sender->addEntry(new MenuLink([
                'label' => 'Vereinsverwaltung',
                'url' => $space->createUrl('/vereinsverwaltung/index'),
                'icon' => 'id-card-o',
                'sortOrder' => 150,
                'isActive' => Yii::$app->controller?->module?->id === 'vereinsverwaltung',
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'vereinsverwaltung');
        }
    }
}
