<?php

namespace humhub\modules\nachbarnhelfen\models;

use humhub\modules\user\models\User;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $eintrag_id
 * @property int $user_id
 * @property string $grund
 * @property string $created_at
 * @property-read Eintrag $eintrag
 * @property-read User|null $user
 */
class Meldung extends ActiveRecord
{
    public static function tableName()
    {
        return 'nh_meldung';
    }

    public function getEintrag()
    {
        return $this->hasOne(Eintrag::class, ['id' => 'eintrag_id']);
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }
}
