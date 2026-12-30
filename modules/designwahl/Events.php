<?php

namespace humhub\modules\designwahl;

use humhub\modules\content\widgets\PermaLink;
use humhub\modules\ui\menu\MenuLink;
use humhub\modules\ui\menu\WidgetMenuEntry;
use Yii;
use yii\helpers\Url;

class Events
{
    /** Profilmenü (oben rechts): Umschalter auf das jeweils andere Design */
    public static function onAccountTopMenuInit($event)
    {
        try {
            /** @var Module $module */
            $module = Yii::$app->getModule('designwahl');
            if (Yii::$app->user->isGuest || !$module->umschalterAnzeigen) {
                return;
            }
            $other = $module->getDesign() === 'neu' ? 'klassisch' : 'neu';
            $event->sender->addEntry(new MenuLink([
                'label' => Yii::t('DesignwahlModule.base', 'Design: {name}', ['name' => Module::designText($other)]),
                'url' => Url::to(['/designwahl/wechsel', 'design' => $other]),
                'icon' => $other === 'neu' ? 'magic' : 'undo',
                'sortOrder' => 650,
                'htmlOptions' => ['data-method' => 'post', 'data-pjax-prevent' => 1],
            ]));
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Kontoeinstellungen: „Meine Daten“ (Auskunft nach Art. 15 DSGVO, AuskunftController) */
    public static function onAccountMenuInit($event)
    {
        try {
            $event->sender->addEntry(new MenuLink([
                'label' => Yii::t('DesignwahlModule.base', 'Meine Daten'),
                'url' => Url::to(['/designwahl/auskunft/index']),
                'icon' => 'database',
                'sortOrder' => 900,
                'isActive' => Yii::$app->controller?->uniqueId === 'designwahl/auskunft',
            ]));
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /**
     * Ersatz-Widgets: Space-Kopf ohne Zähler und ohne „Einladen“, Mitgliederkasten und Space-Verzeichnis ohne
     * Mitgliederzahl, Profilkopf ohne Follower/Folgt, Mitgliederseite ohne „Neue Leute einladen“;
     * Admin-Benutzerliste standardmäßig nach „Zuletzt aktiv“ absteigend
     */
    public static function onBeforeRequest($event)
    {
        components\Umzug::weiterleiten(); // Aufrufe unter einer früheren Adresse
        Yii::$container->set(\humhub\modules\space\widgets\HeaderCounterSet::class, widgets\SpaceZaehler::class);
        Yii::$container->set(\humhub\modules\space\widgets\Members::class, widgets\SpaceMitglieder::class);
        Yii::$container->set(\humhub\modules\space\widgets\SpaceDirectoryIcons::class, widgets\SpaceVerzeichnisSymbole::class);
        Yii::$container->set(\humhub\modules\user\widgets\ProfileHeaderCounterSet::class, widgets\ProfilZaehler::class);
        // Kalender-Erinnerungen systemweit aus: kein Link am Termin, und keine neuen Erinnerungen speichern
        // (weder am Termin noch als Standard für Space/Konto/System; Abfuhr-Erinnerung ist ein eigenes Modul)
        if (class_exists(\humhub\modules\calendar\widgets\ReminderLink::class)) {
            Yii::$container->set(\humhub\modules\calendar\widgets\ReminderLink::class, widgets\OhneErinnerung::class);
            \yii\base\Event::on(\humhub\modules\calendar\models\reminder\CalendarReminder::class,
                \yii\db\BaseActiveRecord::EVENT_BEFORE_INSERT, fn($e) => $e->isValid = false);
        }
        Yii::$container->set(\humhub\modules\space\widgets\InviteButton::class, widgets\OhneEinladen::class);
        Yii::$container->set(\humhub\modules\user\widgets\PeopleHeadingButtons::class, widgets\PersonenKnoepfe::class);
        // Admin-Benutzerliste: zuletzt aktiv oben
        Yii::$container->set(\humhub\modules\admin\models\UserSearch::class, models\BenutzerSuche::class);
    }

    /**
     * HumHub erwartet englische Ausgangstexte; unsere Module sind deutsch geschrieben. Mit Ausgangssprache „de“
     * bleiben deutsche Nutzer beim Original, alle anderen bekommen messages/<sprache>/base.php (en-US → en).
     * Auch für die Konsole (Warteschlange: Benachrichtigungen und Mails in der Sprache des Empfängers), daher am
     * Ereignis von yii\base\Application (Web und Konsole).
     */
    public static function uebersetzungenRegistrieren(): void
    {
        self::mailLayout();
        foreach (Module::DEUTSCHE_MODULE as $id) {
            if (Yii::$app->hasModule($id)) {
                Yii::$app->i18n->translations[\humhub\libs\I18NHelper::getModuleTranslationCategory($id) . 'base'] = [
                    'class' => \humhub\components\i18n\ModuleMessageSource::class,
                    'moduleId' => $id,
                    'sourceLanguage' => 'de',
                ];
            }
        }
    }

    /**
     * Mails im Stil der App (seit 01.11.2026): Rahmen und Knopf als eigene Dateien über die pathMap des Mailer-Themes
     * (Einzeldatei-Einträge, HumHub-Kern bleibt unverändert). Läuft bei jedem Start, auch in der Konsole/Warteschlange,
     * aus der die meisten Mails kommen.
     */
    public static function mailLayout(): void
    {
        try {
            $theme = Yii::$app->mailer->view->theme;
            if ($theme instanceof \humhub\components\Theme) {
                $theme->applyTo(''); // Standard-pathMap füllen, bevor wir ergänzen
                $theme->pathMap['@humhub/views/mail/layouts/html.php'] = ['@designwahl/views/mail/layout.php'];
                $theme->pathMap['@humhub/widgets/mails/views/mailButton.php'] = ['@designwahl/views/mail/button.php'];
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Fußzeile (beide Designs, auch Anmeldeseite): Link zum öffentlichen Quellcode (AGPL-3.0 § 13), nach den Rechtstexten */
    public static function onFooterMenuInit($event)
    {
        try {
            $event->sender->addEntry(new MenuLink([
                'label' => Yii::t('DesignwahlModule.base', 'Quellcode'),
                'url' => 'https://github.com/scream05/uffiapp',
                'sortOrder' => 900,
                'htmlOptions' => ['target' => '_blank', 'rel' => 'noopener'],
            ]));
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /**
     * Neues Design: Hauptmenü (Handy: Leiste unten) = Übersicht, Termine, Abfuhr, Mangel melden, Mehr.
     * Auswahl und Reihenfolge je Konto (Module::getLeiste); was am Gerät nicht passt, zeigt neu.js unter „Mehr“.
     * Alle übrigen Punkte (Kalender, Spaces …) wandern ins Fach „Mehr“ (widgets/DesignNeu).
     */
    public static function onTopMenuRun($event)
    {
        try {
            /** @var \humhub\widgets\TopMenu $menu */
            $menu = $event->sender;
            // Menüpunkt „Spaces“ (Space-Verzeichnis) nur für Admins – in beiden Designs und im Fach „Mehr“
            if (Yii::$app->user->isGuest || !Yii::$app->user->isAdmin()) {
                if (($spaces = $menu->getEntryById('spaces')) !== null) {
                    $menu->removeEntry($spaces);
                }
            }
            /** @var Module $module */
            $module = Yii::$app->getModule('designwahl');
            if ($module->getDesign() !== 'neu') {
                return;
            }
            // „Kalender“ (alle Kalender) doppelt sich mit „Termine“ in der Leiste – im neuen Design nur für Admins
            if (!Yii::$app->user->isAdmin()) {
                foreach ($menu->getEntries() as $entry) {
                    if ($entry instanceof MenuLink && preg_match('~/calendar(/global(/index)?)?/?$~', (string)$entry->getUrl())) {
                        $menu->removeEntry($entry);
                    }
                }
            }
            $mehrAktiv = false;
            Module::$mehrAusMenue = [];
            foreach ($menu->getEntries() as $entry) {
                if ($entry->getId() === 'dashboard') {
                    $entry->setLabel(Yii::t('DesignwahlModule.base', 'Übersicht'));
                    $entry->setIcon('home');
                    $entry->setSortOrder(100);
                    continue;
                }
                // Uffi ist ein eigenes Ziel (Module::MEHR) und damit frei einsortierbar
                if ($entry instanceof MenuLink && !str_contains((string)$entry->getUrl(), '/ki-assistent/chat')) {
                    Module::$mehrAusMenue[] = $entry;
                    $mehrAktiv = $mehrAktiv || $entry->getIsActive();
                }
                $menu->removeEntry($entry);
            }
            [$leiste, $mehr] = $module->getLeiste();
            $ziele = Module::ziele();
            $aktuell = Module::aktuellesZiel();
            $sort = 110;
            foreach ($leiste as $id) {
                [, $icon, $spaceUrl, $route] = $ziele[$id];
                $menu->addEntry(new MenuLink([
                    'id' => 'dn-' . $id,
                    'label' => Module::zielText($id),
                    'url' => Module::zielUrl($spaceUrl, $route),
                    'icon' => $icon,
                    'sortOrder' => $sort += 10,
                    'isActive' => $id === $aktuell,
                    'htmlOptions' => ['data-dn-ziel' => $id] + ($id === 'uffi' ? ['data-dn-uffi' => 1] : []),
                ]));
            }
            $mehrAktiv = $mehrAktiv || in_array($aktuell, $mehr, true);
            $menu->addEntry(new MenuLink([
                'id' => 'dn-mehr',
                'label' => Yii::t('DesignwahlModule.base', 'Mehr'),
                'url' => '#',
                'icon' => 'th-large',
                'sortOrder' => 900,
                'isActive' => $mehrAktiv,
                'htmlOptions' => ['data-dn-mehr' => 1, 'data-pjax-prevent' => 1, 'aria-haspopup' => 'dialog', 'aria-controls' => 'dn-mehr'],
            ]));
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Neues Design: Stylesheet laden und html.design-neu setzen (nur beim vollen Seitenaufbau, bleibt bei PJAX) */
    /**
     * Gäste: im Menü neben Beiträgen (Drei-Punkte-Knopf) nur „Permalink“ – z. B. keine „Teilnehmer“-Liste
     * bei Terminen und keine Trennlinien.
     */
    /** Beitragsmenü: „Bildbeschreibungen“ bei Beiträgen mit Bildern, für alle, die den Beitrag bearbeiten dürfen */
    public static function onWallEntryControlsInit($event)
    {
        try {
            $record = $event->sender->object;
            if (Yii::$app->user->isGuest || !$record instanceof \humhub\modules\content\components\ContentActiveRecord
                || $record->content === null || $record->content->isNewRecord) {
                return;
            }
            if (components\Bildtext::darfBearbeiten($record) && components\Bildtext::bilder($record)) {
                $event->sender->addWidget(widgets\BildtextLink::class, ['record' => $record], ['sortOrder' => 250]);
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Kommentare aus: Link „Kommentieren“ (auch in Dateien/Galerie) entfernen */
    public static function onWallEntryLinksRun($event)
    {
        if (Module::kommentareAus()) {
            $event->sender->removeWidget(\humhub\modules\comment\widgets\CommentLink::class);
        }
    }

    /** Kommentare aus: Kommentarliste und Eingabefeld unter Beiträgen entfernen */
    public static function onWallEntryAddonsRun($event)
    {
        if (Module::kommentareAus()) {
            $event->sender->removeWidget(\humhub\modules\comment\widgets\Comments::class);
        }
    }

    public static function onWallEntryControlsRun($event)
    {
        try {
            /** @var \humhub\modules\content\widgets\WallEntryControls $menu */
            $menu = $event->sender;
            if (!Yii::$app->user->isGuest) {
                foreach ($menu->getEntries() as $entry) {
                    // „Kommentare sperren/entsperren“ ist ohne Kommentare sinnlos
                    if (Module::kommentareAus() && $entry instanceof WidgetMenuEntry
                        && $entry->widgetClass === 'humhub\\modules\\content\\widgets\\LockCommentsLink') {
                        $menu->removeEntry($entry);
                    }
                }
                // Eintrag „Teilnehmer“ bei Terminen nur für alle, die die Teilnehmerliste sehen dürfen
                foreach ($menu->getEntries() as $entry) {
                    if ($entry instanceof WidgetMenuEntry
                        && $entry->widgetClass === 'humhub\\modules\\calendar\\widgets\\ParticipantsLink'
                        && !self::darfTeilnehmerSehen($entry->widgetOptions['entry']->id ?? null)) {
                        $menu->removeEntry($entry);
                    }
                }
                return;
            }
            foreach ($menu->getEntries() as $entry) {
                if (!($entry instanceof WidgetMenuEntry && $entry->widgetClass === PermaLink::class)) {
                    $menu->removeEntry($entry);
                }
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Seitentitel, die HumHub englisch oder ohne Aussage lässt (2.4.2), je Controller/Aktion (übersetzt) */
    private static function titel(string $controller): ?string
    {
        return match ($controller) {
            'calendar/global' => Yii::t('DesignwahlModule.base', 'Kalender'),
            'user/auth' => Yii::t('DesignwahlModule.base', 'Anmelden'),
            'user/registration' => Yii::t('DesignwahlModule.base', 'Registrieren'),
            'user/password-recovery' => Yii::t('DesignwahlModule.base', 'Passwort vergessen'),
            'ki-assistent/chat' => \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', '{assistent} – KI-Assistent'),
            default => null,
        };
    }

    private static function rechtstext(?string $pageKey): ?string
    {
        return match ($pageKey) {
            'privacy' => Yii::t('DesignwahlModule.base', 'Datenschutzerklärung'),
            'imprint' => Yii::t('DesignwahlModule.base', 'Impressum'),
            'terms' => Yii::t('DesignwahlModule.base', 'Nutzungsbedingungen'),
            'cookies' => Yii::t('DesignwahlModule.base', 'Cookies'),
            default => null,
        };
    }

    /**
     * Fertige HTML-Seite kurz vor dem Senden: Zoom erlauben (das Layout der Anmeldeseite im Kern und das des
     * 2FA-Moduls sperren ihn mit maximum-scale=1, WCAG 1.4.4) und fehlende deutsche Seitentitel setzen.
     */
    public static function onResponseBeforeSend($event)
    {
        try {
            $response = $event->sender;
            // Vor dem Senden steht die Seite noch in data (content füllt Yii erst danach)
            if (!is_string($response->data) || $response->format !== \yii\web\Response::FORMAT_HTML
                || !str_contains($response->data, '<title>')) {
                return;
            }
            $html = preg_replace('/(<meta name="viewport" content="[^"]*?),\s*maximum-scale=1(\.0)?/', '$1', $response->data, 1);
            // Kein automatischer Dunkelmodus des Browsers (Chrome „Dunkles Design für Websites“ u. ä. färbt die Seite sonst
            // selbst um, die App hat kein eigenes dunkles Design)
            if (!str_contains($html, 'name="color-scheme"')) {
                $html = preg_replace('/<head([^>]*)>/', '<head$1>' . "\n" . '<meta name="color-scheme" content="only light">', $html, 1);
            }
            $controller = Yii::$app->controller;
            $titel = $controller ? self::titel($controller->uniqueId) : null;
            if ($controller && $controller->uniqueId === 'legal/page') {
                $pageKey = Yii::$app->request->get('pageKey');
                $titel = self::rechtstext(is_string($pageKey) ? $pageKey : null);
                // Arabische Rechtstexte von rechts nach links (HumHub selbst kennt keine RTL-Darstellung)
                if (Yii::$app->language === 'ar') {
                    $html = preg_replace('/<div (?=[^>]*data-ui-widget="legal\.Content")/', '<div dir="rtl" ', $html);
                }
            }
            if ($titel !== null) {
                $name = Yii::$app->name;
                $html = preg_replace('#<title>[^<]*</title>#', '<title>' . \yii\helpers\Html::encode($titel . ' - ' . $name) . '</title>', $html, 1);
            }
            $response->data = $html;
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    public static function onLayoutAddons($event)
    {
        try {
            if (Yii::$app->request->isPjax) {
                return;
            }
            /** @var Module $module */
            $module = Yii::$app->getModule('designwahl');
            assets\BarrierefreiAsset::register(Yii::$app->view);
            if (!str_starts_with(Yii::$app->language, 'de')) { // barrierefrei.js ist deutsch geschrieben
                Yii::$app->view->registerJs('window.bfText = ' . json_encode(self::barrierefreiTexte(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';',
                    \yii\web\View::POS_HEAD, 'barrierefrei-texte');
            }
            if ($module->getDesign() === 'neu') {
                $event->sender->addWidget(widgets\DesignNeu::class);
            }
            assets\KalenderAsset::register(Yii::$app->view);
            assets\AufwachenAsset::register(Yii::$app->view);
            assets\ViewportAsset::register(Yii::$app->view);
            if (!Yii::$app->user->isGuest) {
                assets\KennzeichenAsset::register(Yii::$app->view);
            }
            Yii::$app->view->registerJs('window.dnSitzungSek = ' . (int) Yii::$app->user->authTimeout . ';', \yii\web\View::POS_HEAD, 'dn-sitzung');
            if (Yii::$app->user->isGuest) {
                self::abbrechenKnopf();
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Übersetzte Texte für barrierefrei.js (Schlüssel = deutscher Text) */
    private static function barrierefreiTexte(): array
    {
        return [
            'Zum Inhalt springen' => Yii::t('DesignwahlModule.base', 'Zum Inhalt springen'),
            'Suche' => Yii::t('DesignwahlModule.base', 'Suche'),
            'Suchen' => Yii::t('DesignwahlModule.base', 'Suchen'),
            'Filter' => Yii::t('DesignwahlModule.base', 'Filter'),
            'Schließen' => Yii::t('DesignwahlModule.base', 'Schließen'),
            'Menü' => Yii::t('DesignwahlModule.base', 'Menü'),
            'Weitere Aktionen' => Yii::t('DesignwahlModule.base', 'Weitere Aktionen'),
            'Hinzufügen' => Yii::t('DesignwahlModule.base', 'Hinzufügen'),
            'Bearbeiten' => Yii::t('DesignwahlModule.base', 'Bearbeiten'),
            'Löschen' => Yii::t('DesignwahlModule.base', 'Löschen'),
            'Einstellungen' => Yii::t('DesignwahlModule.base', 'Einstellungen'),
            'Benachrichtigungen' => Yii::t('DesignwahlModule.base', 'Benachrichtigungen'),
            'Nachrichten' => Yii::t('DesignwahlModule.base', 'Nachrichten'),
            'Sortierung' => Yii::t('DesignwahlModule.base', 'Sortierung'),
            'Sprache' => Yii::t('DesignwahlModule.base', 'Sprache'),
            'Auswahl' => Yii::t('DesignwahlModule.base', 'Auswahl'),
            'Tabelle, seitlich scrollbar' => Yii::t('DesignwahlModule.base', 'Tabelle, seitlich scrollbar'),
            'ALTCHA-Website öffnen' => Yii::t('DesignwahlModule.base', 'ALTCHA-Website öffnen'),
            'Menü des Bereichs' => Yii::t('DesignwahlModule.base', 'Menü des Bereichs'),
            'Wem das gefällt' => Yii::t('DesignwahlModule.base', 'Wem das gefällt'),
            'Passwort anzeigen' => Yii::t('DesignwahlModule.base', 'Passwort anzeigen'),
        ];
    }

    /**
     * Anmelde-/Registrierungsseite (eigenes Layout ohne Menü): Knopf „Abbrechen“ oben,
     * führt zur Seite zurück, von der man kam (sonst Startseite). Wichtig auf dem Handy ohne Zurück-Taste.
     */
    private static function abbrechenKnopf()
    {
        // Nur auf der ganzen Anmelde-/Registrierungsseite, nicht in nachgeladenen Teilen (Stream, Modals)
        $controller = Yii::$app->controller;
        if (Yii::$app->request->isAjax || $controller === null
            || !in_array($controller->uniqueId, ['user/auth', 'user/registration'], true)) {
            return;
        }
        $view = Yii::$app->view;
        $view->registerCss(<<<CSS
.dn-abbrechen { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 14px; padding: 9px 16px;
    border-radius: 999px; background: rgba(255,255,255,.92); color: #1f2a37; font-weight: 600; text-decoration: none; }
.dn-abbrechen:hover, .dn-abbrechen:focus { background: #fff; color: #1f2a37; text-decoration: none; }
.dn-abbrechen-zeile { max-width: 380px; margin: 0 auto; text-align: left; }
.dn-grund { margin: 0 0 14px; padding: 10px 12px; border-radius: 10px; background: #eef3f7; color: #1f2a37; text-align: left; font-size: 14px; line-height: 1.45; }
CSS);
        $view->registerJs(strtr(<<<'JS'
(function () {
    if (!document.body.classList.contains('login-container') || document.querySelector('.dn-abbrechen')) return;
    var schluessel = 'dnAbbrechenZiel', ziel = null;
    try {
        var r = document.referrer ? new URL(document.referrer) : null;
        if (r && r.origin === location.origin && r.pathname.indexOf('/user/') !== 0) {
            ziel = r.pathname + r.search + r.hash;
            sessionStorage.setItem(schluessel, ziel);
        } else {
            ziel = sessionStorage.getItem(schluessel);
        }
    } catch (e) {}
    var form = document.getElementById('login-form') || document.getElementById('create-account-form')
        || document.querySelector('.login-container .panel');
    if (!form) return;
    var zeile = document.createElement('div');
    zeile.className = 'dn-abbrechen-zeile';
    zeile.innerHTML = '<a class="dn-abbrechen" href="#" data-pjax-prevent><i class="fa fa-chevron-left"></i> </a>';
    zeile.firstChild.appendChild(document.createTextNode(DN_ABBRECHEN));
    zeile.firstChild.href = ziel || '/';
    form.parentNode.insertBefore(zeile, form);
    // Grund für die Anmeldung (components/Ruecksprung.php), im Kasten über den Feldern
    var grund = DN_GRUND, koerper = form.querySelector('.panel-body') || form;
    if (grund) {
        var p = document.createElement('p');
        p.className = 'dn-grund';
        p.setAttribute('role', 'note');
        p.textContent = grund;
        koerper.insertBefore(p, koerper.firstChild);
    }
})();
JS, ['DN_GRUND' => json_encode(components\Ruecksprung::hinweis(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG), 'DN_ABBRECHEN' => json_encode(Yii::t('DesignwahlModule.base', 'Abbrechen'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)]), \yii\web\View::POS_END);
    }

    /** Eigene Views: Original-Ordner => Ordner in designwahl */
    const ANSICHTEN = [
        '@calendar/widgets/views' => '@designwahl/views/calendar/widgets', // nur wallEntry.php (Teilnahme-Knöpfe) + participants.php (Liste nur für Bearbeiter), Rest Original
        '@calendar/views/common' => '@designwahl/views/calendar/common', // nur defaultConfig.php (ohne Reiter „Erinnerung“)
        '@calendar/views/global' => '@designwahl/views/calendar/global', // nur index.php (ohne Kopf und Filterleiste)
        '@calendar/views/view' => '@designwahl/views/calendar/view', // nur index.php (ohne Filterleiste und Export-/Einstellknopf)
        '@humhub/modules/space/widgets/views' => '@designwahl/views/space/widgets', // nur profileHeaderControls.php (Leiste nur für Admins)
        '@humhub/modules/file/widgets/views' => '@designwahl/views/file/widgets', // nur showFiles.php (Alt-Text aus der Bildbeschreibung)
        '@humhub/modules/content/widgets/stream/views' => '@designwahl/views/content/stream', // nur wallStreamEntryHeader.php (Space-Bild im Beitragskopf)
        '@humhub/modules/user/views/account' => '@designwahl/views/user/account', // nur delete.php (Häkchen „Inhalte mitlöschen“)
        '@humhub/modules/admin/views/user' => '@designwahl/views/admin/user', // nur list.php (Spalte „Zuletzt aktiv“)
    ];

    /** Kontolöschung mit Häkchen „Inhalte mitlöschen“: [Konto-ID] zwischen beforeAction und afterAction */
    private static ?int $inhalteLoeschenFuer = null;

    /** Nach erfolgreicher Kontolöschung (Status „gelöscht“) mit Häkchen: Inhalte im Hintergrund löschen */
    public static function onControllerAfterAction($event)
    {
        try {
            components\Ruecksprung::nachAktion($event);
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl'); // Anmeldung und Registrierung dürfen daran nicht scheitern
        }
        if (self::$inhalteLoeschenFuer === null) {
            return;
        }
        $id = self::$inhalteLoeschenFuer;
        self::$inhalteLoeschenFuer = null;
        try {
            $user = \humhub\modules\user\models\User::findOne($id);
            if ($user !== null && (int)$user->status === \humhub\modules\user\models\User::STATUS_SOFT_DELETED) {
                Yii::$app->queue->push(new jobs\InhalteLoeschen(['user_id' => $id]));
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /** Teilnehmerliste eines Termins: nur wer ihn bearbeiten darf (Ersteller, Space-Admins, Admins) */
    public static function darfTeilnehmerSehen($eintragId): bool
    {
        if (Yii::$app->user->isGuest) {
            return false;
        }
        $eintrag = \humhub\modules\calendar\models\CalendarEntry::findOne(['id' => (int) $eintragId]);
        return $eintrag !== null && $eintrag->content->canEdit();
    }

    /** Vor jeder Aktion: Termin-Teilnehmerlisten schützen, Gastsprache, eigene Views (ANSICHTEN) einbinden */
    public static function onControllerBeforeAction($event)
    {
        // Mengenlimit für Captcha-Formulare mit Mailversand (Pentest 02.12.2026; Einmal-Captcha macht seit 1.19.6 der Kern)
        components\CaptchaSchutz::vorAktion($event);
        if (!$event->isValid) {
            return;
        }
        self::gastOhneServiceWorker($event->action->controller->uniqueId);
        components\Ruecksprung::vorAktion($event);
        // Teilnehmerlisten von Terminen (Namen der Teilnehmer) nur für alle, die den Termin bearbeiten dürfen
        // (Ersteller, Space-Admins, Admins) – Gäste und Mitglieder sehen nur die Anzahl, auch nicht über die Adresse
        if ($event->action->controller->uniqueId === 'calendar/entry'
            && in_array($event->action->id, ['modal-participants', 'participants-list'], true)
            && !self::darfTeilnehmerSehen(Yii::$app->request->get('id'))) {
            throw new \yii\web\ForbiddenHttpException();
        }
        // Kommentare aus: auch kein Schreiben, Bearbeiten oder Anzeigen über die Adresse (comment/perma leitet nur zum Beitrag)
        if ($event->action->controller->uniqueId === 'comment/comment' && Module::kommentareAus()) {
            throw new \yii\web\ForbiddenHttpException(Yii::t('DesignwahlModule.base', 'Kommentare sind auf dieser Plattform abgeschaltet.'));
        }
        if ($event->action->controller->uniqueId === 'user/account' && $event->action->id === 'delete'
            && Yii::$app->request->isPost && Yii::$app->request->post('inhalteLoeschen') === '1' && !Yii::$app->user->isGuest) {
            self::$inhalteLoeschenFuer = (int)Yii::$app->user->id;
        }
        try {
            self::gastSprache();
            // Übersetzte Rechtstexte verlinken die verbindliche deutsche Fassung (…&sprache=de, nur für diesen Aufruf)
            if ($event->action->uniqueId === 'legal/page/view' && Yii::$app->request->get('sprache') === 'de') {
                Yii::$app->language = 'de';
            }
            // Seitentitel der Übersicht: HumHub setzt ihn schon in init(), bei Gästen also noch vor gastSprache()
            if ($event->sender instanceof \humhub\modules\dashboard\controllers\DashboardController) {
                $event->sender->setPageTitle(Yii::t('DesignwahlModule.base', 'Übersicht'));
            }
            self::linkVorschau($event->action);
            $theme = Yii::$app->view->theme;
            if ($theme !== null) {
                $theme->applyTo(''); // füllt die Standard-pathMap des Themes, bevor wir ergänzen
                foreach (self::ANSICHTEN as $original => $eigene) {
                    if (Yii::getAlias($original, false) !== false) {
                        $theme->pathMap[$original] = [$eigene];
                    }
                }
            }
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    /**
     * Link-Vorschau (WhatsApp, Facebook, Messenger: og:/twitter:-Angaben). HumHub nimmt sonst das hochgeladene
     * Space-Bild (im Design „Uffi frisch“ längst ersetzt) und als Titel nur den Space-Namen. Wir setzen vorher:
     *  - Termin (calendar/entry/view): Titel, „Zeit · Ort“, Plakat (Vorschau des ersten angehängten Bildes)
     *  - Seiten in Spaces mit eigenem Symbol: das Symbol als PNG (resources/spaces/<name>.png, WhatsApp kann kein SVG)
     * ViewMeta überspringt Angaben, deren Schlüssel schon gesetzt sind.
     */
    private static function linkVorschau($action): void
    {
        $controller = $action->controller;
        $view = $controller->getView();
        $titel = $text = $bild = null;
        if ($controller->uniqueId === 'calendar/entry' && $action->id === 'view') {
            $entry = \humhub\modules\calendar\models\CalendarEntry::findOne(['id' => (int)Yii::$app->request->get('id')]);
            if ($entry !== null && $entry->content->canView()) {
                $titel = $entry->title;
                $text = trim(strip_tags($entry->getFormattedTime()) . ($entry->location ? ' · ' . $entry->location : ''));
                $datei = \humhub\modules\file\models\File::find()->where(['object_model' => get_class($entry), 'object_id' => $entry->id])
                    ->andWhere(['like', 'mime_type', 'image/%', false])->orderBy(['id' => SORT_ASC])->one();
                $vorschau = new \humhub\modules\file\converter\PreviewImage();
                if ($datei !== null && $vorschau->applyFile($datei)) {
                    $bild = Url::to($vorschau->getUrl(), true);
                }
            }
        }
        $space = $controller instanceof \humhub\modules\content\components\ContentContainerController ? $controller->contentContainer : null;
        if ($bild === null && $space instanceof \humhub\modules\space\models\Space && widgets\DesignNeu::spaceSymbol($space->url) !== null) {
            $bild = Url::to(widgets\DesignNeu::symbolUrl(widgets\DesignNeu::spaceSymbol($space->url), 'png'), true);
        }
        if ($titel !== null) {
            $view->registerMetaTag(['property' => 'og:title', 'content' => mb_substr($titel, 0, 90)], 'og:title');
            $view->registerMetaTag(['property' => 'twitter:title', 'content' => mb_substr($titel, 0, 90)], 'twitter:title');
        }
        if ($text) {
            $view->registerMetaTag(['property' => 'og:description', 'content' => mb_substr($text, 0, 200)], 'og:description');
            $view->registerMetaTag(['property' => 'twitter:description', 'content' => mb_substr($text, 0, 200)], 'twitter:description');
        }
        if ($bild !== null) {
            $view->registerMetaTag(['property' => 'og:image', 'content' => $bild], 'og:image');
            $view->registerMetaTag(['name' => 'twitter:image', 'content' => $bild], 'twitter:image');
        }
    }

    /**
     * Gäste: „Herunterladen als ICS-Datei“ bei Terminen, die sie sehen dürfen – das Kalendermodul verlangt
     * dafür sonst eine Anmeldung. Gleiche Prüfung und Ausgabe wie ExportController::actionEvent.
     */
    public static function onAppBeforeAction($event)
    {
        // Läuft vor der Zugriffsprüfung des Controllers (die schickt Gäste sonst zur Anmeldung)
        if ($event->action->controller->uniqueId !== 'calendar/export' || $event->action->id !== 'event'
            || !Yii::$app->user->isGuest) {
            return;
        }
        $content = \humhub\modules\content\models\Content::findOne(['id' => Yii::$app->request->get('id')]);
        if (!$content || !$content->getModel() || !$content->canView()
            || !method_exists($content->model, 'generateIcs')) {
            return; // weiter wie bisher (Anmeldeseite)
        }
        $ics = $content->model->generateIcs(true);
        if (empty($ics)) {
            return;
        }
        $uid = method_exists($content->model, 'getUid') && $content->model->getUid() ? $content->model->getUid() : 'termin';
        $event->isValid = false;
        Yii::$app->response->sendContentAsFile(controllers\AboController::ohnePersonen($ics), $uid . '.ics', ['mimeType' => 'text/calendar']);
    }

    /**
     * Gäste: Browsersprache, wenn wir sie anbieten (Reihenfolge des Browsers), sonst Englisch; ohne Angabe Deutsch
     * (seit 15.12.2026, vorher immer Deutsch). Eine selbst gewählte Sprache (Auswahl auf der Anmeldeseite,
     * Cookie „language“) bleibt. Über acceptableLanguages, damit auch spätere autosetLocale() des Kerns dabei bleiben.
     */
    public static function gastSprache()
    {
        $request = Yii::$app->request;
        if (!Yii::$app->user->isGuest || !$request instanceof \yii\web\Request
            || isset($request->cookies['language']) || $request->post('ChooseLanguage') !== null) {
            return;
        }
        $request->setAcceptableLanguages([self::browserSprache($request)]);
        Yii::$app->i18n->autosetLocale();
    }

    private static function browserSprache(\yii\web\Request $request): string
    {
        $standard = Yii::$app->settings->get('defaultLanguage') ?: 'de';
        // Suchmaschinen und Link-Vorschau (WhatsApp, Facebook …) immer Deutsch
        if (preg_match('~bot\b|crawl|spider|slurp|facebookexternalhit|WhatsApp/|preview~i', (string)$request->userAgent)) {
            return $standard;
        }
        $erlaubt = [];
        foreach (array_keys(Yii::$app->i18n->getAllowedLanguages()) as $sprache) {
            $erlaubt[strtolower(strtok($sprache, '-_'))] ??= $sprache; // nur der Sprachteil: en-GB → en-US, de-AT → de
        }
        $andere = false;
        foreach ($request->getAcceptableLanguages() as $wunsch) {
            $kurz = strtolower((string)strtok((string)$wunsch, '-_'));
            if (isset($erlaubt[$kurz])) {
                return $erlaubt[$kurz];
            }
            $andere = $andere || preg_match('~^[a-z]{2,3}$~', $kurz);
        }
        return $andere ? ($erlaubt['en'] ?? $standard) : $standard;
    }

    /**
     * Kalender: Kategorien als Knöpfe über dem Kalender – setzt den Kategorie-Filter der Filterleiste,
     * bei Gästen (ohne Filterleiste) direkt den Filter des Kalenders. Erneuter Klick hebt ihn auf.
     * Gilt in beiden Designs.
     */
    public static function onCalendarTypeLegend($event)
    {
        try {
            /** @var \humhub\modules\calendar\widgets\CalendarTypeLegend $legend */
            $legend = $event->sender;
            if ($event->result !== '') {
                $event->result = $legend->view->render('@designwahl/widgets/views/kalenderLegende', [
                    'types' => $legend->getCalendarTypes(),
                ]);
            }
            $event->result .= self::oeffnungszeiten($legend) . self::kalenderAbo($legend);
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /** Abfallkalender: Kasten mit Öffnungszeiten von Wertstoffhof und Kompostplatz */
    private static function oeffnungszeiten($legend): string
    {
        $space = $legend->contentContainer;
        if (!$space instanceof \humhub\modules\space\models\Space || $space->url !== 'abfall-and-termine' || !Yii::$app->hasModule('oeffnungszeiten')) {
            return '';
        }
        return \humhub\modules\oeffnungszeiten\components\Zeiten::ortszeit(fn() => $legend->view->render('@designwahl/widgets/views/oeffnungszeiten'));
    }

    /** Kasten „Kalender abonnieren“ (öffentliche Abos ohne Konto) für Veranstaltungen und Abfuhrtermine */
    private static function kalenderAbo($legend): string
    {
        $space = $legend->contentContainer;
        if (!$space instanceof \humhub\modules\space\models\Space) {
            return '';
        }
        if (in_array($space->url, controllers\AboController::KALENDER, true)) {
            $abos = [[Yii::t('DesignwahlModule.base', 'Veranstaltungen'), Url::to(['/designwahl/abo', 'kalender' => array_search($space->url, controllers\AboController::KALENDER, true)], true)]];
            $hinweis = '';
        } elseif ($space->url === 'abfall-and-termine' && !components\Gemeinde::get('abfall.gelb_geteilt', components\Gemeinde::slug() === 'uffenheim')) {
            // Gemeinde mit überall gleichen Abfuhrtagen (z. B. Hemmersheim): ein Kalender für alle Ortsteile
            $abos = [[Yii::t('DesignwahlModule.base', 'Abfuhrtermine'), Url::to('/abfall/abfall.ics', true)]];
            $hinweis = '';
        } elseif ($space->url === 'abfall-and-termine') {
            $abos = [
                [Yii::t('DesignwahlModule.base', 'Kernstadt Uffenheim'), Url::to('/abfall/abfall-kernstadt.ics', true)],
                [Yii::t('DesignwahlModule.base', 'Ortsteile'), Url::to('/abfall/abfall-ortsteile.ics', true)],
            ];
            $hinweis = Yii::t('DesignwahlModule.base', 'Restmüll, Bio- und Papiertonne sind überall gleich, die Gelbe Tonne kommt in den Ortsteilen einen Tag später. Bitte den passenden Kalender wählen.');
        } else {
            return '';
        }
        return $legend->view->render('@designwahl/widgets/views/kalenderAbo', ['abos' => $abos, 'hinweis' => $hinweis]);
    }

    /** Kalender: eigene Leiste (Liste/Monat, Zeit- und Kategorie-Knöpfe), Liste ab heute (resources/kalender/kalender-liste.js) */
    public static function onFullCalendar($event)
    {
        try {
            $view = $event->sender->getView();
            $t = fn($s) => Yii::t('DesignwahlModule.base', $s);
            $texte = ['bis' => $t('bis {datum}'), 'liste' => $t('Liste'), 'monat' => $t('Monat'), 'heute' => $t('Heute'),
                'morgen' => $t('Morgen'), 'wochenende' => $t('Wochenende'), 'laeuft' => $t('Läuft gerade'),
                'frueher' => $t('Frühere Termine'), 'spaeter' => $t('Spätere Termine'), 'ansicht' => $t('Ansicht'),
                'zeitraum' => $t('Zeitraum'), 'kategorie' => $t('Kategorie'),
                'weitere' => $t('Weitere anzeigen'), 'vorherige' => $t('Vorherige anzeigen')];
            $view->registerJs('window.dnKalText = ' . json_encode($texte, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';',
                \yii\web\View::POS_HEAD, 'dn-kal-text');
            assets\KalenderListeAsset::register($view);
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /**
     * Filterleiste der Kalender (nur Angemeldete) ganz aus (Wunsch Nutzer, 30.10.2026): „Nur anzeigen“, „Veranstaltungsarten“
     * und im globalen Kalender „Ansicht“/„Kalender“. Es gilt dann der Standard (Meine Kalender, alle); die Gruppen filtern
     * die Knöpfe der Legende (setzen options.types wie bei Gästen).
     */
    public static function onCalendarFilterBar($event)
    {
        $event->isValid = false;
    }

    /**
     * Zahl am App-Symbol: Der sichtbare Push der HumHub-App setzt die Zahl am iPhone nicht, nur die stille Nachricht von
     * fcm-push (kommt sonst nur beim Lesen). Deshalb lösen auch neue Glockenmeldungen und neue private Nachrichten das
     * Ereignis aus; fcm-push schickt dann nach silentUnreadNotificationCountPushDelay die aktuelle Zahl (je Konto ein Auftrag).
     */
    public static function onNotificationInsert($event)
    {
        try {
            if ($event->sender->send_web_notifications && $event->sender->user) {
                \humhub\modules\notification\events\UnreadCountChangedEvent::triggerChanged($event->sender->user);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    public static function onMessageEntryInsert($event)
    {
        try {
            $message = $event->sender->message;
            foreach ($message ? $message->users : [] as $user) {
                if ($user->id != $event->sender->user_id) {
                    \humhub\modules\notification\events\UnreadCountChangedEvent::triggerChanged($user);
                }
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /**
     * Zahl am Symbol der Web-App, auch wenn sie geschlossen ist: Jeder Push an die Web-App (fcm-push, Treiber Fcm)
     * trägt die Zahl in data.notification_count; der Service Worker setzt sie damit. Stille Nachrichten nimmt Safari
     * bei Web-Apps nicht an, daher sinkt die Zahl erst beim Öffnen oder Zurückkehren (resources/kennzeichen/kennzeichen.js).
     */
    public static function onServiceWorkerInit($event)
    {
        $event->sender->additionalJs .= <<<'JS'

self.addEventListener('push', function (event) {
    var anzahl = NaN;
    try {
        var inhalt = event.data && event.data.json();
        anzahl = parseInt(inhalt && inhalt.data && inhalt.data.notification_count, 10);
    } catch (e) {
    }
    if (!isNaN(anzahl) && self.navigator.setAppBadge) {
        event.waitUntil((anzahl > 0 ? self.navigator.setAppBadge(anzahl) : self.navigator.clearAppBadge()).catch(function () {}));
    }
});
JS;
    }

    /**
     * Gäste brauchen weder Push noch die Offline-Seite: Service Worker, Offline-Cache und die Firebase-Datenbank erst nach
     * der Anmeldung im Browser anlegen (§ 25 TDDDG, OH Digitale Dienste der DSK, 22.12.2026). Nicht für die PWA-Adressen
     * selbst: Ohne den Schalter fehlt im Manifest „standalone“, das Symbol auf dem Startbildschirm öffnete dann nur den Browser.
     */
    private static function gastOhneServiceWorker(string $controller): void
    {
        if (Yii::$app->user->isGuest && !str_starts_with($controller, 'web/pwa') && ($web = Yii::$app->getModule('web'))) {
            $web->enableServiceWorker = false;
        }
    }

    /**
     * Eingebettete Inhalte für Gäste: nur ein Link. Der Kern fragt nur Angemeldete nach der Zustimmung
     * (UrlOembed::isAllowedDomain) und lädt für Gäste sofort vom fremden Anbieter.
     */
    public static function onOembedFetch($event)
    {
        if (!Yii::$app instanceof \yii\web\Application || !Yii::$app->user->isGuest) {
            return;
        }
        $url = trim((string)$event->url);
        if (!preg_match('~^https?://~i', $url) || !\humhub\models\UrlOembed::hasOEmbedSupport($url)) {
            return;
        }
        $host = (string)parse_url($url, PHP_URL_HOST);
        $event->setResult(\yii\helpers\Html::tag('div', \yii\helpers\Html::a(
            \yii\helpers\Html::encode(Yii::t('DesignwahlModule.base', 'Externen Inhalt bei {anbieter} öffnen', ['anbieter' => $host])),
            $url, ['target' => '_blank', 'rel' => 'noopener noreferrer']
        ), ['class' => 'oembed_snippet']));
    }

    /** Registrierung: unter „Benutzername“ sagen, welche Zeichen erlaubt sind (HumHub sagt es erst nach dem Fehler, und ungenau) */
    public static function onRegistrationSetForm($event)
    {
        try {
            $def = &$event->sender->definition;
            if (isset($def['elements']['User']['elements']['username'])) {
                $def['elements']['User']['elements']['username']['hint'] = Yii::t('DesignwahlModule.base',
                    'Ohne Leerzeichen – erlaubt sind Buchstaben, Ziffern und _ - . @ (z. B. Max_Muster). Deinen vollen Namen gibst du weiter unten an.');
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /** Statt „Benutzername enthält ungültige Zeichen“ genau sagen, welche Zeichen stören */
    /** Konto gelöscht (Status „gelöscht“, Datensatz bleibt): „Zuletzt aktiv“ entfernen */
    public static function onUserSoftDelete($event)
    {
        try {
            components\ZuletztAktiv::loeschen((int)($event->user ?? $event->sender)->id);
        } catch (\Throwable $e) {
            Yii::error($e);
        }
    }

    public static function onUserAfterValidate($event)
    {
        try {
            $user = $event->sender;
            $name = (string)$user->username;
            $muster = Yii::$app->getModule('user')->validUsernameRegexp;
            if ($name === '' || !$user->hasErrors('username') || preg_match($muster, $name)) {
                return;
            }
            $stoerend = [];
            foreach (preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY) as $z) {
                if (!preg_match($muster, $z)) {
                    $stoerend[$z] = preg_match('/\s/u', $z) ? Yii::t('DesignwahlModule.base', 'Leerzeichen') : '„' . $z . '“';
                }
            }
            $vorschlag = trim(preg_replace('/_+/', '_', preg_replace('/[^\p{L}\d_\-@.]/u', '_', $name)), '_');
            $fehler = $user->getErrors('username');
            $user->clearErrors('username');
            foreach ($fehler as $f) {
                if (!str_contains($f, Yii::t('UserModule.base', 'Username contains invalid characters.'))) {
                    $user->addError('username', $f);
                }
            }
            $user->addError('username', Yii::t('DesignwahlModule.base', 'Der Benutzername darf kein {zeichen} enthalten. Erlaubt sind Buchstaben, Ziffern und _ - . @ – zum Beispiel „{vorschlag}“.',
                ['zeichen' => implode(', ', $stoerend), 'vorschlag' => $vorschlag]));
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /**
     * Empfänger mit Adresse auf .invalid (Platzhalterkonten ohne Postfach) aus jeder Mail streichen;
     * bleibt kein Empfänger übrig, wird die Mail gar nicht verschickt. Ausnahme: Ablage als Datei (Selbsttests).
     */
    public static function onMailBeforeSend($event)
    {
        if (!empty($event->sender->useFileTransport)) {
            return; // nur als Datei abgelegt (Selbsttests), nichts geht raus
        }
        $mail = $event->message->getSymfonyEmail();
        $echt = fn(array $adressen) => array_values(array_filter($adressen,
            fn($a) => !preg_match('/\.invalid$/i', rtrim($a->getAddress(), '.'))));
        $gestrichen = 0;
        foreach (['To', 'Cc', 'Bcc'] as $feld) {
            $alt = $mail->{'get' . $feld}();
            $neu = $echt($alt);
            if (count($neu) !== count($alt)) {
                $gestrichen += count($alt) - count($neu);
                $mail->{strtolower($feld)}(...$neu);
            }
        }
        if ($gestrichen && !$mail->getTo() && !$mail->getCc() && !$mail->getBcc()) {
            $event->isValid = false;
        }
    }

    /** Neues Design aktiv (Gast: Standard, sonst Wahl des Kontos)? */
    private static function designNeu(): bool
    {
        $module = Yii::$app->getModule('designwahl');
        return $module instanceof Module && $module->getDesign() === 'neu';
    }

    /**
     * Startseite im neuen Design: Termine nicht mehr im Beitragsstrom (sonst stehen frisch eingetragene Termine
     * für in einem halben Jahr ganz oben) – sie stehen in „Was steht an?“ (KalenderController::actionHeute)
     * und im Kalender. In den Spaces bleiben sie im Strom.
     */
    public static function onDashboardStreamFilter($event)
    {
        try {
            if (self::designNeu()) {
                $event->sender->query()->andWhere(['!=', 'content.object_model', 'humhub\\modules\\calendar\\models\\CalendarEntry']);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /** Kasten „Anstehende Veranstaltungen“ auf der Startseite im neuen Design weglassen (doppelt zu „Was steht an?“) */
    public static function onDashboardSidebarRun($event)
    {
        try {
            if (self::designNeu()) {
                $event->sender->widgets = array_values(array_filter($event->sender->widgets,
                    fn($w) => ($w[0] ?? null) !== 'humhub\\modules\\calendar\\widgets\\UpcomingEvents'));
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }
}
