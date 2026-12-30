<?php

namespace humhub\modules\vereinsverwaltung\components;

use humhub\modules\space\models\Space;
use humhub\modules\vereinsverwaltung\models\Beitragssatz;
use humhub\modules\vereinsverwaltung\models\Log;
use humhub\modules\vereinsverwaltung\models\Versand;
use Yii;

/**
 * Vereinsdaten (Einstellungen je Space), Änderungsprotokoll und Mailversand an Mitglieder.
 */
class Verein
{
    public const FELDER = [
        'name' => 'Name des Vereins',
        'anschrift' => 'Anschrift (für Briefkopf, Mails und Datenschutzhinweis)',
        'email' => 'E-Mail des Vereins (Antworten auf Mails gehen dorthin)',
        'iban' => 'IBAN des Vereinskontos',
        'bic' => 'BIC des Vereinskontos (freiwillig)',
        'bank' => 'Kreditinstitut',
        'glaeubiger_id' => 'Gläubiger-Identifikationsnummer (Bundesbank)',
        'faellig' => 'Beitrag fällig am (TT.MM.)',
        'halber_beitrag_ab' => 'Halber Beitrag bei Eintritt nach (TT.MM., leer = nie)',
        'vorab_tage' => 'Vorabinformation Lastschrift: Tage vor dem Einzug',
        'mv_frist_tage' => 'Einladungsfrist Mitgliederversammlung (Tage, § 11 Abs. 2)',
        'loeschen_nach_jahren' => 'Mitgliedsdaten nach Austritt löschen nach (Jahren)',
    ];

    public const VORGABEN = [
        'faellig' => '31.03.',
        'halber_beitrag_ab' => '30.06.',
        'vorab_tage' => '14',
        'mv_frist_tage' => '14',
        'loeschen_nach_jahren' => '2',
    ];

    public function __construct(public Space $space)
    {
    }

    public function get(string $key): string
    {
        $v = Yii::$app->getModule('vereinsverwaltung')->settings->contentContainer($this->space)->get($key);
        if ($v === null || $v === '') {
            if ($key === 'name') {
                return $this->space->name;
            }
            return self::VORGABEN[$key] ?? '';
        }
        return (string)$v;
    }

    public function set(string $key, ?string $wert): void
    {
        Yii::$app->getModule('vereinsverwaltung')->settings->contentContainer($this->space)->set($key, $wert === null ? null : trim($wert));
    }

    /** Geschäftsjahre, deren Kassenbuch abgeschlossen ist */
    public function abgeschlossen(): array
    {
        return array_map('intval', array_filter(explode(',', $this->get('abgeschlossen'))));
    }

    public function istAbgeschlossen(int $jahr): bool
    {
        return in_array($jahr, $this->abgeschlossen(), true);
    }

    public function abschliessen(int $jahr): void
    {
        $j = $this->abgeschlossen();
        $j[] = $jahr;
        $j = array_unique($j);
        sort($j);
        $this->set('abgeschlossen', implode(',', $j));
    }

    /** Für SEPA: alle Pflichtangaben da? Gibt fehlende Felder zurück */
    public function sepaFehlt(): array
    {
        $fehlt = [];
        if (!Sepa::ibanGueltig($this->get('iban'))) {
            $fehlt[] = 'IBAN des Vereins';
        }
        if (!Sepa::glaeubigerGueltig($this->get('glaeubiger_id'))) {
            $fehlt[] = 'Gläubiger-ID';
        }
        return $fehlt;
    }

    public function sepaDaten(): array
    {
        return ['name' => $this->get('name'), 'iban' => $this->get('iban'), 'bic' => $this->get('bic'), 'glaeubiger_id' => $this->get('glaeubiger_id')];
    }

    /** Datum „TT.MM.“ im Jahr → Y-m-d */
    public function stichtag(string $key, int $jahr): ?string
    {
        if (!preg_match('/^(\d{1,2})\.(\d{1,2})\.?$/', trim($this->get($key)), $m)) {
            return null;
        }
        return checkdate((int)$m[2], (int)$m[1], $jahr) ? sprintf('%04d-%02d-%02d', $jahr, $m[2], $m[1]) : null;
    }

    /** Beitragssätze; beim ersten Aufruf die Vorschläge der Beitragsordnung (Gründungsunterlagen) anlegen */
    public function saetze(): array
    {
        $s = Beitragssatz::find()->where(['space_id' => $this->space->id])->orderBy(['sortierung' => SORT_ASC])->indexBy('art')->all();
        if ($s) {
            return $s;
        }
        $vorschlag = [
            ['ordentlich', 'Ordentliches Mitglied, natürliche Person', 2400, false, true],
            ['ermaessigt', 'Ordentliches Mitglied, ermäßigt', 1200, false, true],
            ['juristisch', 'Ordentliches Mitglied, juristische Person', 3000, false, true],
            ['foerder', 'Fördermitglied, natürliche Person', 3600, true, false],
            ['foerder_jur', 'Fördermitglied, juristische Person', 10000, true, false],
            ['ehren', 'Ehrenmitglied', 0, false, true],
        ];
        foreach ($vorschlag as $i => [$art, $bez, $betrag, $mindest, $stimme]) {
            $b = new Beitragssatz(['space_id' => $this->space->id, 'art' => $art, 'bezeichnung' => $bez, 'betrag' => $betrag,
                'mindestbetrag' => $mindest, 'stimmrecht' => $stimme, 'sortierung' => $i]);
            $b->save(false);
        }
        return Beitragssatz::find()->where(['space_id' => $this->space->id])->orderBy(['sortierung' => SORT_ASC])->indexBy('art')->all();
    }

    public function log(string $aktion, string $text = ''): void
    {
        $l = new Log([
            'space_id' => $this->space->id,
            'zeit' => date('Y-m-d H:i:s'),
            'user_id' => Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null,
            'aktion' => $aktion,
            'text' => mb_substr($text, 0, 500),
        ]);
        $l->save(false);
    }

    /**
     * Mail an ein Mitglied oder Vorstandskonto. Absender ist die Plattformadresse mit dem Vereinsnamen (DMARC),
     * Antworten gehen an die Vereinsadresse. Jeder Versuch landet im Versandnachweis.
     *
     * @param array $anhang [['inhalt', 'dateiname', 'mime'], …]
     */
    public function mail(string $an, string $betreff, string $text, string $anlass, ?int $bezugId = null, ?int $mitgliedId = null, ?int $userId = null, array $anhang = []): bool
    {
        $ok = false;
        if ($an !== '' && filter_var($an, FILTER_VALIDATE_EMAIL)) {
            try {
                $mailer = Yii::$app->mailer;
                $html = $this->mailHtml($text);
                $mail = $mailer->compose()
                    ->setFrom([Yii::$app->settings->get('mailerSystemEmailAddress') => mb_substr($this->get('name'), 0, 120)])
                    ->setTo($an)
                    ->setSubject($betreff);
                $antwort = $this->get('email');
                if ($antwort !== '' && filter_var($antwort, FILTER_VALIDATE_EMAIL)) {
                    $mail->setReplyTo($antwort);
                }
                $sym = $mail->getSymfonyEmail();
                $sym->text($text)->html($html);
                foreach ($anhang as [$inhalt, $name, $mime]) {
                    $sym->attach($inhalt, $name, $mime);
                }
                $ok = (bool)$mail->send();
            } catch (\Throwable $e) {
                Yii::error($e, 'vereinsverwaltung');
            }
        }
        $v = new Versand([
            'space_id' => $this->space->id,
            'anlass' => $anlass,
            'bezug_id' => $bezugId,
            'mitglied_id' => $mitgliedId,
            'user_id' => $userId,
            'email' => $an ?: null,
            'betreff' => mb_substr($betreff, 0, 255),
            'ok' => $ok,
            'gesendet_am' => date('Y-m-d H:i:s'),
            'gesendet_von' => Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null,
        ]);
        $v->save(false);
        return $ok;
    }

    /** HTML-Fassung einer Mail im Plattform-Layout (Versand und Vorschau) */
    public function mailHtml(string $text): string
    {
        $mailer = Yii::$app->mailer;
        $html = nl2br(\yii\helpers\Html::encode($text), false);
        $html = preg_replace('#https?://[^\s<]+#', '<a href="$0">$0</a>', $html);
        return $mailer->render('@humhub/views/mail/TextOnly', ['message' => $html], $mailer->htmlLayout);
    }

    public function gruss(): string
    {
        $s = "Viele Grüße\nDer Vorstand\n" . $this->get('name');
        if ($this->get('anschrift') !== '') {
            $s .= "\n" . $this->get('anschrift');
        }
        return $s;
    }
}
