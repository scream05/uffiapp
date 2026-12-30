<?php

namespace humhub\modules\vereinsverwaltung\models;

use Yii;
use yii\db\ActiveRecord;

/** Mitgliederversammlung oder Vorstandssitzung mit Einladung und Protokoll */
class Versammlung extends ActiveRecord
{
    public const ARTEN = [
        'mv' => 'Ordentliche Mitgliederversammlung',
        'amv' => 'Außerordentliche Mitgliederversammlung',
        'vorstand' => 'Vorstandssitzung',
        'sonstige' => 'Eigene Sitzung (z. B. Gründungsversammlung)',
    ];

    /** Wer zu einer eigenen Sitzung eingeladen wird */
    public const KREISE = [
        'mitglieder' => 'alle Mitglieder',
        'vorstand' => 'Vorstand',
    ];

    public const FORMEN = [
        'praesenz' => 'vor Ort',
        'virtuell' => 'online (virtuell)',
        'hybrid' => 'vor Ort und online (hybrid)',
    ];

    public static function tableName()
    {
        return 'vv_versammlung';
    }

    public function rules()
    {
        return [
            [['art', 'titel', 'beginn', 'tagesordnung', 'form'], 'required'],
            [['art'], 'in', 'range' => array_keys(self::ARTEN)],
            [['form'], 'in', 'range' => array_keys(self::FORMEN)],
            [['art_name'], 'trim'],
            [['art_name'], 'string', 'max' => 100],
            [['kreis'], 'in', 'range' => array_keys(self::KREISE)],
            [['art_name', 'kreis'], 'required', 'when' => fn() => $this->art === 'sonstige', 'message' => 'Bei einer eigenen Sitzung bitte angeben.'],
            [['titel'], 'string', 'max' => 200],
            [['ort'], 'string', 'max' => 255],
            [['einladung_betreff'], 'string', 'max' => 200],
            [['zugang'], 'string', 'max' => 500],
            [['leitung', 'protokollfuehrung'], 'string', 'max' => 150],
            [['tagesordnung', 'einladung_text', 'protokoll'], 'string', 'max' => 60000],
            [['beginn'], 'datetime', 'format' => 'php:Y-m-d H:i'],
            [['gaeste'], 'integer', 'min' => 0],
            [['ort', 'zugang', 'leitung', 'protokollfuehrung', 'gaeste'], 'default', 'value' => null],
            ['ort', 'required', 'when' => fn() => $this->form !== 'virtuell', 'message' => 'Bitte den Ort angeben.'],
            ['zugang', 'required', 'when' => fn() => $this->form !== 'praesenz', 'message' => 'Bitte den Zugang (Link) für die Online-Teilnahme angeben.'],
            [['anmeldung_aktiv'], 'boolean'],
            [['anmeldung_bis'], 'datetime', 'format' => 'php:Y-m-d H:i', 'message' => 'Bitte ein gültiges Datum mit Uhrzeit angeben.'],
            [['anmeldung_max'], 'integer', 'min' => 1, 'max' => 9999, 'message' => 'Bitte eine Zahl angeben.'],
            [['anmeldung_bis', 'anmeldung_max'], 'default', 'value' => null],
        ];
    }

    public function attributeLabels()
    {
        return [
            'art' => 'Art', 'art_name' => 'Name der Sitzungsart', 'kreis' => 'Eingeladen werden', 'titel' => 'Titel', 'beginn' => 'Beginn', 'ort' => 'Ort', 'form' => 'Form',
            'zugang' => 'Zugang für Online-Teilnahme (Link, ggf. Kennwort) – steht nur in den Mails an Teilnahmeberechtigte',
            'tagesordnung' => 'Tagesordnung (ein Punkt je Zeile)', 'einladung_betreff' => 'Betreff der Einladung', 'einladung_text' => 'Einladungstext',
            'leitung' => 'Versammlungsleitung', 'protokollfuehrung' => 'Protokollführung', 'gaeste' => 'Gäste (Anzahl)', 'protokoll' => 'Protokoll',
            'anmeldung_aktiv' => 'Anmeldung per Link erlauben', 'anmeldung_bis' => 'Anmeldeschluss (leer = bis Sitzungsbeginn)',
            'anmeldung_max' => 'Höchstzahl Personen inkl. Begleitung (leer = unbegrenzt)',
        ];
    }

    public function beforeSave($insert)
    {
        $uid = Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null;
        if ($insert) {
            $this->created_at = date('Y-m-d H:i:s');
            $this->created_by = $uid;
        } else {
            $this->updated_at = date('Y-m-d H:i:s');
            $this->updated_by = $uid;
        }
        if ($this->art !== 'sonstige') {
            $this->art_name = $this->kreis = null;
        }
        if ($this->anmeldung_aktiv && !$this->anmeldung_token) {
            $this->anmeldung_token = Yii::$app->security->generateRandomString(32);
        }
        return parent::beforeSave($insert);
    }

    /** Lädt alle Mitglieder ein (MV, außerordentliche MV oder eigene Sitzung mit Kreis „Mitglieder“) */
    public function istMv(): bool
    {
        return $this->art === 'sonstige' ? $this->kreis === 'mitglieder' : $this->art !== 'vorstand';
    }

    /** Mitgliederversammlung nach Satzung: Einladungsfrist § 11 Abs. 2 gilt */
    public function istSatzungsMv(): bool
    {
        return in_array($this->art, ['mv', 'amv'], true);
    }

    /** Anzeigename der Art; bei eigener Sitzung der frei gewählte Name */
    public function artText(): string
    {
        return $this->art === 'sonstige' ? (string)$this->art_name : (self::ARTEN[$this->art] ?? (string)$this->art);
    }

    /** @return string[] Tagesordnungspunkte */
    public function tops(): array
    {
        $tops = [];
        foreach (preg_split('/\R/', (string)$this->tagesordnung) as $z) {
            $z = trim(preg_replace('/^(TOP\s*)?\d+[.):]?\s*/i', '', trim($z)));
            if ($z !== '') {
                $tops[] = $z;
            }
        }
        return $tops;
    }

    public function anwesendIds(): array
    {
        return array_map('intval', array_filter(explode(',', (string)$this->anwesend)));
    }

    public function zeitText(): string
    {
        $t = strtotime($this->beginn);
        $tage = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
        return $tage[(int)date('w', $t)] . ', ' . date('d.m.Y', $t) . ', ' . date('H:i', $t) . ' Uhr';
    }

    /** Termin als iCalendar-Anhang (Ortszeit Europe/Berlin) */
    public function ics(string $verein): string
    {
        $esc = fn($s) => str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\;", "\\,", "\\n", "\\n"], (string)$s);
        $start = new \DateTime($this->beginn, new \DateTimeZone('Europe/Berlin'));
        $ende = (clone $start)->modify('+2 hours');
        $ort = $this->form === 'virtuell' ? 'online' : (string)$this->ort;
        $z = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Rund um Uffni//Vereinsverwaltung//DE', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:vv-versammlung-' . $this->id . '@community.rundumuffni.de',
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART;TZID=Europe/Berlin:' . $start->format('Ymd\THis'),
            'DTEND;TZID=Europe/Berlin:' . $ende->format('Ymd\THis'),
            'SUMMARY:' . $esc($this->titel . ' – ' . $verein),
            'LOCATION:' . $esc($ort),
            'DESCRIPTION:' . $esc("Tagesordnung:\n" . implode("\n", array_map(fn($i, $t) => ($i + 1) . '. ' . $t, array_keys($this->tops()), $this->tops()))),
            'END:VEVENT', 'END:VCALENDAR',
        ];
        return implode("\r\n", $z) . "\r\n";
    }

    public function getAnmeldungen()
    {
        return $this->hasMany(Anmeldung::class, ['versammlung_id' => 'id'])->orderBy(['nachname' => SORT_ASC, 'vorname' => SORT_ASC]);
    }

    /** Angemeldete Personen einschließlich Begleitung */
    public function angemeldetePersonen(): int
    {
        return (int)Anmeldung::find()->where(['versammlung_id' => $this->id])->sum('1 + begleitung');
    }

    /** Ende der Anmeldefrist: Anmeldeschluss oder Sitzungsbeginn */
    public function anmeldeschluss(): string
    {
        return $this->anmeldung_bis ?: $this->beginn;
    }

    /** null = Anmeldung möglich, sonst der Grund, warum nicht */
    public function anmeldungGesperrt(int $weiterePersonen = 0): ?string
    {
        if (!$this->anmeldung_aktiv || !$this->anmeldung_token) {
            return 'Für diese Sitzung ist keine Anmeldung (mehr) möglich.';
        }
        if (date('Y-m-d H:i:s') >= $this->anmeldeschluss()) {
            return 'Die Anmeldefrist ist abgelaufen (' . date('d.m.Y, H:i', strtotime($this->anmeldeschluss())) . ' Uhr).';
        }
        if ($this->anmeldung_max && $this->angemeldetePersonen() + $weiterePersonen > (int)$this->anmeldung_max) {
            $frei = max(0, (int)$this->anmeldung_max - $this->angemeldetePersonen());
            return $frei === 0 ? 'Leider sind schon alle Plätze vergeben.' : 'Leider ' . ($frei === 1 ? 'ist nur noch 1 Platz' : "sind nur noch $frei Plätze") . ' frei.';
        }
        return null;
    }

    public function anmeldeUrl(): ?string
    {
        return $this->anmeldung_token ? \yii\helpers\Url::to(['/vereinsverwaltung/anmelden/index', 't' => $this->anmeldung_token], true) : null;
    }
}
