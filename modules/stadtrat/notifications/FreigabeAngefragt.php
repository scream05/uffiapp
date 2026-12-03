<?php

namespace humhub\modules\stadtrat\notifications;

use humhub\helpers\Html;
use humhub\modules\notification\components\BaseNotification;
use humhub\modules\stadtrat\models\Freigabe;
use Yii;

/**
 * An Freigebende: ein Beitrag im Space wartet auf Freigabe (Vier-Augen-Prinzip, components/Freigabe.php).
 * Ohne Beitragstext: Der Inhalt steht erst nach der Prüfung fest.
 */
class FreigabeAngefragt extends BaseNotification
{
    public $moduleId = 'stadtrat';
    public $requireOriginator = true;

    public function getUrl()
    {
        $space = $this->source->content->container ?? null;
        return $space ? $space->createUrl('/stadtrat/freigabe/index', [], true) : parent::getUrl();
    }

    private function art(): string
    {
        $z = Freigabe::findOne($this->source->content->id ?? 0);
        return $z && $z->art === 'aenderung' ? Yii::t('StadtratModule.base', 'eine Änderung an einem Beitrag') : Yii::t('StadtratModule.base', 'einen neuen Beitrag');
    }

    private function spaceName(): string
    {
        return $this->source->content->container->displayName ?? '';
    }

    public function getMailSubject()
    {
        return Yii::t('StadtratModule.base', 'Freigabe nötig: {name} hat {art} eingereicht', ['name' => $this->originator->displayName, 'art' => $this->art()]);
    }

    public function html()
    {
        return Yii::t('StadtratModule.base', '{name} hat {art} in {space} zur Freigabe eingereicht.', [
            'name' => Html::tag('strong', Html::encode($this->originator->displayName)),
            'art' => $this->art(),
            'space' => Html::tag('strong', Html::encode($this->spaceName())),
        ]);
    }
}
