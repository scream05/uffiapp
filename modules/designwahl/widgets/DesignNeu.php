<?php

namespace humhub\modules\designwahl\widgets;

use humhub\components\View;
use humhub\components\Widget;
use humhub\modules\designwahl\assets\DesignAsset;
use humhub\modules\designwahl\Module;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use Yii;

/**
 * Lädt das neue Design, liefert die Vorlage der Begrüßungskarte für die Startseite (neu.js setzt sie ein)
 * und das Fach „Mehr“ des Hauptmenüs.
 */
class DesignNeu extends Widget
{
    /** Eigene Space-Symbole (resources/spaces/*.svg) je Space-URL (@… = Rolle im Gemeinde-Profil); Zugriff über spaceSymbol() */
    public const SPACE_SYMBOLE = [
        '@rathaus' => 'rathaus',
        'veranstaltungen' => 'veranstaltungen',
        'mangelmelder' => 'maengelmelder',
        'vereine-and-ehrenamt' => 'vereine',
        'abfall-and-termine' => 'abfall',
        'gewerbe' => 'gewerbe',
        'vorschlaege' => 'vorschlaege',
        'rundumuffni-ev' => 'verein', // Vereinslogo, nur in gemeinden/uffenheim/symbole (nicht im öffentlichen Code)
        'nachbargemeinden' => 'nachbargemeinden',
        'nachbarn-helfen' => 'nachbarschaftshilfe',
        'nachbarschaftshilfe' => 'nachbarschaftshilfe',
        'schwarzes-brett' => 'schwarzes-brett',
        'burgerbeteiligung' => 'buergerbeteiligung',
    ];

    /** Import-Konten, deren Profilbild im neuen Design das Symbol ihres Spaces zeigt (Benutzername => Symbol) */
    private const KONTO_SYMBOLE = [
        'mitteilungsblatt' => 'vereine',
        'gastmeldung' => 'maengelmelder', // „Bürgermeldung“: Gastmeldungen und Absender anonymer Benachrichtigungen
    ];

    /** Symbol (Dateiname ohne Endung) für einen Space oder null */
    public static function spaceSymbol(string $spaceUrl): ?string
    {
        static $tabelle = null;
        if ($tabelle === null) {
            $tabelle = [];
            foreach (self::SPACE_SYMBOLE as $url => $symbol) {
                if (is_file(self::symbolDatei($symbol, 'svg'))) {
                    $tabelle[\humhub\modules\designwahl\components\Gemeinde::spaceUrl($url) ?? $url] = $symbol;
                }
            }
        }
        return $tabelle[$spaceUrl] ?? null;
    }

    /**
     * Adresse eines Symbols (svg/png): eigene Fassung der Gemeinde aus gemeinden/<slug>/symbole/<name>.<endung>
     * (z. B. Rathaus mit dem Gemeindewappen), sonst resources/spaces/<name>.<endung>
     */
    public static function symbolUrl(string $symbol, string $endung = 'svg'): string
    {
        [, $url] = Yii::$app->assetManager->publish(self::symbolOrdner($symbol, $endung));
        return "$url/$symbol.$endung";
    }

    /** Dateipfad eines Symbols auf dem Server (setup/spacebilder setzt damit die Space-Bilder) */
    public static function symbolDatei(string $symbol, string $endung = 'png'): string
    {
        return Yii::getAlias(self::symbolOrdner($symbol, $endung)) . "/$symbol.$endung";
    }

    private static function symbolOrdner(string $symbol, string $endung): string
    {
        $eigen = \humhub\modules\designwahl\components\Gemeinde::ordner() . '/symbole';
        return is_file("$eigen/$symbol.$endung") ? $eigen : '@designwahl/resources/spaces';
    }

    public function run()
    {
        try {
            $bundle = DesignAsset::register($this->view);
            $this->spaceSymbole($bundle->baseUrl);
            // Klasse vor dem ersten Zeichnen setzen, sonst blitzt kurz das alte Design auf
            $this->view->registerJs("document.documentElement.classList.add('design-neu');", View::POS_HEAD, 'design-neu');

            $user = Yii::$app->user->identity;
            $mehr = [];
            // Alle Ziele, auch die der Leiste (dort versteckt): neu.js zeigt sie hier, wenn sie am Gerät keinen Platz haben
            $ziele = Module::ziele();
            [$leiste, $weitere] = Yii::$app->getModule('designwahl')->getLeiste();
            foreach (array_merge($leiste, $weitere) as $id) {
                [, $icon, $spaceUrl, $route, $farbe] = $ziele[$id];
                $mehr[] = ['id' => $id, 'text' => Module::zielText($id), 'icon' => (string)Icon::get($icon), 'url' => Module::zielUrl($spaceUrl, $route),
                    'farbe' => $farbe, 'uffi' => $id === 'uffi', 'leiste' => in_array($id, $leiste, true)];
            }
            // Was das neue Design aus dem Hauptmenü genommen hat (Kalender, Spaces …)
            $farben = ['blau', 'gruen', 'gold', 'tuerkis', 'bordeaux'];
            foreach (Module::$mehrAusMenue as $i => $entry) {
                $icon = $entry->getIcon();
                $url = $entry->getUrl();
                $mehr[] = [
                    'id' => null,
                    'leiste' => false,
                    'text' => strip_tags($entry->getLabel()),
                    'icon' => is_string($icon) && str_starts_with(trim($icon), '<') ? $icon : (string)Icon::get($icon ?: 'circle'),
                    'url' => $url,
                    'farbe' => $farben[$i % count($farben)],
                    'uffi' => false,
                ];
            }
            $this->view->registerJs('window.dnText = ' . json_encode(self::texte(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';',
                View::POS_HEAD, 'design-neu-texte');
            return $this->render('designNeu', [
                'vorname' => $user ? ($user->profile->firstname ?: $user->displayName) : null, // null = Gast
                'mehr' => $mehr,
                'leiste' => $leiste,
                'weitere' => $weitere,
            ]);
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
            return '';
        }
    }

    /**
     * Texte für neu.js (deutsch geschrieben: Schlüssel = deutscher Text). Bei Deutsch nur die mit Ortsnamen –
     * neu.js nimmt sonst seine eigenen Texte und deutschen Tages-/Monatsnamen. Sonst übersetzte Texte und die Datumsangaben für heute
     * und morgen (ICU über den Formatter, in der Sprache der Seite).
     */
    public static function texte(): array
    {
        if (str_starts_with(Yii::$app->language, 'de')) {
            // Nur die Texte mit Ortsnamen – neu.js kennt den Ort nicht und zeigte sonst „{ort}“
            $texte = [];
            foreach (['Wetter in {ort}: {text}, {grad} Grad. Vorhersage öffnen', 'Keine Wetterwarnungen für {ort}'] as $text) {
                $texte[$text] = str_replace('{ort}', \humhub\modules\designwahl\components\Gemeinde::platzhalter('de')['ort'], $text);
            }
            return ['t' => $texte];
        }
        $zone = new \DateTimeZone(Yii::$app->formatter->timeZone ?: 'Europe/Berlin');
        $heute = new \DateTimeImmutable('today', $zone);
        $muster = 'EEEE, d MMMM';
        if (class_exists(\IntlDatePatternGenerator::class)) {
            $muster = (new \IntlDatePatternGenerator(Yii::$app->language))->getBestPattern('EEEEdMMMM') ?: $muster;
        }
        $datum = fn(\DateTimeImmutable $d) => Yii::$app->formatter->asDate($d->format('Y-m-d'), $muster); // ohne Uhrzeit: keine Zeitzonen-Umrechnung (sonst Vortag)
        return [
            'sprache' => Yii::$app->language,
            'tag' => $heute->format('Y-m-d'),
            'heute' => $datum($heute),
            'morgen' => $datum($heute->modify('+1 day')),
            'dezimal' => Yii::$app->formatter->decimalSeparator ?: '.',
            't' => [
                'Gute Nacht,' => Yii::t('DesignwahlModule.base', 'Gute Nacht,'),
                'Guten Morgen,' => Yii::t('DesignwahlModule.base', 'Guten Morgen,'),
                'Hallo,' => Yii::t('DesignwahlModule.base', 'Hallo,'),
                'Guten Abend,' => Yii::t('DesignwahlModule.base', 'Guten Abend,'),
                'Vorhersage für heute und morgen' => Yii::t('DesignwahlModule.base', 'Vorhersage für heute und morgen'),
                'Wetter in {ort}: {text}, {grad} Grad. Vorhersage öffnen' => \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', 'Wetter in {ort}: {text}, {grad} Grad. Vorhersage öffnen'),
                'Regen bis {prozent} %' => Yii::t('DesignwahlModule.base', 'Regen bis {prozent} %'),
                'Regen kaum' => Yii::t('DesignwahlModule.base', 'Regen kaum'),
                '{menge} l/m²' => Yii::t('DesignwahlModule.base', '{menge} l/m²'),
                'Wind bis {wind} km/h' => Yii::t('DesignwahlModule.base', 'Wind bis {wind} km/h'),
                'Böen {boeen} km/h' => Yii::t('DesignwahlModule.base', 'Böen {boeen} km/h'),
                '{von} – {bis} Uhr' => Yii::t('DesignwahlModule.base', '{von} – {bis} Uhr'),
                'Gemessen in {station}' => Yii::t('DesignwahlModule.base', 'Gemessen in {station}'),
                'Gemessen in {station} um {zeit} Uhr' => Yii::t('DesignwahlModule.base', 'Gemessen in {station} um {zeit} Uhr'),
                '{von} bis {bis} Uhr' => Yii::t('DesignwahlModule.base', '{von} bis {bis} Uhr'),
                '{von} Uhr' => Yii::t('DesignwahlModule.base', '{von} Uhr'),
                'Keine Wetterwarnungen für {ort}' => \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', 'Keine Wetterwarnungen für {ort}'),
                'Heute' => Yii::t('DesignwahlModule.base', 'Heute'),
                'Stündliche Vorhersage' => Yii::t('DesignwahlModule.base', 'Stündliche Vorhersage'),
                'Morgen, {datum}' => Yii::t('DesignwahlModule.base', 'Morgen, {datum}'),
                'Vorhersage und Warnungen: Deutscher Wetterdienst (über Bright Sky), Stand {zeit} Uhr. Prozentwerte: Regenwahrscheinlichkeit.' => Yii::t('DesignwahlModule.base', 'Vorhersage und Warnungen: Deutscher Wetterdienst (über Bright Sky), Stand {zeit} Uhr. Prozentwerte: Regenwahrscheinlichkeit.'),
                'Vorhersage wird geladen …' => Yii::t('DesignwahlModule.base', 'Vorhersage wird geladen …'),
                'Die Vorhersage ist gerade nicht erreichbar. Bitte später noch einmal versuchen.' => Yii::t('DesignwahlModule.base', 'Die Vorhersage ist gerade nicht erreichbar. Bitte später noch einmal versuchen.'),
                'Was steht an?' => Yii::t('DesignwahlModule.base', 'Was steht an?'),
                'Hinweis aufklappen' => Yii::t('DesignwahlModule.base', 'Hinweis aufklappen'),
                'Hinweis einklappen' => Yii::t('DesignwahlModule.base', 'Hinweis einklappen'),
                'Notdienste, Öffnungszeiten, Spritpreise und Termine' => Yii::t('DesignwahlModule.base', 'Notdienste, Öffnungszeiten, Spritpreise und Termine'),
            ],
        ];
    }

    /**
     * Space-Bild bzw. Kürzel durch das eigene Symbol ersetzen – nur per CSS im neuen Design, die hinterlegten
     * Space-Bilder bleiben unverändert (klassisches Design). object-position schiebt das Originalbild aus dem
     * sichtbaren Bereich, das Symbol liegt als Hintergrund darunter.
     */
    private function spaceSymbole(string $baseUrl): void
    {
        $css = '';
        $urls = array_map(fn($u) => \humhub\modules\designwahl\components\Gemeinde::spaceUrl($u) ?? $u, array_keys(self::SPACE_SYMBOLE));
        $spaces = Space::find()->select(['id', 'url', 'visibility'])->where(['url' => $urls])->all();
        foreach ($spaces as $space) {
            $symbol = self::spaceSymbol($space->url);
            // Private Spaces nicht im Quelltext verraten: nur Mitgliedern und Administratoren
            if ($symbol === null || (int)$space->visibility === Space::VISIBILITY_NONE
                && (Yii::$app->user->isGuest || !Yii::$app->user->isAdmin() && !$space->isMember())) {
                continue;
            }
            $svg = self::symbolUrl($symbol);
            $css .= "html.design-neu img.space-profile-image-{$space->id}{display:inline-block!important;object-position:-9999px 0;"
                . "background:url(\"{$svg}\") center/cover no-repeat;border-radius:50%!important}"
                . "html.design-neu .space-profile-acronym-{$space->id}{display:none!important}";
        }
        $konten = User::find()->select(['contentcontainer_id', 'username'])->where(['username' => array_keys(self::KONTO_SYMBOLE)])->all();
        foreach ($konten as $konto) {
            $svg = self::symbolUrl(self::KONTO_SYMBOLE[$konto->username]);
            $css .= "html.design-neu img[data-contentcontainer-id=\"{$konto->contentcontainer_id}\"]:not([class*=space-profile-image]){object-position:-9999px 0;"
                . "background:url(\"{$svg}\") center/cover no-repeat;border-radius:50%!important}";
        }
        if ($css !== '') {
            $this->view->registerCss($css, [], 'designwahl-spaces');
        }
    }
}
