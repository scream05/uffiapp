<?php

namespace humhub\modules\designwahl\controllers;

use humhub\components\Controller;
use humhub\modules\calendar\models\CalendarEntry;
use humhub\modules\calendar\models\CalendarEntryQuery;
use humhub\modules\designwahl\Module;
use humhub\modules\file\converter\PreviewImage;
use humhub\modules\file\models\File;
use Yii;

/**
 * Angaben für die Terminkarten der Kalenderliste (resources/kalender/kalender-liste.js), die FullCalendar nicht mitliefert:
 * /designwahl/kalender/details?ids[]=98&ids[]=99 → {98: {ort, gruppe, farbe, bild}}
 * Nur Termine, die der Aufrufer sehen darf (auch Gäste); Bild = Vorschau des ersten angehängten Bildes (meist das Plakat).
 */
class KalenderController extends Controller
{
    protected function getAccessRules()
    {
        return []; // auch für Gäste, Sichtbarkeit prüft canView je Termin
    }

    public function actionDetails()
    {
        $ids = array_slice(array_unique(array_map('intval', (array)Yii::$app->request->get('ids', []))), 0, 100);
        $result = [];
        if ($ids === []) {
            return $this->asJson($result);
        }
        $bilder = self::bilder($ids);
        foreach (CalendarEntry::find()->where(['calendar_entry.id' => $ids])->all() as $entry) {
            if (!$entry->content->canView()) {
                continue;
            }
            $typ = $entry->getEventType();
            $bild = $bilder[$entry->id] ?? null;
            $result[$entry->id] = [
                'ort' => (string)$entry->location,
                'gruppe' => $typ->isNewRecord ? '' : Yii::t('DesignwahlModule.base', $typ->name),
                'farbe' => $typ->isNewRecord ? '' : (string)$typ->color,
                'bild' => $bild,
            ];
        }
        return $this->asJson($result);
    }

    /**
     * Vorschau-URL des ersten angehängten Bildes (meist das Plakat) je Termin-ID: [id => url]
     */
    private static function bilder(array $ids): array
    {
        $dateien = [];
        if ($ids !== []) {
            foreach (File::find()->where(['object_model' => CalendarEntry::class, 'object_id' => $ids])
                         ->andWhere(['like', 'mime_type', 'image/%', false])->orderBy(['id' => SORT_ASC])->all() as $file) {
                $dateien[$file->object_id] ??= $file;
            }
        }
        $urls = [];
        foreach ($dateien as $id => $file) {
            $vorschau = new PreviewImage();
            if ($vorschau->applyFile($file)) {
                $urls[$id] = $vorschau->getUrl();
            }
        }
        return $urls;
    }

    /** Spaces, deren Termine nicht in „Was steht an?“ gehören (Abfuhr hat eigene Seite und Erinnerung) */
    private const OHNE_SPACES = ['abfall-and-termine'];

    /**
     * Bereich „Was steht an?“ der Startseite (neu.js lädt ihn unter die Begrüßungskarte):
     * /designwahl/kalender/heute → {html}
     * Heute (noch nicht vorbei) und morgen, mehrtägige laufende Termine gesammelt unter „Läuft gerade“; ist an beiden
     * Tagen nichts, die nächsten drei Termine. Nur was der Aufrufer sehen darf (readable-Filter des Kalendermoduls).
     */
    public function actionHeute()
    {
        if (self::termineAus()) {
            return $this->asJson(['html' => '']);
        }
        $zone = new \DateTimeZone(Yii::$app->timeZone ?: 'Europe/Berlin');
        $jetzt = new \DateTime('now', $zone);
        $heute = new \DateTime('today', $zone);
        $morgen = (clone $heute)->modify('+1 day');
        $uebermorgen = (clone $heute)->modify('+2 days');

        $tage = ['heute' => [], 'morgen' => []];
        $laeuft = [];
        foreach ($this->termine($heute, $uebermorgen, 60) as $t) {
            if ($t['ende'] <= $jetzt) {
                continue; // heute schon vorbei
            }
            if ($t['start'] < $heute) {
                $laeuft[] = $t + ['text' => Yii::t('DesignwahlModule.base', 'bis {datum}', ['datum' => $this->datum($t['ende'], $t['ganztags'])])];
                continue;
            }
            $tage[$t['start'] < $morgen ? 'heute' : 'morgen'][] = $t + ['text' => $this->uhrzeit($t)];
        }
        $naechste = [];
        if ($tage['heute'] === [] && $tage['morgen'] === []) {
            foreach ($this->termine($uebermorgen, (clone $heute)->modify('+1 year'), 20) as $t) {
                if ($t['start'] < $uebermorgen) {
                    continue; // läuft schon, steht oben
                }
                $naechste[] = $t + ['text' => $this->datum($t['start'], true) . ($t['ganztags'] ? '' : ' · ' . $this->uhrzeit($t))];
                if (count($naechste) === 3) {
                    break;
                }
            }
        }
        if ($laeuft === [] && $tage['heute'] === [] && $tage['morgen'] === [] && $naechste === []) {
            return $this->asJson(['html' => '']);
        }
        return $this->asJson(['html' => $this->renderPartial('heute', [
            'laeuft' => $laeuft,
            'tage' => $tage,
            'naechste' => $naechste,
            'morgenDatum' => $this->datum($morgen, true),
            'alleUrl' => Module::zielUrl('veranstaltungen', '/calendar/view/index') ?? \yii\helpers\Url::to(['/calendar/global/index']),
        ])]);
    }

    /** Hat die angemeldete Person „Was steht an?“ in „Meine Übersicht“ (Modul uebersicht) ausgeblendet? */
    public static function termineAus(): bool
    {
        $user = Yii::$app->user->getIdentity();
        $uebersicht = Yii::$app->getModule('uebersicht');
        return $user !== null && $uebersicht !== null && method_exists($uebersicht, 'getTermineAus') && $uebersicht->getTermineAus($user);
    }

    /** Termine zwischen $von und $bis (Wiederholungen aufgelöst), sortiert, ohne OHNE_SPACES */
    private function termine(\DateTime $von, \DateTime $bis, int $max): array
    {
        $zone = $von->getTimezone();
        $liste = [];
        foreach (CalendarEntryQuery::findForFilter(clone $von, clone $bis, null, [], $max, true) as $e) {
            if (!$e instanceof CalendarEntry) {
                continue;
            }
            $container = $e->content->container;
            if ($container instanceof \humhub\modules\space\models\Space && in_array($container->url, self::OHNE_SPACES, true)) {
                continue;
            }
            $start = \DateTime::createFromInterface($e->getStartDateTime())->setTimezone($zone);
            $ende = \DateTime::createFromInterface($e->getEndDateTime())->setTimezone($zone);
            if ($e->isAllDay()) { // ganztägig: Tage gelten in Ortszeit; das Kalendermodul speichert als Ende schon den Folgetag 0 Uhr
                $start = new \DateTime($e->getStartDateTime()->format('Y-m-d'), $zone);
                $ende = max(new \DateTime($e->getEndDateTime()->format('Y-m-d'), $zone), (clone $start)->modify('+1 day'));
            }
            $typ = $e->getEventType();
            $liste[] = [
                'id' => (int)$e->id,
                'titel' => (string)$e->getTitle(),
                'ort' => trim((string)$e->location),
                'url' => $e->getUrl(),
                'start' => $start,
                'ende' => $ende,
                'ganztags' => $e->isAllDay(),
                'farbe' => $typ->isNewRecord ? '' : (string)$typ->color,
            ];
        }
        usort($liste, fn($a, $b) => [$a['start'], $a['ende']] <=> [$b['start'], $b['ende']]);
        $bilder = self::bilder(array_unique(array_column($liste, 'id')));
        foreach ($liste as &$t) {
            $t['bild'] = $bilder[$t['id']] ?? null;
        }
        unset($t);
        return $liste;
    }

    private function uhrzeit(array $t): string
    {
        if ($t['ganztags']) {
            return Yii::t('DesignwahlModule.base', 'ganztägig');
        }
        return Yii::t('DesignwahlModule.base', '{zeit} Uhr', ['zeit' => $t['start']->format('H:i')]);
    }

    /** „Fr., 12.12.“ in der Sprache der Seite; $mitTag = mit Wochentag */
    private function datum(\DateTime $d, bool $mitTag): string
    {
        $f = Yii::$app->formatter;
        $muster = $mitTag ? 'EEE, d.M.' : 'd.M.';
        if (!str_starts_with(Yii::$app->language, 'de') && class_exists(\IntlDatePatternGenerator::class)) {
            $muster = (new \IntlDatePatternGenerator(Yii::$app->language))->getBestPattern($mitTag ? 'EEEdM' : 'dM') ?: $muster;
        }
        return $f->asDate($d->format('Y-m-d'), $muster); // als Datum ohne Uhrzeit: keine Zeitzonen-Umrechnung (sonst Vortag)
    }

    /**
     * „In meinen Kalender“ (Detailansicht): /designwahl/kalender/ics?id=98 – ein Termin als iCal, auch für Gäste.
     * Anders als calendar/export/event mit „inline“ statt „attachment“: Die Web-App am iPhone (Startbildschirm) kann
     * keine Downloads, ein inline ausgelieferter text/calendar im neuen Fenster zeigt dagegen „Zum Kalender hinzufügen“.
     */
    public function actionIcs($id)
    {
        $entry = CalendarEntry::findOne(['id' => (int)$id]);
        if ($entry === null || !$entry->content->canView()) {
            throw new \yii\web\NotFoundHttpException();
        }
        $ics = $entry->generateIcs(true);
        if (empty($ics)) {
            throw new \yii\web\NotFoundHttpException();
        }
        $name = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($entry->title)), '-') ?: 'termin';
        return Yii::$app->response->sendContentAsFile(AboController::ohnePersonen($ics), mb_substr($name, 0, 60) . '.ics', [
            'mimeType' => 'text/calendar',
            'inline' => true,
        ]);
    }
}
