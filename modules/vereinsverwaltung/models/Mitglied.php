<?php

namespace humhub\modules\vereinsverwaltung\models;

use humhub\modules\user\models\User;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Sepa;
use Yii;
use yii\db\ActiveRecord;

/**
 * Mitglied des Vereins (muss kein Plattform-Konto haben). Bankdaten nur für Lastschrift.
 *
 * @property Forderung[] $forderungen
 * @property User|null $user
 */
class Mitglied extends ActiveRecord
{
    public const STATUS = [
        'antrag' => 'Antrag',
        'aktiv' => 'Mitglied',
        'ausgetreten' => 'Ausgeschieden',
        'abgelehnt' => 'Abgelehnt',
        'geloescht' => 'Daten gelöscht',
    ];

    public const AUSTRITT = [
        'austritt' => 'Austritt',
        'ausschluss' => 'Ausschluss',
        'tod' => 'Tod',
        'erloschen' => 'Erlöschen (juristische Person)',
    ];

    public const ZAHLWEISE = [
        'lastschrift' => 'SEPA-Lastschrift',
        'ueberweisung' => 'Überweisung / bar',
    ];

    /** Formularfeld für den abweichenden Beitrag (Eingabe in Euro) */
    public $beitragEuro;

    public static function tableName()
    {
        return 'vv_mitglied';
    }

    public function rules()
    {
        return [
            [['art', 'status', 'zahlweise'], 'required'],
            [['status'], 'in', 'range' => array_keys(self::STATUS)],
            [['zahlweise'], 'in', 'range' => array_keys(self::ZAHLWEISE)],
            [['austritt_grund'], 'in', 'range' => array_keys(self::AUSTRITT)],
            [['vorname', 'nachname', 'ort', 'kontoinhaber'], 'string', 'max' => 100],
            [['organisation', 'vertreten_durch', 'strasse'], 'string', 'max' => 200],
            [['plz'], 'string', 'max' => 10],
            [['telefon'], 'string', 'max' => 50],
            [['email'], 'email'],
            [['email'], 'string', 'max' => 150],
            [['bemerkung'], 'string', 'max' => 5000],
            [['bic'], 'match', 'pattern' => '/^[A-Za-z]{6}[A-Za-z0-9]{2}([A-Za-z0-9]{3})?$/', 'message' => 'Die BIC hat 8 oder 11 Zeichen.'],
            [['mandat_ref'], 'match', 'pattern' => "/^[A-Za-z0-9+?\\/\\-:().,' ]{1,35}$/", 'message' => 'Mandatsreferenz: höchstens 35 Zeichen, nur Buchstaben, Ziffern und + ? / - : ( ) . , \''],
            [['geburtsdatum', 'antrag_am', 'eintritt', 'austritt', 'mandat_datum'], 'date', 'format' => 'php:Y-m-d'],
            [['beitragEuro'], 'safe'],
            [['user_id'], 'integer'],
            [['vorname', 'nachname', 'organisation', 'vertreten_durch', 'strasse', 'plz', 'ort', 'email', 'telefon', 'kontoinhaber', 'iban', 'bic', 'mandat_ref', 'bemerkung'], 'trim'],
            [['geburtsdatum', 'antrag_am', 'eintritt', 'austritt', 'mandat_datum', 'austritt_grund', 'user_id', 'bic', 'iban', 'email', 'telefon'], 'default', 'value' => null],
            ['nachname', 'required', 'when' => fn() => trim((string)$this->organisation) === '', 'message' => 'Bitte Nachname oder Organisation angeben.'],
            ['iban', function () {
                if ($this->iban !== null && $this->iban !== '') {
                    if (!Sepa::ibanGueltig($this->iban)) {
                        $this->addError('iban', 'Die IBAN ist ungültig (Prüfziffer).');
                    } else {
                        $this->iban = Sepa::ibanNormal($this->iban);
                    }
                }
            }],
            ['zahlweise', function () {
                if ($this->zahlweise === 'lastschrift') {
                    foreach (['iban' => 'IBAN', 'kontoinhaber' => 'Kontoinhaber', 'mandat_datum' => 'Datum des Mandats'] as $f => $n) {
                        if (empty($this->$f)) {
                            $this->addError($f, "Für die Lastschrift fehlt: $n.");
                        }
                    }
                }
            }],
            ['eintritt', 'required', 'when' => fn() => $this->status === 'aktiv' || $this->status === 'ausgetreten', 'message' => 'Bitte das Eintrittsdatum angeben.'],
            ['austritt', 'required', 'when' => fn() => $this->status === 'ausgetreten', 'message' => 'Bitte das Datum des Ausscheidens angeben.'],
            ['beitragEuro', function () {
                if (trim((string)$this->beitragEuro) !== '' && Geld::parse($this->beitragEuro) === null) {
                    $this->addError('beitragEuro', 'Bitte einen Betrag wie 36,00 eingeben.');
                }
            }],
        ];
    }

    public function attributeLabels()
    {
        return [
            'nr' => 'Mitgliedsnummer', 'status' => 'Status', 'art' => 'Mitgliedsart', 'vorname' => 'Vorname', 'nachname' => 'Nachname',
            'organisation' => 'Organisation (bei juristischen Personen)', 'vertreten_durch' => 'vertreten durch', 'strasse' => 'Straße, Hausnummer',
            'plz' => 'PLZ', 'ort' => 'Ort', 'email' => 'E-Mail (für Einladungen)', 'telefon' => 'Telefon (freiwillig)', 'geburtsdatum' => 'Geburtsdatum',
            'user_id' => 'Konto auf der Plattform (freiwillig)', 'antrag_am' => 'Antrag vom', 'eintritt' => 'Eintritt (Aufnahme durch den Vorstand)',
            'austritt' => 'Ausgeschieden zum', 'austritt_grund' => 'Grund', 'beitragEuro' => 'Abweichender Jahresbeitrag (€, leer = laut Beitragsordnung)',
            'zahlweise' => 'Zahlweise', 'kontoinhaber' => 'Kontoinhaber/in', 'iban' => 'IBAN', 'bic' => 'BIC (freiwillig)',
            'mandat_ref' => 'Mandatsreferenz', 'mandat_datum' => 'Mandat unterschrieben am', 'bemerkung' => 'Interne Bemerkung',
        ];
    }

    public function afterFind()
    {
        parent::afterFind();
        $this->beitragEuro = Geld::feld($this->beitrag_abweichend);
    }

    public function beforeSave($insert)
    {
        $this->beitrag_abweichend = trim((string)$this->beitragEuro) === '' ? null : Geld::parse($this->beitragEuro);
        if ($insert) {
            $this->created_at = date('Y-m-d H:i:s');
            $this->created_by = Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
            if (!$this->nr) {
                $this->nr = (int)self::find()->where(['space_id' => $this->space_id])->max('nr') + 1;
            }
        } else {
            $this->updated_at = date('Y-m-d H:i:s');
            $this->updated_by = Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
        }
        if ($this->zahlweise === 'lastschrift' && empty($this->mandat_ref)) {
            $this->mandat_ref = 'MITGLIED-' . $this->nr;
        }
        // Neues Konto oder neues Mandat → wieder Erstlastschrift
        if (!$insert && ($this->isAttributeChanged('iban') || $this->isAttributeChanged('mandat_ref'))) {
            $this->mandat_genutzt = false;
        }
        return parent::beforeSave($insert);
    }

    public function getName(): string
    {
        $p = trim($this->vorname . ' ' . $this->nachname);
        if ($this->organisation) {
            return $this->organisation . ($p !== '' ? " ($p)" : '');
        }
        return $p !== '' ? $p : 'Mitglied ' . $this->nr;
    }

    /** Für „Guten Tag …“ */
    public function anredeName(): string
    {
        $p = trim($this->vorname . ' ' . $this->nachname);
        return $p !== '' ? $p : (string)$this->organisation;
    }

    /** Sortier-/Listenname „Nachname, Vorname“ */
    public function getListenName(): string
    {
        if ($this->organisation) {
            return $this->organisation;
        }
        return trim($this->nachname . ($this->vorname ? ', ' . $this->vorname : ''));
    }

    public function getForderungen()
    {
        return $this->hasMany(Forderung::class, ['mitglied_id' => 'id'])->orderBy(['jahr' => SORT_DESC]);
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    /** Jahresbeitrag in Cent (abweichend oder laut Satz) */
    public function jahresbeitrag(array $saetze): int
    {
        if ($this->beitrag_abweichend !== null) {
            return (int)$this->beitrag_abweichend;
        }
        return isset($saetze[$this->art]) ? (int)$saetze[$this->art]->betrag : 0;
    }

    public function lastschriftFaehig(): bool
    {
        return $this->zahlweise === 'lastschrift' && Sepa::ibanGueltig($this->iban) && $this->mandat_datum && $this->mandat_ref;
    }

    /** War das Mitglied in diesem Jahr Mitglied? */
    public function mitgliedIm(int $jahr): bool
    {
        return $this->eintritt && $this->eintritt <= "$jahr-12-31" && (!$this->austritt || $this->austritt >= "$jahr-01-01");
    }

    /** DSGVO: personenbezogene Daten entfernen, Nummer, Art und Beitragsbuchungen bleiben (Aufbewahrung Kasse) */
    public function anonymisieren(): void
    {
        foreach (['vorname', 'nachname', 'organisation', 'vertreten_durch', 'strasse', 'plz', 'ort', 'email', 'telefon', 'geburtsdatum',
                     'user_id', 'kontoinhaber', 'iban', 'bic', 'bemerkung'] as $f) {
            $this->$f = null;
        }
        $this->nachname = 'Gelöscht';
        $this->zahlweise = 'ueberweisung';
        $this->status = 'geloescht';
        $this->save(false);
        Versand::updateAll(['email' => null], ['mitglied_id' => $this->id]);
    }
}
