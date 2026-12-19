<?php

namespace humhub\modules\nachbarnhelfen\models;

use humhub\modules\nachbarnhelfen\Module;
use humhub\modules\user\models\User;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $art suche|biete
 * @property string $kategorie
 * @property string $text
 * @property string $wann
 * @property string|null $datum
 * @property string $ortsteil
 * @property int $fuer_andere
 * @property string $status offen|erledigt
 * @property string $laeuft_bis
 * @property string|null $erledigt_am
 * @property int $created_by
 * @property string $created_at
 * @property-read User|null $user
 * @property-read Meldung[] $meldungen
 */
class Eintrag extends ActiveRecord
{
    public static function tableName()
    {
        return 'nh_eintrag';
    }

    public function rules()
    {
        return [
            [['art', 'kategorie', 'text', 'wann', 'ortsteil'], 'required'],
            ['art', 'in', 'range' => ['suche', 'biete']],
            ['kategorie', 'in', 'range' => Module::KATEGORIEN],
            ['wann', 'in', 'range' => Module::WANN],
            ['ortsteil', 'in', 'range' => Module::ortsteile()],
            ['text', 'filter', 'filter' => fn($v) => trim(preg_replace('/\s+/u', ' ', (string)$v))],
            ['text', 'string', 'min' => 5, 'max' => 300],
            ['datum', 'date', 'format' => 'php:Y-m-d', 'skipOnEmpty' => true],
            ['datum', 'validateDatum'],
            ['fuer_andere', 'boolean'],
        ];
    }

    public function validateDatum($attr)
    {
        if ($this->datum === '' || $this->datum === null) {
            $this->datum = null;
            return;
        }
        if ($this->datum < date('Y-m-d')) {
            $this->addError($attr, \Yii::t('NachbarnhelfenModule.base', 'Das Datum liegt in der Vergangenheit.'));
        } elseif ($this->datum > date('Y-m-d', strtotime('+6 months'))) {
            $this->addError($attr, \Yii::t('NachbarnhelfenModule.base', 'Bitte ein Datum in den nächsten sechs Monaten wählen.'));
        }
    }

    public function attributeLabels()
    {
        return [
            'art' => \Yii::t('NachbarnhelfenModule.base', 'Ich …'),
            'kategorie' => \Yii::t('NachbarnhelfenModule.base', 'Kategorie'),
            'text' => \Yii::t('NachbarnhelfenModule.base', 'Worum geht es?'),
            'wann' => \Yii::t('NachbarnhelfenModule.base', 'Wann?'),
            'datum' => \Yii::t('NachbarnhelfenModule.base', 'Datum'),
            'ortsteil' => \Yii::t('NachbarnhelfenModule.base', 'Ortsteil'),
            'fuer_andere' => \Yii::t('NachbarnhelfenModule.base', 'Ich stelle das für jemand anderen ein (z. B. Mutter, Nachbarin)'),
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    public function getMeldungen()
    {
        return $this->hasMany(Meldung::class, ['eintrag_id' => 'id']);
    }

    public function istSichtbar(): bool
    {
        return $this->status === 'offen' && $this->laeuft_bis >= date('Y-m-d');
    }

    /** Einmaliger Termin vorbei → Eintrag nicht mehr sinnvoll */
    public function istAbgelaufen(): bool
    {
        return $this->laeuft_bis < date('Y-m-d');
    }
}
