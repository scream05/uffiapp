<?php

namespace humhub\modules\vereinsverwaltung\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * Kassenbuch (Einnahmen-Überschuss-Rechnung). Buchungen werden nie geändert oder gelöscht;
 * Fehler werden per Storno (Gegenbuchung mit Verweis) korrigiert. Belegnummer laufend je Jahr.
 *
 * @property Mitglied|null $mitglied
 */
class Buchung extends ActiveRecord
{
    public const KONTEN = ['bank' => 'Bankkonto', 'bar' => 'Barkasse'];

    /** Die vier Bereiche eines gemeinnützigen Vereins (Abgabenordnung) + Geldtransit */
    public const SPHAEREN = [
        'ideell' => 'Ideeller Bereich',
        'vermoegen' => 'Vermögensverwaltung',
        'zweck' => 'Zweckbetrieb',
        'wirtschaft' => 'Wirtschaftlicher Geschäftsbetrieb',
        'transit' => 'Geldtransit (Bank ↔ Kasse)',
    ];

    /** Kategorie => [Bezeichnung, übliche Sphäre, Richtung (+1 Einnahme, -1 Ausgabe, 0 beides)] */
    public const KATEGORIEN = [
        'beitraege' => ['Mitgliedsbeiträge', 'ideell', 1],
        'spenden' => ['Spenden', 'ideell', 1],
        'zuschuesse' => ['Zuschüsse / Fördermittel', 'ideell', 1],
        'zinsen' => ['Zinsen', 'vermoegen', 1],
        'sonst_ein' => ['Sonstige Einnahmen', 'ideell', 1],
        'betrieb' => ['Betrieb der Plattform (Server, Domain, Dienste)', 'ideell', -1],
        'ki' => ['KI-Dienste', 'ideell', -1],
        'versicherung' => ['Versicherungen', 'ideell', -1],
        'gebuehren' => ['Bank- und Kontogebühren', 'ideell', -1],
        'ruecklastschrift' => ['Rücklastschriften', 'ideell', 0],
        'verwaltung' => ['Verwaltung (Porto, Büro, Register, Notar)', 'ideell', -1],
        'veranstaltung' => ['Veranstaltungen / Öffentlichkeitsarbeit', 'ideell', -1],
        'ehrenamt' => ['Ehrenamtspauschale / Aufwandsersatz', 'ideell', -1],
        'sonst_aus' => ['Sonstige Ausgaben', 'ideell', -1],
        'transit' => ['Geldtransit', 'transit', 0],
        'eroeffnung' => ['Anfangsbestand (Eröffnung)', 'transit', 0],
    ];

    public static function tableName()
    {
        return 'vv_buchung';
    }

    public function getMitglied()
    {
        return $this->hasOne(Mitglied::class, ['id' => 'mitglied_id']);
    }

    public function kategorieText(): string
    {
        return self::KATEGORIEN[$this->kategorie][0] ?? $this->kategorie;
    }

    /** Nächste Belegnummer „2027-0001“ (unter Sperre aufrufen, siehe Kasse::buchen) */
    public static function naechsteBelegNr(int $spaceId, string $datum): string
    {
        $jahr = substr($datum, 0, 4);
        $max = self::find()->where(['space_id' => $spaceId])->andWhere(['like', 'beleg_nr', $jahr . '-%', false])->max('beleg_nr');
        $n = $max ? (int)substr($max, 5) + 1 : 1;
        return sprintf('%s-%04d', $jahr, $n);
    }

    public function beforeSave($insert)
    {
        if (!$insert) {
            // Nur Storno-Verweis und Beleg dürfen nachträglich gesetzt werden
            foreach (['datum', 'konto', 'betrag', 'text', 'sphaere', 'kategorie', 'beleg_nr', 'space_id'] as $f) {
                if ($this->isAttributeChanged($f)) {
                    throw new \LogicException('Buchungen sind unveränderlich');
                }
            }
        } else {
            $this->created_at = date('Y-m-d H:i:s');
            $this->created_by = Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
        }
        return parent::beforeSave($insert);
    }

    public function beforeDelete()
    {
        return false;
    }
}
