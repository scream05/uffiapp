<?php

namespace humhub\modules\vorschlaege\notifications;

use humhub\helpers\Html;
use humhub\modules\notification\components\BaseNotification;
use humhub\modules\vorschlaege\models\Vorschlag;
use Yii;

/**
 * An Verfasser und alle, die dem Vorschlag folgen: neuer Stand eines Vorschlags.
 * Ersetzt den Standkommentar (Kommentare plattformweit aus seit 05.12.2026). Payload: s = Stand-Schlüssel.
 *
 * @property \humhub\modules\post\models\Post $source
 */
class StandGeaendert extends BaseNotification
{
    public $moduleId = 'vorschlaege';
    public $requireOriginator = false;

    private function titel(): string
    {
        return Vorschlag::findOne(['content_id' => $this->source->content->id])->titel ?? '';
    }

    private function standText(): string
    {
        return Vorschlag::anzeigeLabel((string)($this->payload['s'] ?? ''));
    }

    public function getMailSubject()
    {
        return Yii::t('VorschlaegeModule.base', 'Vorschlag „{titel}“: {stand}', ['titel' => $this->titel(), 'stand' => $this->standText()]);
    }

    public function html()
    {
        return Yii::t('VorschlaegeModule.base', 'Neuer Stand beim Vorschlag {titel}: {stand}', [
            'titel' => Html::tag('strong', Html::encode($this->titel())),
            'stand' => Html::tag('strong', Html::encode($this->standText()))]);
    }
}
