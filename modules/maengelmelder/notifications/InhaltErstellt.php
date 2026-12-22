<?php

namespace humhub\modules\maengelmelder\notifications;

use humhub\modules\content\notifications\ContentCreated;
use humhub\modules\maengelmelder\components\Anonym;
use humhub\modules\user\models\User;
use Yii;

/**
 * Ersetzt die Kern-Benachrichtigung „… hat … erstellt“ (per Yii::$container, siehe Events::onBeforeRequest): Bei
 * Mängelmeldungen steht je Empfänger ohne Namensrecht das Sammelkonto „Bürgermeldung“ als Absender im Objekt – sonst
 * stünde der Name der meldenden Person in Mail, Push und Live-Hinweis (die Kanäle rendern aus diesem Objekt, nicht aus
 * dem Datensatz, den Anonym::onBenachrichtigung anpasst). Alle anderen Inhalte unverändert.
 * In der Datenbank steht weiter die Kern-Klasse (Anonym::onBenachrichtigung).
 */
class InhaltErstellt extends ContentCreated
{
    private ?User $echt = null;

    public function saveRecord(User $user)
    {
        $this->echt ??= $this->originator;
        $this->originator = $this->echt; // vorheriger Empfänger kann das Sammelkonto bekommen haben
        if ($this->echt !== null && Anonym::istMeldung($this->source->content ?? null) && !Anonym::namenSichtbar($user)) {
            $sammel = Yii::$app->getModule('maengelmelder')?->getGastKonto();
            if ($sammel === null) {
                return false; // lieber keine Benachrichtigung als eine mit Namen
            }
            $this->originator = $sammel;
        }
        return parent::saveRecord($user);
    }

    public function isOriginator(User $user)
    {
        $echt = $this->echt ?? $this->originator;
        return $echt && $echt->id === $user->id;
    }

    public function isBlockedFromUser(User $user): bool
    {
        $echt = $this->echt ?? $this->originator;
        return $echt && $user->isBlockedForUser($echt);
    }
}
