<?php

namespace humhub\modules\kiAssistent\models;

use yii\db\ActiveRecord;

/**
 * Nachricht im Rathaus-Chat.
 * @property int $id
 * @property int $gespraech_id
 * @property string $von buerger | team | ki | system
 * @property int|null $user_id
 * @property string $text
 * @property string $created_at
 */
class RcNachricht extends ActiveRecord
{
    public static function tableName()
    {
        return 'rc_nachricht';
    }
}
