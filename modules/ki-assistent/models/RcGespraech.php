<?php

namespace humhub\modules\kiAssistent\models;

use yii\db\ActiveRecord;

/**
 * Gespräch im Rathaus-Chat.
 * @property int $id
 * @property string $token_hash
 * @property int|null $user_id
 * @property string $name
 * @property string|null $email
 * @property string $stelle
 * @property string $status wartend | aktiv | nachricht | beantwortet | geschlossen
 * @property int|null $mitarbeiter_id
 * @property int $ki_erlaubt
 * @property string $sprache
 * @property string $created_at
 * @property string|null $angenommen_at
 * @property string|null $geschlossen_at
 * @property string $letzte_aktivitaet
 * @property string|null $buerger_gesehen_at
 * @property string|null $mail_at
 */
class RcGespraech extends ActiveRecord
{
    public static function tableName()
    {
        return 'rc_gespraech';
    }

    public static function perToken(string $token): ?self
    {
        if (!preg_match('/^[A-Za-z0-9_-]{32,64}$/', $token)) {
            return null;
        }
        return self::findOne(['token_hash' => hash('sha256', $token)]);
    }

    public function offen(): bool
    {
        return in_array($this->status, ['wartend', 'aktiv', 'nachricht'], true);
    }
}
