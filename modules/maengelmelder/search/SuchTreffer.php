<?php

namespace humhub\modules\maengelmelder\search;

use humhub\modules\content\search\SearchRecord;
use humhub\modules\maengelmelder\components\Anonym;
use Yii;

/** Treffer der Schnellsuche: bei Mängelmeldungen „Bürgermeldung“ statt des Namens (Anonym) */
class SuchTreffer extends SearchRecord
{
    public function getDescription(): string
    {
        if (!Anonym::verbergen($this->content)) {
            return parent::getDescription();
        }
        $teile = [Anonym::titel($this->content), $this->content->container?->getDisplayName()];
        if ($this->content->created_at !== null) {
            $teile[] = Yii::$app->formatter->asDate($this->content->created_at, 'short');
        }
        return implode(' · ', array_filter($teile));
    }
}
