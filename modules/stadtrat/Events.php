<?php

namespace humhub\modules\stadtrat;

use humhub\modules\stadtrat\components\Freigabe;
use humhub\modules\stadtrat\models\Freigabe as FreigabeZeile;
use humhub\modules\stadtrat\widgets\NaechsteSitzung;
use humhub\modules\ui\menu\MenuLink;
use Yii;

class Events
{
    /** Startseite: Kasten „Nächste Sitzung“ (nur freigegebene Konten, siehe Module::$freigabe) */
    public static function onDashboardSidebarInit($event)
    {
        try {
            if (Yii::$app->getModule('stadtrat')->istFreigegeben(Yii::$app->user->getIdentity())) {
                $event->sender->addWidget(NaechsteSitzung::class, [], ['sortOrder' => 70]);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    /** Im Space „Rathaus Uffenheim“: Menüpunkt „Stadtrat“, für Freigebende und Verfasser „Freigaben“ */
    public static function onSpaceMenuInit($event)
    {
        self::freigabeMenue($event);
        try {
            $modul = Yii::$app->getModule('stadtrat');
            if ($event->sender->space->url !== $modul->spaceUrl || !$modul->istFreigegeben(Yii::$app->user->getIdentity())) {
                return;
            }
            $event->sender->addEntry(new MenuLink([
                'label' => \humhub\modules\designwahl\components\Gemeinde::rat(),
                'url' => $event->sender->space->createUrl('/stadtrat/index'),
                'icon' => 'university',
                'sortOrder' => 60,
                'isActive' => Yii::$app->controller?->module?->id === 'stadtrat' && Yii::$app->controller?->id !== 'freigabe',
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    /** Menüpunkt „Freigaben (n)“: für Freigebende immer, für andere nur bei eigenen Einreichungen */
    private static function freigabeMenue($event): void
    {
        try {
            $space = Freigabe::space($event->sender->space);
            $user = Yii::$app->user->getIdentity();
            if ($space === null || $user === null) {
                return;
            }
            $freigeber = Freigabe::kannFreigeben($user, $space);
            $offen = Freigabe::offene($space);
            if (!$freigeber) {
                if (!FreigabeZeile::find()->where(['eingereicht_by' => $user->id])->exists()) {
                    return;
                }
                $offen->andWhere(['f.eingereicht_by' => $user->id]);
            }
            $n = (int)$offen->count();
            $event->sender->addEntry(new MenuLink([
                'label' => 'Freigaben' . ($n ? " ($n)" : ''),
                'url' => $space->createUrl('/stadtrat/freigabe/index'),
                'icon' => 'check-square-o',
                'sortOrder' => 900,
                'isActive' => Yii::$app->controller?->id === 'freigabe' && Yii::$app->controller?->module?->id === 'stadtrat',
            ]));
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }
}
