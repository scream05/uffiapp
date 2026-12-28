<?php

namespace humhub\modules\ausflug;

use Yii;

/**
 * Ausflugstipps & Touren aus der BayernCloud Tourismus und dem Blog „Ausflugsziele Uffenheim“ (Familien-Ausflugsziele). Den Abruf macht scripts/bayerncloud.py auf dem Host
 * (Schlüssel bleibt außerhalb des Containers, Cron täglich 3:05), das Modul liest nur /data/bayerncloud/daten.json.
 * Fehlt die Datei oder ist sie alt, zeigt die Seite einen Hinweis – der Rest der App ist nicht betroffen.
 */
class Module extends \humhub\components\Module
{
    public string $datei = '/data/bayerncloud/daten.json';

    /** Familien-Ausflugsziele aus dem Blog ausflugszieleuff.wordpress.com (scripts/ausflugsziele.py, Cron 3:15) */
    public string $dateiBlog = '/data/bayerncloud/ausflugsziele.json';

    public const BLOG_NAME = 'Ausflugsziele Uffenheim';
    public const BLOG_URL = 'https://ausflugszieleuff.wordpress.com';

    /** Ab so vielen Stunden ohne neuen Abruf gilt der Stand als veraltet (Hinweis auf der Seite) */
    public int $veraltetNachStunden = 72;

    /** Auswahl der Entfernung in km (die größte = alle Einträge) und Voreinstellung */
    public const ENTFERNUNGEN = [10, 20, 30, 50];
    public const ENTFERNUNG_VORGABE = 10;

    /** Rubriken: id => [Text, FontAwesome-4-Symbol, Farbe für Karte/Marke] (Reihenfolge = Reiter) */
    public const RUBRIKEN = [
        'sehenswert' => ['Sehenswertes', 'university', '#8a2a20'],
        'touren' => ['Touren', 'map-signs', '#3d5a06'],
        'veranstaltungen' => ['Veranstaltungen', 'calendar', '#1f5f8b'],
        'natur' => ['Natur', 'tree', '#2e7d4f'],
        'familie' => ['Spielplätze', 'child', '#b5651d'],
        'freizeit' => ['Freizeit', 'futbol-o', '#6a4c93'],
        'einkehren' => ['Einkehren', 'cutlery', '#a0522d'],
        'uebernachten' => ['Übernachten', 'bed', '#44546a'],
        'mobilitaet' => ['Mobilität & Laden', 'bicycle', '#2b7a78'],
    ];

    public static function rubrikText(string $id): string
    {
        return match ($id) {
            'sehenswert' => Yii::t('AusflugModule.base', 'Sehenswertes'),
            'touren' => Yii::t('AusflugModule.base', 'Touren'),
            'veranstaltungen' => Yii::t('AusflugModule.base', 'Veranstaltungen'),
            'natur' => Yii::t('AusflugModule.base', 'Natur'),
            'familie' => Yii::t('AusflugModule.base', 'Spielplätze'),
            'freizeit' => Yii::t('AusflugModule.base', 'Freizeit'),
            'einkehren' => Yii::t('AusflugModule.base', 'Einkehren'),
            'uebernachten' => Yii::t('AusflugModule.base', 'Übernachten'),
            'mobilitaet' => Yii::t('AusflugModule.base', 'Mobilität & Laden'),
            default => $id,
        };
    }
}
