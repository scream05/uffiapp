<?php

namespace humhub\modules\kurse\components;

use humhub\modules\kurse\models\Anmeldung;
use humhub\modules\maengelmelder\components\Imap;
use humhub\modules\maengelmelder\components\MailEingang;
use Yii;

/**
 * Unzustellbare Kursmails an die Kursleitung melden. Kursmails gehen über das Postfach der Plattform (app@rundumuffni.de);
 * kommt eine Mail an Eltern nicht an, landet die Fehlermeldung („Mail Delivery Subsystem“) dort und nicht bei der
 * Kursleitung. `yii kurse/unzustellbar` holt diese Meldungen der letzten 3 Tage per IMAP (Client und Zugang wie der
 * Mail-Eingang des Mängelmelders), ordnet sie der Anmeldung zu (Kopfzeile X-Uffi-Anmeldung, bei älteren Mails über
 * Empfänger + Antwortadresse des Kurses) und schickt der Kontakt-E-Mail des Kurses einen kurzen Hinweis.
 * Nur endgültige Fehler („failed“), keine Verzögerungsmeldungen. Je Originalmail höchstens ein Hinweis.
 */
class Unzustellbar
{
    /** Gmail-Label für ausgewertete Fehlermeldungen (zur Übersicht im Postfach) */
    public const LABEL = 'Kurse-Unzustellbar';
    public const KOPF = 'X-Uffi-Anmeldung';
    /** Zur selben Anmeldung und Adresse höchstens ein Hinweis in diesem Zeitraum */
    public const SPERRE_TAGE = 7;

    /**
     * @param bool $nurMarkieren alle gefundenen Fehlermeldungen als erledigt merken, ohne Hinweis (Altbestand beim Einschalten)
     * @return string[] Protokollzeilen
     */
    public static function abrufen(bool $probelauf = false, int $tage = 3, bool $nurMarkieren = false): array
    {
        class_exists(MailEingang::class); // lädt Imap/Mime (stehen in derselben Datei)
        $settings = Yii::$app->getModule('kurse')->settings;
        $log = [];
        $imap = new Imap(MailEingang::IMAP_HOST, MailEingang::IMAP_PORT);
        $imap->login((string)Yii::$app->settings->get('mailerUsername'), (string)Yii::$app->settings->get('mailerPassword'));
        try {
            $auswahl = $imap->befehl('SELECT INBOX');
            $gueltig = preg_match('/UIDVALIDITY (\d+)/', $auswahl, $m) ? $m[1] : '0';
            $erledigt = json_decode((string)$settings->get('unzustellbarErledigt', '{}'), true) ?: [];
            if (($erledigt['v'] ?? null) !== $gueltig) {
                $erledigt = ['v' => $gueltig, 'uids' => [], 'mails' => []];
            }
            $seit = date('d-M-Y', strtotime("-$tage days"));
            foreach ($imap->suche("SINCE $seit FROM \"mailer-daemon\"") as $uid) {
                if (in_array($uid, $erledigt['uids'], true)) {
                    continue;
                }
                try {
                    if ($nurMarkieren) {
                        $erledigt['uids'][] = $uid;
                        $log[] = "UID $uid: als erledigt markiert, ohne Hinweis";
                        continue;
                    }
                    [$zeile, $mailId, $schluessel] = self::verarbeiten($imap->hole($uid), $erledigt, $probelauf);
                    if ($schluessel) {
                        $erledigt['anm'][$schluessel] = date('Y-m-d'); // auch im Probelauf: zeigt, was doppelt wäre
                    }
                    $log[] = "UID $uid: $zeile";
                } catch (\Throwable $e) {
                    $log[] = "UID $uid: Fehler " . $e->getMessage();
                    Yii::error("Kurse unzustellbar UID $uid: " . $e->getMessage(), 'kurse');
                    continue; // beim nächsten Lauf erneut versuchen
                }
                if (!$probelauf) {
                    $erledigt['uids'][] = $uid;
                    if ($mailId) {
                        $erledigt['mails'][] = $mailId;
                        try {
                            $imap->befehl("UID STORE $uid +X-GM-LABELS (" . self::LABEL . ')');
                        } catch (\Throwable $e) {
                        }
                    }
                    $settings->set('unzustellbarErledigt', json_encode($erledigt)); // sofort: nach einem Abbruch kein zweiter Hinweis
                }
            }
            if (!$probelauf) {
                $erledigt['uids'] = array_slice($erledigt['uids'], -500);
                $erledigt['mails'] = array_slice($erledigt['mails'] ?? [], -500);
                $grenze = date('Y-m-d', strtotime('-' . self::SPERRE_TAGE . ' days'));
                $erledigt['anm'] = array_filter($erledigt['anm'] ?? [], fn($tag) => $tag > $grenze);
                $settings->set('unzustellbarErledigt', json_encode($erledigt));
            }
        } finally {
            $imap->logout();
        }
        return $log;
    }

    /**
     * Eine Fehlermeldung auswerten.
     * @param array $erledigt bisheriger Stand: mails = Message-IDs mit Hinweis, anm = „Anmeldung|Adresse“ => Tag des Hinweises
     * @return array{0: string, 1: ?string, 2: ?string} Protokollzeile, Message-ID der Originalmail, Schlüssel Anmeldung|Adresse
     */
    public static function verarbeiten(string $roh, array $erledigt, bool $probelauf = false): array
    {
        $roh = str_replace("\r\n", "\n", $roh);
        $wert = fn(string $name, string $text) => preg_match('/^' . preg_quote($name, '/') . ':[ \t]*(.*(?:\n[ \t]+.*)*)/mi', $text, $m)
            ? trim(preg_replace('/\n[ \t]+/', ' ', $m[1])) : '';
        $aktion = strtolower($wert('Action', $roh));
        if ($aktion !== 'failed') {
            return ["keine endgültige Fehlermeldung ($aktion) – übersprungen", null, null];
        }
        $p = stripos($roh, 'text/rfc822-headers');
        if ($p === false && ($p = stripos($roh, 'message/rfc822')) === false) {
            return ['ohne Kopfzeilen der Originalmail – übersprungen', null, null];
        }
        $orig = substr($roh, $p);
        $orig = substr($orig, strpos($orig, "\n\n") ?: 0);
        $dekodiert = fn(string $v) => ($d = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')) !== false ? $d : $v;

        $empfaenger = strtolower(trim(preg_replace('/^rfc822;\s*/i', '', $wert('Final-Recipient', $roh)), " <>"));
        if ($empfaenger === '' && preg_match('/[^\s<>,"]+@[^\s<>,"]+/', $wert('To', $orig), $m)) {
            $empfaenger = strtolower($m[0]);
        }
        $antwort = preg_match('/[^\s<>,"]+@[^\s<>,"]+/', $wert('Reply-To', $orig), $m) ? strtolower($m[0]) : '';
        $betreff = $dekodiert($wert('Subject', $orig));
        $mailId = trim($wert('Message-ID', $orig), '<> ') ?: sha1($empfaenger . $betreff . $wert('Date', $orig));
        $kennung = $wert(self::KOPF, $orig);

        if (in_array($mailId, $erledigt['mails'] ?? [], true)) {
            return ['zu dieser Mail ging schon ein Hinweis – übersprungen', null, null];
        }
        $a = self::anmeldung($kennung, $empfaenger, $antwort, $betreff);
        if (!$a) {
            return ["keine Kursmail (an $empfaenger) – übersprungen", null, null];
        }
        $kurs = $a->kurs;
        $schluessel = $a->id . '|' . $empfaenger;
        if (isset($erledigt['anm'][$schluessel])) {
            if (!$probelauf) { // keine zweite Mail, aber der Vermerk in der Teilnehmerliste muss stimmen
                $a->updateAttributes(['unzustellbar_am' => date('Y-m-d H:i:s'),
                    'unzustellbar_grund' => mb_substr(self::grund($wert('Status', $roh), $wert('Diagnostic-Code', $roh)), 0, 255)]);
            }
            return ["Anmeldung {$a->id} ($empfaenger): Kursleitung wurde am {$erledigt['anm'][$schluessel]} schon informiert – übersprungen", $mailId, null];
        }
        $grund = self::grund($wert('Status', $roh), $wert('Diagnostic-Code', $roh));
        $an = $kurs->kontakt_email;
        if ($probelauf) {
            return ["würde Kursleitung $an informieren: „{$betreff}“ an $empfaenger nicht zugestellt (Anmeldung {$a->id}, Kurs {$kurs->id}; $grund)", null, $schluessel];
        }
        $ok = self::hinweis($a, $empfaenger, $betreff, $grund, $wert('Diagnostic-Code', $roh));
        if (!$ok) {
            throw new \RuntimeException("Hinweis an $an nicht versendet");
        }
        // Vermerk an der Anmeldung (Teilnehmerliste/Bearbeiten); weg, sobald die Adresse geändert oder eine Mail erneut gesendet wurde
        $a->updateAttributes(['unzustellbar_am' => date('Y-m-d H:i:s'), 'unzustellbar_grund' => mb_substr($grund, 0, 255)]);
        return ["Kursleitung $an informiert (Anmeldung {$a->id}, Kurs {$kurs->id}, an $empfaenger)", $mailId, $schluessel];
    }

    /** Anmeldung zur Originalmail: über die eigene Kopfzeile, sonst Empfänger + Antwortadresse (= Kontakt-E-Mail des Kurses) */
    private static function anmeldung(string $kennung, string $empfaenger, string $antwort, string $betreff): ?Anmeldung
    {
        if ($empfaenger === '') {
            return null;
        }
        if (preg_match('/^(\d+)$/', trim($kennung), $m)) {
            $a = Anmeldung::findOne((int)$m[1]);
            // Nur wenn die Adresse noch dieselbe ist (sonst wurde sie schon korrigiert)
            return $a && $a->kurs && strtolower((string)$a->email) === $empfaenger ? $a : null;
        }
        if ($antwort === '') {
            return null;
        }
        $kandidaten = Anmeldung::find()->joinWith('kurs k')
            ->where(['LOWER(kurs_anmeldung.email)' => $empfaenger, 'LOWER(k.kontakt_email)' => $antwort])
            ->orderBy(['kurs_anmeldung.id' => SORT_DESC])->all();
        foreach ($kandidaten as $a) {
            if ($a->kurs->titel !== '' && mb_stripos($betreff, $a->kurs->titel) !== false) {
                return $a;
            }
        }
        return $kandidaten[0] ?? null;
    }

    /** Verständlicher Grund aus Status-Code und Server-Antwort */
    public static function grund(string $status, string $diagnose): string
    {
        $d = strtolower($diagnose);
        return match (true) {
            str_contains($d, 'out of storage') || str_contains($d, 'quota') || str_contains($d, 'mailbox full') || str_starts_with($status, '4.2.2') || str_starts_with($status, '5.2.2')
                => 'Das Postfach ist voll.',
            // vor „dns“: Sperrlisten heißen „DNSBL“, die Adresse ist dann in Ordnung
            str_contains($d, 'spam') || str_contains($d, 'blocked') || str_contains($d, 'dnsbl') || str_contains($d, 'policy') || str_starts_with($status, '5.7.')
                => 'Der Mailanbieter der Familie hat die Mail abgelehnt.',
            str_contains($d, 'dns') || str_contains($d, 'nxdomain') || str_starts_with($status, '5.1.2') || str_starts_with($status, '5.4.')
                => 'Den Teil der Adresse nach dem @ gibt es nicht – vermutlich ein Tippfehler (z. B. „google-mail.com“ statt „googlemail.com“).',
            str_contains($d, 'mailbox unavailable') || str_contains($d, 'user unknown') || str_contains($d, 'does not exist') || str_contains($d, 'no such user') || str_starts_with($status, '5.1.1')
                => 'Diese Adresse gibt es nicht (mehr) – vermutlich ein Tippfehler oder ein aufgegebenes Postfach.',
            default => 'Der Mailanbieter der Familie hat die Mail nicht angenommen.',
        };
    }

    /** Hinweis-Mail an die Kontakt-E-Mail des Kurses */
    private static function hinweis(Anmeldung $a, string $empfaenger, string $betreff, string $grund, string $diagnose): bool
    {
        $kurs = $a->kurs;
        $alt = [Yii::$app->language, Yii::$app->formatter->locale];
        Yii::$app->language = 'de';
        Yii::$app->formatter->locale = 'de-DE';
        try {
            // Direkt zur Anmeldung: dort Adresse korrigieren und die Mail mit einem Klick erneut schicken
            $link = $kurs->createUrl('/kurse/anmeldung/bearbeiten', ['id' => $a->id], true);
            $text = "Hallo,\n\n"
                . "eine Mail aus dem Kurs „{$kurs->titel}“ konnte nicht zugestellt werden.\n\n"
                . "Anmeldung: {$a->getNummer()} {$a->getKindName()}"
                . ($a->eltern_name ? " (Eltern: {$a->eltern_name})" : '') . "\n"
                . "Adresse: $empfaenger\n"
                . "Betreff der Mail: $betreff\n"
                . "Grund: $grund\n\n"
                . "Die Familie hat diese Information also nicht erhalten. Bitte meldet euch auf anderem Weg"
                . ($a->telefon ? " (Telefon: {$a->telefon})" : '')
                . (str_contains($grund, 'voll')
                    ? ". Die Adresse selbst stimmt, die Familie muss nur Platz in ihrem Postfach schaffen. Danach – oder mit einer anderen Adresse – könnt ihr die Mail über diesen Link erneut schicken:\n"
                    : " und fragt nach der richtigen E-Mail-Adresse. Über diesen Link korrigiert ihr sie und schickt die Mail gleich erneut:\n")
                . "$link\n\n"
                . "Technische Meldung des Mailservers: " . mb_strimwidth($diagnose, 0, 300, '…') . "\n\n"
                . "Diese Nachricht wurde automatisch von der Uffni.App verschickt.";
            $mailer = Yii::$app->mailer;
            $html = nl2br(\yii\helpers\Html::encode($text), false);
            $html = preg_replace('#https?://[^\s<]+#', '<a href="$0">$0</a>', $html);
            $html = $mailer->render('@humhub/views/mail/TextOnly', ['message' => $html], $mailer->htmlLayout);
            $mail = $mailer->compose()
                ->setFrom([Yii::$app->settings->get('mailerSystemEmailAddress') => 'Uffni.App'])
                ->setTo($kurs->kontakt_email)
                ->setSubject("Mail nicht zugestellt: {$a->getKindName()} – {$kurs->titel}");
            $mail->getSymfonyEmail()->text($text)->html($html);
            $mail->getSymfonyEmail()->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
            return $mail->send();
        } finally {
            [Yii::$app->language, Yii::$app->formatter->locale] = $alt;
        }
    }
}
