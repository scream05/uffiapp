<?php

namespace humhub\modules\maengelmelder\notifications;

use humhub\helpers\Html;
use humhub\modules\maengelmelder\models\MaengelStatus;
use humhub\modules\notification\components\BaseNotification;
use Yii;

/**
 * An meldende Person, alle, die der Meldung folgen, und „auch betroffen“: neuer Status einer Mängelmeldung.
 * Ersetzt den Statuskommentar (Kommentare plattformweit aus seit 05.12.2026). Payload: s = Status-Schlüssel.
 *
 * @property \humhub\modules\post\models\Post $source
 */
class StatusGeaendert extends BaseNotification
{
    public $moduleId = 'maengelmelder';
    public $requireOriginator = false;

    private function statusText(): string
    {
        return MaengelStatus::anzeigeLabel((string)($this->payload['s'] ?? ''));
    }

    public function getMailSubject()
    {
        return Yii::t('MaengelmelderModule.base', 'Mängelmeldung Nr. {nr}: {status}',
            ['nr' => $this->source->content->id, 'status' => $this->statusText()]);
    }

    public function html()
    {
        return Yii::t('MaengelmelderModule.base', 'Neuer Status der Mängelmeldung Nr. {nr}: {status}', [
            'nr' => $this->source->content->id,
            'status' => Html::tag('strong', Html::encode($this->statusText()))]);
    }
}
