<?php

namespace humhub\modules\uebersicht\controllers;

use humhub\components\Controller;
use humhub\modules\uebersicht\Module;
use Yii;

/** „Meine Übersicht“: Bereiche für die eigene Übersicht an- und ausschalten, Kästen der Seitenleiste sortieren */
class EinstellungenController extends Controller
{
    protected function getAccessRules()
    {
        return [['login']];
    }

    public function actionIndex()
    {
        /** @var Module $module */
        $module = $this->module;
        $user = Yii::$app->user->getIdentity();
        $bereiche = $module->getBereiche($user);
        if (Yii::$app->request->isPost) {
            $an = (array)Yii::$app->request->post('an', []);
            $aus = [];
            foreach ($bereiche as $space) {
                if (!in_array($space->guid, $an, true)) {
                    $aus[] = $space->guid;
                }
            }
            $module->setAusgeblendet($user, $aus);
            if (($kaesten = Yii::$app->request->post('kaesten')) !== null) {
                $module->setKaesten($user, array_map('strval', (array)$kaesten));
                $an = array_map('strval', (array)Yii::$app->request->post('kaesten_an', []));
                $module->setKaestenAus($user, array_values(array_diff(array_map('strval', (array)$kaesten), $an)));
            }
            if (Yii::$app->request->post('termine_feld') !== null) {
                $module->setTermineAus($user, Yii::$app->request->post('termine_an') === null);
            }
            $this->view->saved();
            return $this->redirect(['/dashboard/dashboard']);
        }
        return $this->render('index', ['bereiche' => $bereiche, 'aus' => $module->getAusgeblendet($user), 'kaesten' => $module->getKaesten($user),
            'kaestenAus' => $module->getKaestenAus($user), 'termineAus' => $module->getTermineAus($user),
            // „Was steht an?“ gibt es nur im neuen Design (designwahl)
            'mitTermine' => Yii::$app->getModule('designwahl')?->getDesign() === 'neu']);
    }
}
