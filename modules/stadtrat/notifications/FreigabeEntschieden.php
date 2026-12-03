<?php

namespace humhub\modules\stadtrat\notifications;

use humhub\helpers\Html;
use humhub\modules\notification\components\BaseNotification;
use humhub\modules\stadtrat\models\Freigabe;
use Yii;
use yii\helpers\Url;

/**
 * An den Verfasser: Beitrag freigegeben oder mit Hinweis zurückgegeben (components/Freigabe.php).
 */
class FreigabeEntschieden extends BaseNotification
{
    public $moduleId = 'stadtrat';
    public $requireOriginator = true;

    private function zeile(): ?Freigabe
    {
        return Freigabe::findOne($this->source->content->id ?? 0);
    }

    private function zurueck(): bool
    {
        return $this->zeile()?->status === Freigabe::ZURUECK;
    }

    public function getUrl()
    {
        if ($this->zurueck() && ($space = $this->source->content->container ?? null)) {
            return $space->createUrl('/stadtrat/freigabe/index', [], true);
        }
        return Url::to($this->source->content->getUrl(), true);
    }

    public function getMailSubject()
    {
        return $this->zurueck()
            ? Yii::t('StadtratModule.base', 'Dein Beitrag wurde zur Überarbeitung zurückgegeben')
            : Yii::t('StadtratModule.base', 'Dein Beitrag ist freigegeben');
    }

    public function html()
    {
        $name = Html::tag('strong', Html::encode($this->originator->displayName));
        if ($this->zurueck()) {
            return Yii::t('StadtratModule.base', '{name} hat deinen Beitrag zurückgegeben: „{hinweis}“', [
                'name' => $name, 'hinweis' => Html::encode((string)$this->zeile()?->hinweis)]);
        }
        return Yii::t('StadtratModule.base', '{name} hat deinen Beitrag freigegeben.', ['name' => $name]);
    }
}
