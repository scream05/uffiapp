<?php

namespace humhub\modules\nachbarn\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\nachbarn\models\Eintrag;
use humhub\modules\nachbarn\Module;
use Yii;
use yii\web\NotFoundHttpException;

/**
 * Seite des Space „Nachbargemeinden“: Beiträge nach Gemeinde und Art, Termine, Kalenderdatei.
 * Zugriff regelt HumHub über den Space (privat: nur Mitglieder und Admins).
 *
 * @property Module $module
 */
class IndexController extends ContentContainerController
{
    public const PRO_SEITE = 20;

    protected function getAccessRules()
    {
        return [['login']];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($this->contentContainer->url !== $this->module->spaceUrl) {
            throw new NotFoundHttpException();
        }
        return true;
    }

    public function actionIndex(string $gemeinde = '', string $art = '', int $seite = 1)
    {
        $gemeinde = isset($this->module->gemeinden[$gemeinde]) ? $gemeinde : '';
        $art = in_array($art, Module::ARTEN, true) ? $art : '';
        $seite = max(1, min(50, $seite));
        $heute = date('Y-m-d 00:00:00');

        $query = Eintrag::find();
        if ($gemeinde !== '') {
            $query->andWhere(['gemeinde' => $gemeinde]);
        }
        if ($art === 'termin') {
            // Kommende Termine nach Datum; Warnungen mit Termin (z. B. Probealarm) bleiben unter „Warnungen“
            $query->andWhere(['typ' => 'Event'])->andWhere(['>=', 'COALESCE(ende, beginn)', $heute])->orderBy(['beginn' => SORT_ASC]);
        } else {
            if ($art !== '') {
                $query->andWhere(['art' => $art]);
            }
            $query->orderBy(['erstellt' => SORT_DESC, 'id' => SORT_DESC]);
        }
        $gesamt = (clone $query)->count();
        $eintraege = $query->offset(($seite - 1) * self::PRO_SEITE)->limit(self::PRO_SEITE)->all();

        $termine = Eintrag::find()->where(['typ' => 'Event'])->andWhere(['>=', 'COALESCE(ende, beginn)', $heute])
            ->andFilterWhere(['gemeinde' => $gemeinde ?: null])->orderBy(['beginn' => SORT_ASC])->limit(6)->all();

        $letzter = (int)$this->module->settings->get('letzterAbruf', 0);
        $this->view->setPageTitle(Yii::t('NachbarnModule.base', 'Nachbargemeinden'));
        return $this->render('index', [
            'modul' => $this->module,
            'space' => $this->contentContainer,
            'gemeinde' => $gemeinde,
            'art' => $art,
            'seite' => $seite,
            'eintraege' => $eintraege,
            'weitere' => $gesamt > $seite * self::PRO_SEITE,
            'termine' => $termine,
            'letzterAbruf' => $letzter ?: null,
            'veraltet' => $letzter > 0 && $letzter < time() - $this->module->veraltetNachStunden * 3600,
        ]);
    }

    /** Termin als Kalenderdatei (.ics) */
    public function actionIcs(int $id)
    {
        $e = Eintrag::findOne(['id' => $id, 'typ' => 'Event']);
        if ($e === null || $e->beginn === null) {
            throw new NotFoundHttpException();
        }
        $tz = new \DateTimeZone('Europe/Berlin');
        $utc = fn(string $d) => (new \DateTimeImmutable($d, $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $esc = fn(?string $s) => addcslashes(str_replace(["\r", "\n"], ' ', (string)$s), ',;\\');
        $ende = $e->ende && $e->ende > $e->beginn ? $e->ende : date('Y-m-d H:i:s', strtotime($e->beginn) + 3600);
        $name = $this->module->gemeinden[$e->gemeinde][0] ?? $e->gemeinde;
        $zeilen = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Uffi-App//Nachbargemeinden//DE', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
            'UID:' . $e->hi_id . '@nachbarn.rundumuffni.de',
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $utc($e->beginn),
            'DTEND:' . $utc($ende),
            'SUMMARY:' . $esc($e->titel),
            'LOCATION:' . $esc(trim(($e->ort ? $e->ort . ', ' : '') . $name)),
            'DESCRIPTION:' . $esc(trim(($e->absender ? $e->absender . ' – ' : '') . $e->originalUrl())),
            'URL:' . $e->originalUrl(),
            'END:VEVENT', 'END:VCALENDAR',
        ];
        $text = implode("\r\n", array_map(fn($z) => implode("\r\n ", mb_str_split($z, 70)), $zeilen)) . "\r\n";
        return Yii::$app->response->sendContentAsFile($text, 'termin-' . $e->id . '.ics', ['mimeType' => 'text/calendar']);
    }
}
