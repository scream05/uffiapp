<?php

namespace humhub\modules\audioguide\controllers;

use humhub\modules\audioguide\Module;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Seiten des Kinder-Audioguides – bewusst ein schlanker yii-Controller ohne HumHub-Layout (schnell auf dem Handy,
 * auch für Gäste ohne Konto). Läuft unabhängig vom Gastzugang der Plattform: Inhalte sind ohnehin öffentlich.
 *
 * @property Module $module
 */
class StationController extends Controller
{
    public $layout = 'seite';

    public function beforeAction($action)
    {
        $h = Yii::$app->response->headers;
        // Probestation: noch nicht in Suchmaschinen
        $h->set('X-Robots-Tag', 'noindex, nofollow');
        $h->set('Referrer-Policy', 'no-referrer');
        return parent::beforeAction($action);
    }

    public function actionStart()
    {
        $daten = $this->module->getDaten();
        $this->view->title = $daten['titel'];
        return $this->render('start', ['daten' => $daten, 'res' => $this->module->getRessourcen()]);
    }

    public function actionIndex(string $nr)
    {
        $station = $this->module->getStation((string)$nr);
        if ($station === null) {
            throw new NotFoundHttpException('Diese Station gibt es (noch) nicht.');
        }
        $daten = $this->module->getDaten();
        $this->view->title = $station['name'] . ' – ' . $daten['titel'];
        return $this->render('index', [
            'nr' => (string)$nr,
            'station' => $station,
            'daten' => $daten,
            'res' => $this->module->getRessourcen(),
        ]);
    }
}
