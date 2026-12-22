<?php

namespace humhub\modules\eilmeldung\controllers;

use humhub\components\access\ControllerAccess;
use humhub\modules\content\components\ContentContainerController;
use humhub\modules\eilmeldung\components\Versand;
use humhub\modules\eilmeldung\models\Eilmeldung;
use humhub\modules\space\models\Space;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Eilmeldung schreiben (Push an alle Empfänger) und beenden; nur Gruppe „Eilmeldungen“. Läuft im Space
 * „Rathaus Uffenheim“ (/s/rathaus-uffenheim/eilmeldung/verwalten), die alte Adresse /eilmeldung/verwalten leitet dorthin.
 */
class VerwaltenController extends ContentContainerController
{
    public $requireContainer = false;

    /** Wählbare Gültigkeit in Stunden */
    public const DAUER = [3, 6, 12, 24, 48, 72, 168];

    protected function getAccessRules()
    {
        return [[ControllerAccess::RULE_LOGGED_IN_ONLY], [ControllerAccess::RULE_POST => ['beenden']]];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!$this->module->darfSchreiben(Yii::$app->user->getIdentity())) {
            throw new ForbiddenHttpException();
        }
        if ($this->contentContainer !== null && $this->contentContainer->url !== $this->module->spaceUrl) {
            throw new NotFoundHttpException();
        }
        if ($this->contentContainer === null && ($space = Space::findOne(['url' => $this->module->spaceUrl])) !== null) {
            $this->redirect($space->createUrl('/eilmeldung/verwalten/' . $action->id, Yii::$app->request->get()));
            return false;
        }
        return true;
    }

    /** Adresse innerhalb des Rathaus-Space */
    public function adresse(string $aktion, array $params = []): string
    {
        return $this->contentContainer !== null
            ? $this->contentContainer->createUrl('/eilmeldung/verwalten/' . $aktion, $params)
            : \yii\helpers\Url::to(array_merge(['/eilmeldung/verwalten/' . $aktion], $params));
    }

    public function actionIndex()
    {
        $e = new Eilmeldung(['art' => 'sperrung']);
        $r = Yii::$app->request;
        $dauer = (int)$r->post('dauer', 24);
        if ($r->isPost && $e->load($r->post())) {
            $e->gueltig_bis = date('Y-m-d H:i:s', strtotime('+' . (in_array($dauer, self::DAUER, true) ? $dauer : 24) . ' hours'));
            $e->quelle = 'hand';
            $e->created_by = Yii::$app->user->id;
            $e->created_at = date('Y-m-d H:i:s');
            // Doppelt abgeschickt (Doppelklick, Neuladen): nicht noch einmal veröffentlichen und pushen
            $doppelt = Yii::$app->mutex->acquire('eilmeldung-neu', 5) && Eilmeldung::find()->where(['titel' => $e->titel, 'created_by' => $e->created_by, 'beendet_am' => null])
                ->andWhere(['>=', 'created_at', date('Y-m-d H:i:s', time() - 120)])->exists();
            if ($doppelt) {
                return $this->redirect($this->adresse('index'));
            }
            if ($e->save()) {
                Yii::$app->mutex->release('eilmeldung-neu');
                $n = $r->post('push') ? Versand::senden($e) : 0;
                Versand::geaendert();
                $this->view->success($n
                    ? Yii::t('EilmeldungModule.base', 'Eilmeldung veröffentlicht und als Push an {n} Konten geschickt.', ['n' => $n])
                    : Yii::t('EilmeldungModule.base', 'Eilmeldung veröffentlicht (ohne Push).'));
                return $this->redirect($this->adresse('index'));
            }
        }
        return $this->render('index', [
            'model' => $e,
            'dauer' => $dauer,
            'aktiv' => Eilmeldung::aktiv()->all(),
            'module' => $this->module,
            'empfaenger' => (int)Versand::empfaenger()->count(),
        ]);
    }

    public function actionBeenden($id)
    {
        $e = Eilmeldung::findOne(['id' => (int)$id]);
        if ($e === null) {
            throw new NotFoundHttpException();
        }
        $e->updateAttributes(['beendet_am' => date('Y-m-d H:i:s')]);
        Versand::geaendert();
        $this->view->success(Yii::t('EilmeldungModule.base', 'Eilmeldung beendet.'));
        return $this->redirect($this->adresse('index'));
    }
}
