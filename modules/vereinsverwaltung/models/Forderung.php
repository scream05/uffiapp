<?php

namespace humhub\modules\vereinsverwaltung\models;

use yii\db\ActiveRecord;

/**
 * Sollstellung Mitgliedsbeitrag (ein Datensatz je Mitglied und Jahr).
 *
 * @property Mitglied $mitglied
 * @property Buchung|null $buchung
 */
class Forderung extends ActiveRecord
{
    public const STATUS = [
        'offen' => 'offen',
        'lastschrift' => 'im Lastschrifteinzug',
        'bezahlt' => 'bezahlt',
        'erlassen' => 'erlassen',
    ];

    public static function tableName()
    {
        return 'vv_forderung';
    }

    public function getMitglied()
    {
        return $this->hasOne(Mitglied::class, ['id' => 'mitglied_id']);
    }

    public function getBuchung()
    {
        return $this->hasOne(Buchung::class, ['id' => 'buchung_id']);
    }

    public function istUeberfaellig(): bool
    {
        return in_array($this->status, ['offen'], true) && $this->faellig < date('Y-m-d');
    }
}
