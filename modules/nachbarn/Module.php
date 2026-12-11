<?php

namespace humhub\modules\nachbarn;

use humhub\modules\content\components\ContentContainerModule;
use humhub\modules\space\models\Space;
use Yii;

/**
 * Nachbargemeinden: Neuigkeiten und Termine benachbarter Gemeinden aus den öffentlichen Seiten von Heimat-Info
 * (heimat-info.de/gemeinden/<slug>). Der Abruf (`/app/yii nachbarn/abrufen`, stündlich) liest die Daten, die
 * Heimat-Info selbst in die Seite schreibt (__NUXT_DATA__), und speichert Titel, Datum, Absender, kurzen Anriss,
 * Termin und PDF-Links in `nachbar_eintrag`. Volltexte und Bilder werden nicht übernommen, jeder Eintrag verlinkt
 * auf das Original. Die Seite läuft nur im Space $spaceUrl (Stand 11.12.2026: privat, nur eingeladene Mitglieder).
 */
class Module extends ContentContainerModule
{
    public string $spaceUrl = 'nachbargemeinden';

    public string $basisUrl = 'https://www.heimat-info.de';

    /** slug bei Heimat-Info => [Anzeigename, Landkreis, Farbe (blau|gold|gruen|tuerkis)] – Reihenfolge = Reiter */
    public array $gemeinden = [
        'aub' => ['Aub', 'Landkreis Würzburg', 'blau'],
        'ippesheim' => ['Ippesheim', 'Landkreis Neustadt a. d. Aisch-Bad Windsheim', 'gold'],
    ];

    /** Einträge ohne Termin werden nach so vielen Tagen gelöscht, Termine einen Tag nach dem Ende */
    public int $aufbewahrenTage = 120;

    /** Ab so vielen Stunden ohne erfolgreichen Abruf zeigt die Seite einen Hinweis */
    public int $veraltetNachStunden = 6;

    public const ARTEN = ['rathaus', 'termin', 'verein', 'warnung', 'mitteilungsblatt'];

    public function getContentContainerTypes()
    {
        return [Space::class];
    }

    public function getContentContainerName($container)
    {
        return Yii::t('NachbarnModule.base', 'Nachbargemeinden');
    }

    public function getContentContainerDescription($container)
    {
        return Yii::t('NachbarnModule.base', 'Neuigkeiten und Termine benachbarter Gemeinden aus Heimat-Info.');
    }

    public function getSpace(): ?Space
    {
        return Space::findOne(['url' => $this->spaceUrl]);
    }

    public static function artText(string $art): string
    {
        return match ($art) {
            'rathaus' => Yii::t('NachbarnModule.base', 'Rathaus'),
            'termin' => Yii::t('NachbarnModule.base', 'Termine'),
            'verein' => Yii::t('NachbarnModule.base', 'Vereine'),
            'warnung' => Yii::t('NachbarnModule.base', 'Warnungen'),
            'mitteilungsblatt' => Yii::t('NachbarnModule.base', 'Mitteilungsblatt'),
            default => $art,
        };
    }

    /** Gespeicherte Angaben zur Gemeinde aus dem letzten Abruf (Name bei Heimat-Info, Website) */
    public function gemeindeInfo(string $slug): array
    {
        return json_decode((string)$this->settings->get('gemeinde.' . $slug, '{}'), true) ?: [];
    }
}
