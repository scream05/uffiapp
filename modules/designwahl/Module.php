<?php

namespace humhub\modules\designwahl;

use humhub\modules\designwahl\components\Gemeinde;
use Yii;

/**
 * Zwei Designs nebeneinander: „klassisch“ (Clean-Theme + design/ios.scss, im Theme-CSS) und „neu“
 * (resources/neu.css, wird nur zusätzlich geladen und greift nur unter html.design-neu).
 * Wahl je Konto (Benutzereinstellung), Gäste und Konten ohne Wahl bekommen den Standard (Moduleinstellung).
 */
class Module extends \humhub\components\Module
{
    public const DESIGNS = ['klassisch' => 'Klassisch', 'neu' => 'Uffi frisch'];

    /**
     * Eigene Module mit deutschen Ausgangstexten: Yii::t('<Modul>Module.base', 'Deutscher Text'),
     * Übersetzungen in <modul>/messages/<sprache>/base.php (en, uk, ar, tr, ru). Registrierung in Events::onBeforeRequest.
     */
    public const DEUTSCHE_MODULE = ['abfuhr', 'designwahl', 'gewerbe', 'ki-assistent', 'maengelmelder', 'mitteilungsblatt',
        'neuigkeiten', 'notdienst', 'statistik', 'tanken', 'uebersicht', 'vereine', 'vorschlaege', 'kurse', 'stadtrat', 'wochenblick', 'ausflug', 'nachbarn', 'nachbarnhelfen'];

    /**
     * Umschalter „Design: …“ im Profilmenü anzeigen? Seit 15.10.2026 aus (alle nutzen „Uffi frisch“); die Technik
     * (Benutzereinstellung, /designwahl/wechsel, klassisches Design) bleibt – zum Wiedereinschalten auf true setzen.
     */
    public bool $umschalterAnzeigen = false;

    /**
     * Kommentare auf der ganzen Plattform? Seit 05.12.2026 aus: kein „Kommentieren“, keine Kommentarliste, kein
     * „Kommentare sperren“, Aufrufe von comment/comment gesperrt (Events::kommentareAus). Statusmeldungen von
     * Mängelmelder und Vorschlägen stehen im Beitrag selbst. Zum Wiedereinschalten auf true setzen.
     */
    public bool $kommentareErlaubt = false;

    public static function kommentareAus(): bool
    {
        $m = Yii::$app->getModule('designwahl', false);
        return !($m instanceof self && $m->kommentareErlaubt);
    }

    /**
     * Ziele im neuen Design: [Text, Symbol, Space-URL oder null, Route, Farbe].
     * LEISTE steht in der Leiste (Handy unten, Computer oben), MEHR im Fach hinter „Mehr“ – das ist der Standard für
     * Gäste und alle ohne eigene Auswahl. Angemeldete ordnen selbst: getLeiste(), „Navigationsleiste anpassen“ (LeisteController).
     */
    public const LEISTE = [
        'termine' => ['Termine', 'calendar', 'veranstaltungen', '/calendar/view/index', 'blau'],
        'abfuhr' => ['Abfuhr', 'trash', 'abfall-and-termine', '/calendar/view/index', 'gruen'],
        'mangel' => ['Mangel melden', 'exclamation-triangle', 'mangelmelder', '/maengelmelder/meldung/create', 'gold'],
    ];
    // Öffnungszeiten (Kasten auf der Übersicht, Rathaus) und Mitteilungsblatt (Rathaus) seit 15.12.2026 nicht mehr hier (Wunsch Nutzer)
    // Spritpreise (nur Startseiten-Kasten + Space Gewerbe) und Ideen & Vorschläge (Link in der Fußzeile) seit 21.10.2026 bewusst nicht hier
    public const MEHR = [
        'vereine' => ['Vereine', 'users', 'vereine-and-ehrenamt', '/vereine/verein/index', 'tuerkis'],
        'gewerbe' => ['Gewerbe', 'shopping-bag', 'gewerbe', '/gewerbe/betrieb/index', 'gruen'],
        'rathaus' => ['Rathaus', 'university', '@rathaus', '/space/space/home', 'bordeaux'], // @… = Space-Rolle im Gemeinde-Profil
        'notdienste' => ['Notdienste', 'medkit', null, '/notdienst/index', 'rot'],
        'ausflug' => ['Ausflugstipps', 'map-signs', null, '/ausflug/index/index', 'gruen'],
        'uffi' => ['Uffi', 'comments', null, '/ki-assistent/chat', 'blau'], // Menüpunkt des Moduls ki-assistent (öffnet das Chatfenster)
    ];

    /** Angezeigter (übersetzter) Text eines Ziels aus LEISTE/MEHR – die Konstanten bleiben deutsch */
    public static function zielText(string $id): string
    {
        return match ($id) {
            'termine' => Yii::t('DesignwahlModule.base', 'Termine'),
            'abfuhr' => Yii::t('DesignwahlModule.base', 'Abfuhr'),
            'mangel' => Yii::t('DesignwahlModule.base', 'Mangel melden'),
            'vereine' => Yii::t('DesignwahlModule.base', 'Vereine'),
            'gewerbe' => Yii::t('DesignwahlModule.base', 'Gewerbe'),
            'rathaus' => Yii::t('DesignwahlModule.base', 'Rathaus'),
            'notdienste' => Yii::t('DesignwahlModule.base', 'Notdienste'),
            'ausflug' => Yii::t('DesignwahlModule.base', 'Ausflugstipps'),
            'uffi' => components\Gemeinde::assistent('de'), // Name des Assistenten aus dem Gemeinde-Profil
            default => self::LEISTE[$id][0] ?? self::MEHR[$id][0] ?? $id,
        };
    }

    /** Alle wählbaren Ziele [Text, Symbol, Space-URL, Route, Farbe], ohne solche, deren Modul oder Space fehlt */
    public static function ziele(): array
    {
        static $ziele = null;
        return $ziele ??= array_filter(self::LEISTE + self::MEHR, fn($z) => $z[2] === null
            ? Yii::$app->hasModule(explode('/', $z[3])[1]) : self::zielUrl($z[2], $z[3]) !== null);
    }

    /**
     * Kacheln der Person: [in der Leiste, unter „Mehr“], jeweils in ihrer Reihenfolge. Ohne eigene Auswahl und für Gäste
     * der Standard. Ziele, die es bei der Auswahl noch nicht gab, stehen am Ende von „Mehr“.
     * @return array{0: string[], 1: string[]}
     */
    public function getLeiste(): array
    {
        $alle = array_keys(self::ziele());
        $eigen = Yii::$app->user->isGuest ? null : json_decode((string)$this->settings->user()->get('leiste'), true);
        if (!is_array($eigen) || !isset($eigen['leiste'], $eigen['mehr']) || !is_array($eigen['leiste']) || !is_array($eigen['mehr'])) {
            $leiste = array_values(array_intersect(array_keys(self::LEISTE), $alle));
            return [$leiste, array_values(array_diff($alle, $leiste))];
        }
        $leiste = array_values(array_intersect($eigen['leiste'], $alle));
        $mehr = array_values(array_diff(array_intersect($eigen['mehr'], $alle), $leiste));
        return [$leiste, array_merge($mehr, array_values(array_diff($alle, $leiste, $mehr)))];
    }

    /** Auswahl speichern; null oder gleich dem Standard = keine Einstellung (künftige Standardänderungen gelten dann weiter) */
    public function setLeiste(?array $leiste, ?array $mehr): void
    {
        if (Yii::$app->user->isGuest) {
            return;
        }
        $s = $this->settings->user();
        $alle = array_keys(self::ziele());
        $sauber = fn(?array $ids) => array_values(array_unique(array_intersect(array_filter($ids ?? [], 'is_string'), $alle)));
        $leisteNeu = $sauber($leiste);
        $mehrNeu = array_values(array_diff($sauber($mehr), $leisteNeu));
        $mehrNeu = array_merge($mehrNeu, array_values(array_diff($alle, $leisteNeu, $mehrNeu)));
        $standard = array_values(array_intersect(array_keys(self::LEISTE), $alle));
        if ($leiste === null || ($leisteNeu === $standard && $mehrNeu === array_values(array_diff($alle, $standard)))) {
            $s->delete('leiste');
            return;
        }
        $s->set('leiste', json_encode(['leiste' => $leisteNeu, 'mehr' => $mehrNeu]));
    }

    /** Ziel der aktuellen Seite oder null; eigene Seiten (Notdienste …) gehen vor, sie liegen teils in einem Space */
    public static function aktuellesZiel(): ?string
    {
        $imSpace = null;
        foreach (self::ziele() as $id => [, , $spaceUrl, $route]) {
            if ($spaceUrl === null) {
                if (self::aktuellIn(null, explode('/', $route)[1])) {
                    return $id;
                }
            } elseif ($imSpace === null && self::aktuellIn($spaceUrl, in_array($id, ['termine', 'abfuhr'], true) ? 'calendar' : null)) {
                $imSpace = $id;
            }
        }
        return $imSpace;
    }

    /** Angezeigter Name eines Designs („Uffi frisch“ bleibt deutsch, mit dem Assistentennamen der Instanz) */
    public static function designText(string $design): string
    {
        if ($design === 'neu') {
            return components\Gemeinde::assistent('de') . ' frisch';
        }
        return $design === 'klassisch' ? Yii::t('DesignwahlModule.base', 'Klassisch') : (self::DESIGNS[$design] ?? $design);
    }

    /** Menüpunkte, die das neue Design aus dem Hauptmenü ins Fach „Mehr“ verschiebt (gefüllt von Events::onTopMenuRun) */
    public static array $mehrAusMenue = [];

    /** Standard für Gäste und Konten ohne eigene Wahl: /app/yii designwahl/standard <klassisch|neu> */
    public function getStandard(): string
    {
        $value = $this->settings->get('standard');
        return isset(self::DESIGNS[$value]) ? $value : 'klassisch';
    }

    public function getDesign(): string
    {
        $value = Yii::$app->user->isGuest ? null : $this->settings->user()->get('design');
        return isset(self::DESIGNS[$value]) ? $value : $this->getStandard();
    }

    /** URL eines Ziels oder null, wenn der Space fehlt ($spaceUrl auch als Rolle „@rathaus“) */
    public static function zielUrl(?string $spaceUrl, string $route): ?string
    {
        $spaceUrl = Gemeinde::spaceUrl($spaceUrl);
        if ($spaceUrl === null) {
            return \yii\helpers\Url::to([$route]);
        }
        // Je Seitenaufruf nur einmal nachschlagen (Kacheln und Menü fragen dieselben Spaces oft ab)
        $space = Yii::$app->runtimeCache->getOrSet('designwahl-space-' . $spaceUrl,
            fn() => \humhub\modules\space\models\Space::findOne(['url' => $spaceUrl]) ?? 0);
        return $space ? $space->createUrl($route) : null;
    }

    /** Liegt die aktuelle Seite im Space $spaceUrl (optional nur in Modul $moduleId)? */
    public static function aktuellIn(?string $spaceUrl, ?string $moduleId = null): bool
    {
        $c = Yii::$app->controller;
        if ($moduleId !== null && ($c->module->id ?? null) !== $moduleId) {
            return false;
        }
        $spaceUrl = Gemeinde::spaceUrl($spaceUrl);
        if ($spaceUrl === null) {
            return $moduleId !== null;
        }
        $container = $c instanceof \humhub\modules\content\components\ContentContainerController ? $c->contentContainer : null;
        return $container instanceof \humhub\modules\space\models\Space && $container->url === $spaceUrl;
    }

    public function setDesign(string $design): void
    {
        if (isset(self::DESIGNS[$design]) && !Yii::$app->user->isGuest) {
            $this->settings->user()->set('design', $design);
        }
    }
}
