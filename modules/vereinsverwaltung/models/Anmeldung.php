<?php

namespace humhub\modules\vereinsverwaltung\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * Anmeldung zu einer Sitzung über den Anmeldelink (ohne Konto) oder von Hand durch den Vorstand.
 * Gespeichert wird nur, was zur Planung nötig ist; Löschung 30 Tage nach der Sitzung (Events::onCronDaily).
 *
 * @property int $id
 * @property int $space_id
 * @property int $versammlung_id
 * @property string $vorname
 * @property string $nachname
 * @property int $begleitung
 * @property string|null $email
 * @property string $token
 * @property string $quelle
 */
class Anmeldung extends ActiveRecord
{
    public const SCENARIO_LINK = 'link';
    public const MAX_BEGLEITUNG = 10;
    /** Tage nach der Sitzung, nach denen Anmeldungen gelöscht werden */
    public const LOESCHEN_NACH_TAGEN = 30;

    /** Altcha-Captcha (nur Gäste) und verstecktes Feld, das nur Bots ausfüllen */
    public $captcha;
    public $webseite;

    public static function tableName()
    {
        return 'vv_anmeldung';
    }

    public function scenarios()
    {
        return [
            self::SCENARIO_DEFAULT => ['vorname', 'nachname', 'begleitung', 'email'],
            self::SCENARIO_LINK => ['vorname', 'nachname', 'begleitung', 'email', 'captcha', 'webseite'],
        ];
    }

    public function rules()
    {
        return [
            [['vorname', 'nachname', 'email'], 'trim'],
            [['vorname', 'nachname'], 'required', 'message' => 'Bitte {attribute} angeben.'],
            [['vorname', 'nachname'], 'string', 'max' => 100],
            [['vorname', 'nachname'], 'match', 'pattern' => '/^[\p{L}][\p{L} .\'-]*$/u', 'message' => 'Bitte einen gültigen {attribute} angeben (nur Buchstaben).'],
            ['begleitung', 'default', 'value' => 0],
            ['begleitung', 'integer', 'min' => 0, 'max' => self::MAX_BEGLEITUNG, 'message' => 'Bitte eine Zahl angeben.',
                'tooBig' => 'Höchstens ' . self::MAX_BEGLEITUNG . ' Begleitpersonen je Anmeldung.', 'tooSmall' => 'Bitte eine Zahl ab 0 angeben.'],
            ['email', 'string', 'max' => 255],
            ['email', 'email', 'message' => 'Bitte eine gültige E-Mail-Adresse angeben oder das Feld leer lassen.'],
            ['email', 'default', 'value' => null],
            ['captcha', Yii::$app->captcha->getValidatorClass(), 'on' => self::SCENARIO_LINK, 'when' => fn() => Yii::$app->user->isGuest],
            ['webseite', 'safe', 'on' => self::SCENARIO_LINK],
        ];
    }

    public function attributeLabels()
    {
        return [
            'vorname' => 'Vorname', 'nachname' => 'Name', 'begleitung' => 'Begleitpersonen',
            'email' => 'E-Mail (freiwillig)', 'captcha' => 'Sicherheitsprüfung',
        ];
    }

    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = date('Y-m-d H:i:s');
            $this->created_by = Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
            $this->token = Yii::$app->security->generateRandomString(40);
        } else {
            $this->updated_at = date('Y-m-d H:i:s');
        }
        $this->begleitung = (int)$this->begleitung;
        return parent::beforeSave($insert);
    }

    public function getVersammlung()
    {
        return $this->hasOne(Versammlung::class, ['id' => 'versammlung_id']);
    }

    public function getName(): string
    {
        return trim($this->vorname . ' ' . $this->nachname);
    }

    public function getListenName(): string
    {
        return trim($this->nachname . ', ' . $this->vorname, ', ');
    }

    /** Personen dieser Anmeldung einschließlich Begleitung */
    public function personen(): int
    {
        return 1 + (int)$this->begleitung;
    }

    /** Gleicher Name (ohne Groß-/Kleinschreibung) schon angemeldet? */
    public function istDoppelt(): bool
    {
        return $this->gleicherName()->exists();
    }

    /**
     * Dieselbe Anmeldung noch einmal abgeschickt? Der Name allein genügt nicht (zwei Personen können gleich heißen):
     * mit E-Mail zählen Name + Adresse, ohne E-Mail nur eine gleiche Anmeldung der letzten 10 Minuten (Doppelklick).
     */
    public function vorhandene(): ?self
    {
        $q = $this->gleicherName()->orderBy(['id' => SORT_DESC]);
        if ($this->email) {
            $q->andWhere('LOWER(email) = :e', [':e' => mb_strtolower($this->email)]);
        } else {
            $q->andWhere(['email' => null, 'begleitung' => (int)$this->begleitung])
                ->andWhere(['>=', 'created_at', date('Y-m-d H:i:s', time() - 600)]);
        }
        return $q->one();
    }

    private function gleicherName(): \yii\db\ActiveQuery
    {
        $q = self::find()->where(['versammlung_id' => $this->versammlung_id])
            ->andWhere('LOWER(vorname) = :v AND LOWER(nachname) = :n', [':v' => mb_strtolower($this->vorname), ':n' => mb_strtolower($this->nachname)]);
        if (!$this->isNewRecord) {
            $q->andWhere(['!=', 'id', $this->id]);
        }
        return $q;
    }

    public function statusUrl(): string
    {
        return \yii\helpers\Url::to(['/vereinsverwaltung/anmelden/status', 't' => $this->token], true);
    }
}
