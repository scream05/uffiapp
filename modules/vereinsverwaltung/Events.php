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

    /** Anmeldungen zu Sitzungen 30 Tage nach der Sitzung löschen (Datensparsamkeit) */
    public static function onCronDaily($event)
    {
        try {
            $n = self::anmeldungenAufraeumen();
            if ($n) {
                Yii::info("Vereinsverwaltung: $n alte Sitzungsanmeldungen gelöscht", 'vereinsverwaltung');
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'vereinsverwaltung');
        }
    }

    public static function anmeldungenAufraeumen(): int
    {
        $grenze = date('Y-m-d H:i:s', strtotime('-' . models\Anmeldung::LOESCHEN_NACH_TAGEN . ' days'));
        $ids = models\Versammlung::find()->select('id')->where(['<', 'beginn', $grenze])->column();
        return $ids ? models\Anmeldung::deleteAll(['versammlung_id' => $ids]) : 0;
    }
}
