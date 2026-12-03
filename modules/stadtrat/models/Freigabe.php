<?php

namespace humhub\modules\stadtrat\models;

use humhub\modules\content\models\Content;
use humhub\modules\user\models\User;
use yii\db\ActiveRecord;

/**
 * Vier-Augen-Freigabe eines Inhalts (letzter Stand), siehe components/Freigabe.php.
 *
 * @property int $content_id
 * @property string $art neu | aenderung
 * @property string $status offen | freigegeben | zurueck
 * @property int $sichtbarkeit gewünschte Sichtbarkeit nach der Freigabe
 * @property string|null $geplant_at gewünschte geplante Veröffentlichung (UTC)
 * @property int $eingereicht_by
 * @property string $eingereicht_at
 * @property int|null $geprueft_by
 * @property string|null $geprueft_at
 * @property string|null $hinweis
 *
 * @property-read Content|null $content
 * @property-read User|null $einreicher
 * @property-read User|null $pruefer
 */
class Freigabe extends ActiveRecord
{
    public const OFFEN = 'offen';
    public const FREIGEGEBEN = 'freigegeben';
    public const ZURUECK = 'zurueck';

    public static function tableName()
    {
        return 'stadtrat_freigabe';
    }

    public function getContent()
    {
        return $this->hasOne(Content::class, ['id' => 'content_id']);
    }

    public function getEinreicher()
    {
        return $this->hasOne(User::class, ['id' => 'eingereicht_by']);
    }

    public function getPruefer()
    {
        return $this->hasOne(User::class, ['id' => 'geprueft_by']);
    }
}
