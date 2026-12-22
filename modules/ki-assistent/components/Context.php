<?php

namespace humhub\modules\kiAssistent\components;

use humhub\modules\calendar\models\CalendarEntry;
use humhub\modules\external_calendar\models\ExternalCalendarEntry;
use humhub\modules\post\models\Post;
use humhub\modules\space\models\Space;
use Yii;
use yii\helpers\Url;

/**
 * Wissen für den Assistenten: nur öffentliche Inhalte der Stadt-Spaces, keine Nutzerdaten.
 * Wird 10 Minuten zwischengespeichert, die Quellen ändern sich höchstens stündlich. Aufgeteilt in einen stabilen und
 * einen laufend veränderlichen Teil (Prompt-Cache von Claude, siehe ChatController::systemPrompt).
 */
class Context
{
    private const DAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    /** Veranstaltungen so viele Tage vollständig im Prompt; spätere (und Betriebe/Vereine im Detail) holt Uffi über verzeichnis_suchen */
    public const TAGE_IM_PROMPT = 14;

    /** Daten für den Assistenten in Prompt-Reihenfolge (zum Anzeigen und Testen) */
    public static function get(): string
    {
        return self::stabil() . "\n\n" . self::aktuell();
    }

    /**
     * Teil, der sich höchstens täglich ändert (Abfuhr, Termine, Nachrichten, Verzeichnisse …): steht im Prompt vor
     * allem Veränderlichen, damit Claude ihn aus dem Prompt-Cache liest, solange sich der Text nicht ändert.
     */
    public static function stabil(): string
    {
        return Yii::$app->cache->getOrSet('ki-assistent-context', fn() => self::build(), 600);
    }

    /** Teil, der sich laufend ändert: Uhrzeit, Warnungen, Sport, Mängel (je Nutzer), Spritpreise */
    public static function aktuell(): string
    {
        $parts = [
            // Datum und Uhrzeit außerhalb des Zwischenspeichers (Notdienst wechselt morgens)
            "Heute ist " . self::DAYS[date('w')] . ', ' . date('d.m.Y') . ', jetzt ist es ' . date('G:i') . " Uhr.",
            // Warnungen (Abruf beim Bund) und Spielstände 10 Minuten zwischengespeichert, Stand-Uhrzeit ändert sich damit
            Yii::$app->cache->getOrSet('ki-assistent-context-aktuell', fn() => self::buildAktuell(), 600),
        ];
        // Mängelmeldungen je Nutzer (nur was er im Mängelmelder lesen darf)
        if (($maengel = self::sicher('maengel', fn() => self::maengel())) !== null) {
            $parts[] = $maengel;
        }
        // Spritpreise ändern sich laufend: eigener Zwischenspeicher im Modul
        if (Yii::$app->hasModule('tanken') && Yii::$app->getModule('tanken')->aktiv()) {
            $parts[] = self::sicher('tanken', fn() => \humhub\modules\tanken\components\Spritpreise::forAssistant());
        }
        return implode("\n\n", array_filter($parts));
    }

    private static function buildAktuell(): string
    {
        $parts = [self::sicher('warnungen', fn() => Warnungen::forAssistant())];
        // Eilmeldungen der Community (Sperrungen, Wasser, Strom …); das Modul leert diesen Zwischenspeicher bei jeder Änderung
        if (Yii::$app->hasModule('eilmeldung') && Yii::$app->db->getTableSchema('eilmeldung') !== null) {
            $parts[] = self::sicher('eilmeldung', fn() => \humhub\modules\eilmeldung\components\Versand::forAssistant());
        }
        // Stadtrat: Sitzungen und öffentliche Tagesordnungen (der Kontext gilt für alle – erst nach Freigabe für alle)
        if (Yii::$app->hasModule('stadtrat') && Yii::$app->getModule('stadtrat')->freigabe === null
            && Yii::$app->db->getTableSchema('stadtrat_sitzung') !== null) {
            $parts[] = self::sicher('stadtrat', fn() => \humhub\modules\stadtrat\components\Ris::forAssistant());
        }
        if (Yii::$app->hasModule('vereine') && Yii::$app->db->getTableSchema('verein_spiel') !== null
            && ($sport = self::sicher('sport', fn() => \humhub\modules\vereine\components\Bfv::forAssistant())) !== null) {
            $parts[] = $sport; // alle Sportarten mit Spielquelle
        }
        return implode("\n\n", array_filter($parts));
    }

    /**
     * Nur veröffentlichte, öffentliche, nicht archivierte und nicht versteckte Inhalte: Der Kontext wird für alle
     * (auch Gäste) zwischengespeichert, gelöschte Beiträge/Termine dürfen hier nicht mehr auftauchen.
     */
    private static function oeffentlich(): array
    {
        return ['and',
            ['content.state' => \humhub\modules\content\models\Content::STATE_PUBLISHED],
            ['content.visibility' => \humhub\modules\content\models\Content::VISIBILITY_PUBLIC],
            ['or', ['content.archived' => 0], ['content.archived' => null]],
            ['content.hidden' => 0],
        ];
    }

    /** Eine Datenquelle einlesen: Fällt sie aus, fehlt nur ihr Abschnitt – der Assistent antwortet weiter */
    private static function sicher(string $name, callable $f): mixed
    {
        try {
            return $f();
        } catch (\Throwable $e) {
            Yii::error("Kontext „$name“: $e", 'ki-assistent');
            return null;
        }
    }

    private static function build(): string
    {
        $today = date('Y-m-d');
        $parts = [];

        self::sicher('abfuhr', function () use (&$parts, $today) {
            // Abfuhrtermine kommen aus dem Modul external_calendar (Import); Gemeinde-Instanzen ohne dieses Modul überspringen
            $space = class_exists(ExternalCalendarEntry::class) ? Space::findOne(['url' => 'abfall-and-termine']) : null;
            if ($space !== null) {
                $lines = [];
                $entries = ExternalCalendarEntry::find()->contentContainer($space)->andWhere(self::oeffentlich())
                    ->andWhere(['>=', 'external_calendar_entry.start_datetime', $today])
                    ->andWhere(['<', 'external_calendar_entry.start_datetime', date('Y-m-d', strtotime('+60 days'))])
                    ->orderBy(['external_calendar_entry.start_datetime' => SORT_ASC])->all();
                foreach ($entries as $e) {
                    $lines[] = '- ' . self::date($e->start_datetime, false) . ': ' . $e->title;
                }
                $parts[] = "## Abfuhrtermine (" . (!class_exists(\humhub\modules\abfuhr\components\Erinnerung::class) || \humhub\modules\abfuhr\components\Erinnerung::geteilt() ? "stadtweit" : "in allen Ortsteilen gleich") . ", nächste 60 Tage)\n"
                    . "Quelle: Landkreis Neustadt a.d.Aisch-Bad Windsheim. Termine für die eigene Straße: "
                    . "https://www.kreis-nea.de/lebenslagen/abfallwirtschaft/abfalltermine\n"
                    . "Kalender in der Community: " . $space->createUrl('/calendar/view/index', [], true) . "\n"
                    . (Yii::$app->hasModule('abfuhr') ? 'Persönliche Erinnerung am Vorabend oder Morgen (Benachrichtigung/Push, '
                        . (\humhub\modules\abfuhr\components\Erinnerung::geteilt() ? 'Kernstadt oder Ortsteil, ' : '') . 'Tonnen wählbar): '
                        . Url::to(['/abfuhr/einstellungen'], true) . "\n" : '')
                    . ($lines ? implode("\n", $lines) : '(keine Termine)');
            }
        });

        self::sicher('notdienst', function () use (&$parts, $today) {
            if (Yii::$app->hasModule('notdienst')) {
                $parts[] = \humhub\modules\notdienst\components\Notdienst::forAssistant();
            }
        });

        self::sicher('oeffnungszeiten', function () use (&$parts, $today) {
            if (Yii::$app->hasModule('oeffnungszeiten')) {
                $parts[] = \humhub\modules\oeffnungszeiten\components\Zeiten::forAssistant();
            }
        });

        self::sicher('vorschlaege', function () use (&$parts, $today) {
            if (Yii::$app->hasModule('vorschlaege') && ($v = \humhub\modules\vorschlaege\components\Uffi::forAssistant()) !== null) {
                $parts[] = $v;
            }
        });

        self::sicher('neuigkeiten', function () use (&$parts, $today) {
            if (Yii::$app->hasModule('neuigkeiten')) {
                $parts[] = \humhub\modules\neuigkeiten\components\Uffi::forAssistant();
            }
        });

        self::sicher('veranstaltungen', function () use (&$parts, $today) {
            $space = Space::findOne(['url' => 'veranstaltungen']);
            if ($space !== null) {
                $lines = self::veranstaltungen($today, date('Y-m-d', strtotime('+' . self::TAGE_IM_PROMPT . ' days')));
                $parts[] = "## Veranstaltungen (nächste " . self::TAGE_IM_PROMPT . " Tage: Veranstaltungskalender von " . preg_replace('/^www\./', '', \humhub\modules\designwahl\components\Gemeinde::websiteHost()) . " und Termine der Vereine; "
                    . "spätere Termine und Suche nach Art/Ort/Veranstalter mit verzeichnis_suchen, Bereich veranstaltungen)\n"
                    . ($lines ? implode("\n", $lines) : '(keine Termine)');
            }
        });

        self::sicher('rathaus', function () use (&$parts, $today) {
            $space = Space::findOne(['url' => \humhub\modules\designwahl\components\Gemeinde::space('rathaus')]);
            if ($space !== null) {
                $lines = [];
                $posts = Post::find()->contentContainer($space)->andWhere(self::oeffentlich())
                    ->orderBy(['content.created_at' => SORT_DESC])->limit(15)->all();
                foreach ($posts as $p) {
                    $lines[] = '- ' . self::date($p->content->created_at, false) . ' – ' . Url::to($p->content->getUrl(), true)
                        . "\n  " . self::plain($p->message, 700);
                }
                $parts[] = "## Aktuelle Nachrichten der " . \humhub\modules\designwahl\components\Gemeinde::nameVoll() . " (neueste zuerst)\n"
                    . ($lines ? implode("\n", $lines) : '(keine Nachrichten)');
            }
        });

        self::sicher('vereine', function () use (&$parts, $today) {
            if (Yii::$app->hasModule('vereine') && Yii::$app->getModule('vereine') !== null) {
                // Nur Namen nach Kategorie; Link, Treffpunkt, Beschreibung über verzeichnis_suchen bzw. das Stadtwissen
                $vereine = \humhub\modules\vereine\models\Verein::find()->where(['!=', 'status', 'vorgeschlagen'])
                    ->orderBy(['name' => SORT_ASC])->all();
                if ($vereine) {
                    $parts[] = "## Vereinsverzeichnis der Community (nur Namen, Ortsteil in Klammern außer Kernstadt; Link und Details mit verzeichnis_suchen, "
                        . "Bereich vereine, Details zu passenden Vereinen ggf. auch weiter unten bei den Informationen)\n" . self::namensliste($vereine);
                }
            }
        });

        self::sicher('gewerbe', function () use (&$parts, $today) {
            if (Yii::$app->hasModule('gewerbe') && Yii::$app->getModule('gewerbe') !== null
                && Yii::$app->db->getTableSchema('gewerbe_betrieb') !== null) {
                // Nur Namen nach Branche; Angebot, Adresse, Öffnungszeiten und „gerade geöffnet“ über verzeichnis_suchen
                $betriebe = \humhub\modules\gewerbe\models\Betrieb::find()->where(['!=', 'status', 'vorgeschlagen'])
                    ->orderBy(['name' => SORT_ASC])->all();
                if ($betriebe) {
                    $parts[] = "## Gewerbeverzeichnis der Community (Geschäfte, Gastronomie, Handwerk, Dienstleister; nur Namen nach Branche, Ortsteil in Klammern außer Kernstadt; "
                        . "Angebot, Adresse, Telefon, Öffnungszeiten, „gerade geöffnet“ und Link mit verzeichnis_suchen, Bereich betriebe)\n" . self::namensliste($betriebe);
                }

                // Laufende Rabatt-Gutscheine (aktiv, Zeitraum nicht vorbei; pausierte nicht anbieten)
                if (Yii::$app->db->getTableSchema('gewerbe_gutschein') !== null) {
                    $lines = [];
                    $f = Yii::$app->formatter;
                    foreach (\humhub\modules\gewerbe\models\Gutschein::sichtbar()
                                 ->andWhere(['gewerbe_gutschein.status' => \humhub\modules\gewerbe\models\Gutschein::STATUS_AKTIV])
                                 ->orderBy(['gueltig_bis' => SORT_ASC])->with('betrieb')->all() as $g) {
                        if ($g->istAufgebraucht()) {
                            continue;
                        }
                        $lines[] = "- „{$g->titel}“ bei {$g->betrieb->name}"
                            . ($g->bedingungen ? '; Bedingungen: ' . self::plain($g->bedingungen, 200) : '')
                            . ($g->gueltig_ab > date('Y-m-d') ? '; gilt ab ' . $f->asDate($g->gueltig_ab, 'php:j.n.Y') : '')
                            . '; gültig bis ' . $f->asDate($g->gueltig_bis, 'php:j.n.Y')
                            . '; pro Person ' . (\humhub\modules\gewerbe\models\Gutschein::PRO_PERSON[$g->pro_person] ?? $g->pro_person)
                            . ($g->nur_geoeffnet ? '; nur während der Öffnungszeiten' : '')
                            . ' – ' . $g->getUrl(true);
                    }
                    $parts[] = "## Rabatt-Gutscheine der Betriebe (nur in der Community: angemeldet an der Theke den QR-Code des Betriebs scannen und den Gutschein einlösen; keine Geldwerte)\n"
                        . ($lines ? implode("\n", $lines) : '- Gerade gibt es keine laufenden Gutscheine.');
                }
            }
        });

        self::sicher('spaces', function () use (&$parts, $today) {
            $lines = [];
            foreach (Space::find()->where(['!=', 'visibility', Space::VISIBILITY_NONE])->andWhere(['status' => Space::STATUS_ENABLED])->all() as $s) {
                $lines[] = "- {$s->name}: " . self::plain((string)$s->description, 200) . ' – ' . $s->createUrl('/space/space', [], true);
            }
            $parts[] = "## Bereiche (Spaces) der Community\n" . implode("\n", $lines);
        });

        return implode("\n\n", $parts);
    }

    /** Veranstaltungen im Zeitraum [$von, $bis) als Zeilen für die KI (nur öffentliche Termine des Space „Veranstaltungen“) */
    public static function veranstaltungen(string $von, string $bis, int $limit = 80): array
    {
        $space = Space::findOne(['url' => 'veranstaltungen']);
        if ($space === null) {
            return [];
        }
        $entries = CalendarEntry::find()->contentContainer($space)->andWhere(self::oeffentlich())
            ->andWhere(['>', 'calendar_entry.end_datetime', $von]) // Ende ist der Moment danach (ganztägig: Folgetag 0 Uhr)
            ->andWhere(['<', 'calendar_entry.start_datetime', $bis])
            ->orderBy(['calendar_entry.start_datetime' => SORT_ASC])->limit($limit)->all();
        $vereine = self::vereinByEntry(array_map(fn($e) => $e->id, $entries));
        $lines = [];
        foreach ($entries as $e) {
            $ende = $e->all_day ? date('Y-m-d H:i:s', strtotime($e->end_datetime) - 1) : $e->end_datetime;
            $lines[] = '- ' . self::date($e->start_datetime, !$e->all_day)
                . (substr($ende, 0, 10) > substr($e->start_datetime, 0, 10) ? ' bis ' . self::date($ende, false) : '')
                . ': ' . $e->title . ($e->location ? " (Ort: {$e->location})" : '')
                . (isset($vereine[$e->id]) ? " (Veranstalter: {$vereine[$e->id]})" : '')
                . ' – ' . Url::to($e->content->getUrl(), true)
                . (($d = self::plain($e->description, 300)) !== '' ? "\n  $d" : '');
        }
        return $lines;
    }

    /** Ein Betrieb mit allen Angaben für die KI */
    public static function betrieb(\humhub\modules\gewerbe\models\Betrieb $b): string
    {
        $zeiten = \humhub\modules\gewerbe\components\Oeffnungszeiten::zeilen($b->getZeiten());
        $stand = $b->getStand();
        return "- {$b->name} ({$b->kategorie}, {$b->ortsteil})"
            . ($b->angebot ? '; Angebot: ' . self::plain($b->angebot, 300) : '')
            . ($b->adresse ? '; Adresse: ' . $b->adresse : '')
            . ($b->telefon ? '; Tel. ' . $b->telefon : '')
            . (\humhub\modules\gewerbe\components\Oeffnungszeiten::hatZeiten($b->getZeiten())
                ? '; Öffnungszeiten: ' . implode(', ', array_map(fn($z) => "$z[0] $z[1]", $zeiten)) : '')
            . ($b->oeffnungszeiten ? ' (' . self::plain($b->oeffnungszeiten, 150) . ')' : '')
            . ($stand ? '; gerade: ' . $stand['text'] : '')
            . ($b->website ? '; ' . $b->website : '')
            . ' – ' . $b->getUrl(true);
    }

    /** Ein Verein für die KI (ohne Ansprechpartner; die stehen bei Bedarf im Stadtwissen) */
    public static function verein(\humhub\modules\vereine\models\Verein $v): string
    {
        return "- {$v->name} ({$v->kategorie}, {$v->ortsteil})"
            . ($v->treffpunkt ? '; Treffpunkt: ' . self::plain($v->treffpunkt, 150) : '')
            . ($v->beschreibung ? '; ' . self::plain($v->beschreibung, 300) : '')
            . ($v->website ? '; ' . $v->website : '')
            . ' – ' . $v->getUrl(true);
    }

    /** Kompakte Liste „Kategorie: Name, Name (Ortsteil), …“ für Vereine und Betriebe */
    private static function namensliste(array $models): string
    {
        $gruppen = [];
        foreach ($models as $m) {
            $gruppen[$m->kategorie ?: 'Sonstiges'][] = $m->name . ($m->ortsteil && $m->ortsteil !== \humhub\modules\designwahl\components\Gemeinde::name() ? " ({$m->ortsteil})" : '');
        }
        ksort($gruppen);
        return implode("\n", array_map(fn($k, $namen) => "- $k: " . implode(', ', $namen), array_keys($gruppen), $gruppen));
    }

    /** Mängelmeldungen: offene und in den letzten 30 Tagen abgeschlossene, ohne Namen der Meldenden */
    private static function maengel(): ?string
    {
        if (!Yii::$app->hasModule('maengelmelder')) {
            return null;
        }
        $space = null;
        foreach (Space::find()->where(['!=', 'visibility', Space::VISIBILITY_NONE])->all() as $s) {
            if ($s->moduleManager->isEnabled('maengelmelder')) {
                $space = $s;
            }
        }
        if ($space === null) {
            return null;
        }
        $posts = Post::find()->contentContainer($space)->readable()
            ->andWhere(['like', 'post.message', 'maengelmelder/meldung/karte?lat='])
            ->orderBy(['content.created_at' => SORT_DESC])->limit(150)->all();
        if (!$posts && !$space->isMember()) {
            return "## Mängelmelder\nAlle Angemeldeten sehen die Meldungen (mit Beschreibung und Fotos), Gäste nur die Karte mit Ort, Art und Stand. "
                . "Melden geht mit und ohne Konto: " . $space->createUrl('/space/space', [], true);
        }
        $ids = array_map(fn($p) => $p->content->id, $posts);
        $statuses = \humhub\modules\maengelmelder\models\MaengelStatus::find()->where(['content_id' => $ids])->indexBy('content_id')->all();
        $auch = class_exists(\humhub\modules\maengelmelder\models\MaengelAuch::class)
            ? \humhub\modules\maengelmelder\models\MaengelAuch::counts($ids) : [];
        $lines = [];
        foreach ($posts as $p) {
            $id = $p->content->id;
            $status = $statuses[$id] ?? new \humhub\modules\maengelmelder\models\MaengelStatus(['status' => 'gemeldet']);
            $closed = in_array($status->status, ['erledigt', 'abgelehnt'], true);
            if ($closed && $status->updated_at < date('Y-m-d', strtotime('-30 days'))) {
                continue;
            }
            $mangel = new \humhub\modules\maengelmelder\models\Mangel($p);
            $lines[] = '- ' . $mangel->kategorie . ' – Ort: ' . ($mangel->adresse ?: 'siehe Karte')
                . ' – gemeldet ' . self::date($p->content->created_at, false) . ' – Status: ' . $status->getLabel()
                . ($closed || !$status->isNewRecord ? ' (seit ' . self::date($status->updated_at, false) . ')' : '')
                . (!empty($auch[$id]) ? " – {$auch[$id]} weitere betroffen" : '')
                . ' – ' . Url::to($p->content->getUrl(), true)
                . (($d = self::plain($mangel->beschreibung, 200)) !== '' ? "\n  $d" : '');
        }
        return "## Mängelmelder: aktuelle Meldungen (offen und in den letzten 30 Tagen erledigt)\n"
            . 'Neue Meldung: ' . $space->createUrl('/maengelmelder/meldung/create', [], true) . ' · Karte: '
            . $space->createUrl('/maengelmelder/meldung/karte', [], true) . "\n"
            . ($lines ? implode("\n", $lines) : '(keine offenen Meldungen)');
    }

    /** @return array Kalendereintrag-ID => Vereinsname (Termine, die ein Verein über das Vereinsverzeichnis eingetragen hat) */
    private static function vereinByEntry(array $ids): array
    {
        if ($ids === [] || Yii::$app->db->getTableSchema('verein_termin') === null) {
            return [];
        }
        return (new \yii\db\Query())->select(['v.name', 'vt.calendar_entry_id'])->from('verein_termin vt')
            ->innerJoin('verein v', 'v.id = vt.verein_id')->where(['vt.calendar_entry_id' => $ids])
            ->indexBy('calendar_entry_id')->column();
    }

    private static function date(string $datetime, bool $withTime): string
    {
        $t = strtotime($datetime);
        return self::DAYS[date('w', $t)] . ' ' . date('d.m.Y', $t) . ($withTime ? date(', H:i', $t) . ' Uhr' : '');
    }

    /** Markdown grob in Klartext, Bilder weg, auf $max Zeichen gekürzt */
    private static function plain(string $markdown, int $max): string
    {
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $markdown);
        $text = preg_replace('/\[([^\]]*)\]\(([^)]*)\)/', '$1 ($2)', $text);
        $text = trim(preg_replace('/\s+/u', ' ', str_replace(['**', '__', '#'], '', $text)));
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) . '…' : $text;
    }
}
