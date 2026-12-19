<?php

namespace humhub\modules\nachbarnhelfen;

use humhub\modules\content\components\ContentContainerModule;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use Yii;

/**
 * „Nachbarn helfen“: Nachbarschaftshilfe nach dem Muster „Ich suche – ich biete“ (Probebetrieb seit
 * 11.12.2026). Kurze Einträge in festen Kategorien, nur Ortsteil statt Adresse, Kontakt per persönlicher Nachricht
 * (Modul mail), Ablauf nach $laufzeitTage. Unentgeltlich, höchstens Auslagen. Organisierte Hilfe mit geprüften Helfern
 * bietet die Nachbarschaftshilfe Uffenheim der Stadt – die Seite verweist darauf, statt ihr Konkurrenz zu machen.
 * Läuft nur im Space $spaceUrl (Probebetrieb: privat, nur eingeladene Mitglieder).
 */
class Module extends ContentContainerModule
{
    public string $spaceUrl = 'nachbarn-helfen';

    /** Ein Eintrag läuft so viele Tage, Verlängern setzt die Frist neu */
    public int $laufzeitTage = 14;

    /** Abgelaufene oder erledigte Einträge werden so viele Tage danach gelöscht */
    public int $loeschenNachTagen = 30;

    /** Höchstens so viele offene Einträge je Konto */
    public int $maxOffen = 10;

    /** Ortsteile einschließlich Weilern (Gemeinde-Profil: ortsteile_fein, sonst Hauptort + Ortsteile) */
    public static function ortsteile(): array
    {
        $g = \humhub\modules\designwahl\components\Gemeinde::class;
        return (array)$g::get('ortsteile_fein', []) ?: array_merge([$g::name()], $g::ortsteile());
    }

    public const KATEGORIEN = ['fahrten', 'einkauf', 'haus', 'technik', 'gesellschaft', 'tiere', 'leihen'];

    public const WANN = ['einmalig', 'regelmaessig', 'flexibel'];

    /** Organisierte Nachbarschaftshilfe der Gemeinde (Gemeinde-Profil: nachbarschaftshilfe.name/telefon/mail/url; leer = keine) */
    public static function nbh(string $feld): string
    {
        return (string)\humhub\modules\designwahl\components\Gemeinde::get("nachbarschaftshilfe.$feld", '');
    }

    public function getContentContainerTypes()
    {
        return [Space::class];
    }

    public function getContentContainerName($container)
    {
        return Yii::t('NachbarnhelfenModule.base', 'Nachbarn helfen');
    }

    public function getContentContainerDescription($container)
    {
        return Yii::t('NachbarnhelfenModule.base', 'Ich suche – ich biete: Nachbarschaftshilfe unter Nachbarn.');
    }

    public static function kategorieText(string $k): string
    {
        return match ($k) {
            'fahrten' => Yii::t('NachbarnhelfenModule.base', 'Fahrten'),
            'einkauf' => Yii::t('NachbarnhelfenModule.base', 'Einkauf & Besorgungen'),
            'haus' => Yii::t('NachbarnhelfenModule.base', 'Haus & Garten'),
            'technik' => Yii::t('NachbarnhelfenModule.base', 'Technik'),
            'gesellschaft' => Yii::t('NachbarnhelfenModule.base', 'Gesellschaft'),
            'tiere' => Yii::t('NachbarnhelfenModule.base', 'Tiere & Pflanzen'),
            'leihen' => Yii::t('NachbarnhelfenModule.base', 'Leihen & Verschenken'),
            default => $k,
        };
    }

    public static function kategorieBeispiel(string $k): string
    {
        return match ($k) {
            'fahrten' => Yii::t('NachbarnhelfenModule.base', 'Arzt, Einkauf, Friedhof, Bahnhof'),
            'einkauf' => Yii::t('NachbarnhelfenModule.base', 'Wocheneinkauf, Apotheke, Post'),
            'haus' => Yii::t('NachbarnhelfenModule.base', 'Rasen mähen, Schnee räumen, kleine Reparaturen'),
            'technik' => Yii::t('NachbarnhelfenModule.base', 'Handy einrichten, App erklären, Formular online'),
            'gesellschaft' => Yii::t('NachbarnhelfenModule.base', 'Spaziergang, Vorlesen, Karten spielen, Plaudern'),
            'tiere' => Yii::t('NachbarnhelfenModule.base', 'Gießen im Urlaub, Hund ausführen'),
            'leihen' => Yii::t('NachbarnhelfenModule.base', 'Rollator, Leiter, Anhänger'),
            default => '',
        };
    }

    /** Symbol (FontAwesome 4, wie in HumHub üblich) */
    public static function kategorieSymbol(string $k): string
    {
        return match ($k) {
            'fahrten' => 'car',
            'einkauf' => 'shopping-basket',
            'haus' => 'home',
            'technik' => 'mobile',
            'gesellschaft' => 'coffee',
            'tiere' => 'paw',
            'leihen' => 'exchange',
            default => 'circle',
        };
    }

    public static function wannText(string $w): string
    {
        return match ($w) {
            'einmalig' => Yii::t('NachbarnhelfenModule.base', 'einmalig'),
            'regelmaessig' => Yii::t('NachbarnhelfenModule.base', 'regelmäßig'),
            'flexibel' => Yii::t('NachbarnhelfenModule.base', 'zeitlich flexibel'),
            default => $w,
        };
    }

    public function getSpace(): ?Space
    {
        return Space::findOne(['url' => $this->spaceUrl]);
    }

    /** Koordination = Admins/Moderatoren des Space oder Plattform-Admins */
    public function istKoordination(?User $user, Space $space): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->isSystemAdmin()) {
            return true;
        }
        $m = $space->getMembership($user->id);
        return $m !== null && in_array($m->group_id, [Space::USERGROUP_OWNER, Space::USERGROUP_ADMIN, Space::USERGROUP_MODERATOR], true);
    }
}
