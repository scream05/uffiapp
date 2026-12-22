<?php

namespace humhub\modules\ausflug\controllers;

use humhub\components\Controller;
use humhub\modules\ausflug\components\Daten;
use humhub\modules\ausflug\Module;
use Yii;
use yii\web\NotFoundHttpException;

/** /ausflug/index (Liste + Karte, alle oder je Rubrik) und /ausflug/index/eintrag?id=… (Einzelansicht) – auch für Gäste */
class IndexController extends Controller
{
    protected function getAccessRules()
    {
        return [];
    }

    public function actionIndex($rubrik = '', $q = '', $km = 0, $ansicht = 'liste', $seite = 1)
    {
        $rubrik = isset(Module::RUBRIKEN[$rubrik]) ? $rubrik : ''; // ohne Rubrik: alle Einträge
        $km = in_array((int)$km, [10, 20, 30], true) ? (int)$km : 0;
        $q = mb_substr(trim((string)$q), 0, 80);
        $this->view->setPageTitle(Yii::t('AusflugModule.base', 'Ausflugstipps & Touren'));
        return $this->render('index', [
            'rubrik' => $rubrik,
            'q' => $q,
            'km' => $km,
            'ansicht' => $ansicht === 'karte' ? 'karte' : 'liste',
            'eintraege' => Daten::filtern($rubrik, $q, $km),
            'seite' => max(1, (int)$seite),
            'anzahl' => Daten::anzahl(),
            'stand' => Daten::stand(),
            'veraltet' => Daten::veraltet(),
        ]);
    }

    public function actionEintrag($id, $alle = 0)
    {
        $e = Daten::eintrag((string)$id);
        if ($e === null) {
            throw new NotFoundHttpException(Yii::t('AusflugModule.base', 'Diesen Eintrag gibt es nicht mehr.'));
        }
        $this->view->setPageTitle($e['name']);
        return $this->render('eintrag', ['e' => $e, 'alle' => (bool)$alle, 'stand' => Daten::stand()]);
    }
}
