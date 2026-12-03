<?php

namespace humhub\modules\stadtrat\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\space\models\Space;
use humhub\modules\stadtrat\components\Freigabe;
use humhub\modules\stadtrat\models\Freigabe as Zeile;
use Yii;
use yii\web\NotFoundHttpException;

/**
 * Seite „Freigaben“ im geschützten Space (/s/rathaus-uffenheim/stadtrat/freigabe/index):
 * Freigebende sehen alle wartenden Beiträge und entscheiden, Verfasser sehen den Stand ihrer eigenen.
 */
class FreigabeController extends ContentContainerController
{
    protected function getAccessRules()
    {
        return [['login']];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!$this->contentContainer instanceof Space || Freigabe::space($this->contentContainer) === null) {
            throw new NotFoundHttpException();
        }
        return true;
    }

    public function actionIndex()
    {
        /** @var Space $space */
        $space = $this->contentContainer;
        $user = Yii::$app->user->getIdentity();
        $freigeber = Freigabe::kannFreigeben($user, $space);

        $offen = Freigabe::offene($space);
        $erledigt = Zeile::find()->alias('f')->innerJoinWith('content c')
            ->where(['f.status' => [Zeile::FREIGEGEBEN, Zeile::ZURUECK], 'c.contentcontainer_id' => $space->contentcontainer_id])
            ->andWhere(['!=', 'c.state', \humhub\modules\content\models\Content::STATE_DELETED])
            ->orderBy(['f.geprueft_at' => SORT_DESC])->limit(20);
        if (!$freigeber) {
            $offen->andWhere(['or', ['f.eingereicht_by' => $user->id], ['c.created_by' => $user->id]]);
            $erledigt->andWhere(['or', ['f.eingereicht_by' => $user->id], ['c.created_by' => $user->id]]);
        }

        return $this->render('index', [
            'space' => $space,
            'freigeber' => $freigeber,
            'strikt' => Freigabe::strikt(),
            'aktiv' => Freigabe::aktiv(),
            'offen' => $offen->all(),
            'erledigt' => $erledigt->all(),
        ]);
    }

    public function actionEntscheiden()
    {
        $this->forcePostRequest();
        $space = $this->contentContainer;
        $z = Zeile::findOne((int)Yii::$app->request->post('id'));
        if ($z === null || $z->content === null || (int)$z->content->contentcontainer_id !== (int)$space->contentcontainer_id) {
            throw new NotFoundHttpException();
        }
        $user = Yii::$app->user->getIdentity();
        $fehler = Yii::$app->request->post('aktion') === 'zurueck'
            ? Freigabe::zurueckgeben($z, $user, (string)Yii::$app->request->post('hinweis', ''))
            : Freigabe::freigeben($z, $user);
        if ($fehler !== null) {
            $this->view->error($fehler);
        } else {
            $this->view->success($z->status === Zeile::FREIGEGEBEN ? 'Freigegeben und veröffentlicht.' : 'Zurückgegeben, der Verfasser ist benachrichtigt.');
        }
        return $this->redirect($space->createUrl('/stadtrat/freigabe/index'));
    }
}
