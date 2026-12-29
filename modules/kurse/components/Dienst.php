<?php

namespace humhub\modules\kurse\components;

use humhub\helpers\Html;
use humhub\modules\kurse\models\Anmeldung;
use humhub\modules\kurse\models\Kurs;
use humhub\widgets\mails\MailButton;
use Yii;

/**
 * Platzvergabe und Mails des Kursmoduls.
 *
 * Plätze werden nach Eingang der E-Mail-Bestätigung vergeben (nicht nach Absenden des Formulars), damit eine
 * vertippte Adresse keinen Platz blockiert. Platzvergabe und Nachrücken sperren die Kurszeile (SELECT … FOR UPDATE),
 * damit bei gleichzeitigen Bestätigungen nie mehr Plätze vergeben werden als vorhanden.
 */
class Dienst
{
    /** Neue Anmeldung aus dem Formular: speichern und Bestätigungsmail schicken */
    public static function anmelden(Anmeldung $a): bool
    {
        $a->status = Anmeldung::STATUS_UNBESTAETIGT;
        if (!Yii::$app->user->isGuest) {
            $a->user_id = Yii::$app->user->id;
        }
        if (!$a->save()) {
            return false;
        }
        if (!self::mailBestaetigen($a)) {
            throw new \RuntimeException("Bestätigungsmail zu Anmeldung {$a->id} nicht versendet"); // formularAnmelden räumt auf und sagt es den Eltern
        }
        return true;
    }

    /** Höchstens so viele Anmeldungen je Anschluss (IP-Adresse, bei IPv6 das /64-Netz) und Stunde */
    public const MAX_PRO_STUNDE = 10;
    /** Höchstens so viele Anmeldungen je E-Mail-Adresse und Tag (jede löst eine Mail an diese Adresse aus) */
    public const MAX_PRO_ADRESSE = 4;
    /** Höchstens so viele Anmeldungen insgesamt je Stunde – darüber ist es kein normaler Betrieb mehr */
    public const MAX_GESAMT_STUNDE = 60;

    /** Anschluss für die Zählung: IPv4-Adresse bzw. bei IPv6 das /64-Netz (ein Anschluss hat dort beliebig viele Adressen) */
    private static function anschluss(): string
    {
        // Konsole (Selbsttest) hat keine IP-Adresse
        $ip = Yii::$app->request instanceof \yii\web\Request ? (string)Yii::$app->request->userIP : 'konsole';
        if (str_contains($ip, ':') && ($bin = @inet_pton($ip)) !== false) {
            return bin2hex(substr($bin, 0, 8)) . '::/64';
        }
        return $ip;
    }

    /** Zähler im Cache um eins erhöhen; false, wenn die Grenze schon erreicht war (dann wird nicht gezählt) */
    private static function zaehlen(string $key, int $max, int $sekunden): bool
    {
        $n = (int)Yii::$app->cache->get($key);
        if ($n >= $max) {
            return false;
        }
        Yii::$app->cache->set($key, $n + 1, $sekunden);
        return true;
    }

    /** Gleiches Kind im selben Kurs (nicht abgemeldet), neueste zuerst */
    private static function gleichesKind(Anmeldung $a): array
    {
        return Anmeldung::find()->where(['kurs_id' => $a->kurs_id, 'kind_geburtsdatum' => $a->kind_geburtsdatum])
            ->andWhere(['kind_vorname' => $a->kind_vorname, 'kind_nachname' => $a->kind_nachname])
            ->andWhere(['!=', 'status', Anmeldung::STATUS_STORNIERT])->orderBy(['id' => SORT_DESC])->all();
    }

    /**
     * Anmeldeformular der Eltern (Space-Seite und eigene Vereinsseite): Sperren gegen Massenanmeldungen, Prüfung,
     * Doppelt-Prüfung, Speichern und Bestätigungsmail. Bei false stehen die Fehler im Modell oder in $hinweis.
     *
     * Bei true zeigt die Seite immer dasselbe („Wir haben dir eine Mail geschickt“) – auch wenn das Kind schon
     * angemeldet ist. Sonst könnte jeder am Formular ablesen, ob ein bestimmtes Kind im Kurs ist. Was wirklich
     * passiert ist, steht nur in der Mail an die jeweilige Adresse.
     */
    public static function formularAnmelden(Anmeldung $a, ?string &$hinweis = null): bool
    {
        if (!$a->validate()) {
            return false;
        }
        // Erst zählen, dann prüfen: auch Versuche mit schon angemeldeten Kindern zählen mit
        $std = date('YmdH');
        if (!self::zaehlen('kurse-anmeldung-ip-' . md5(self::anschluss()), self::MAX_PRO_STUNDE, 3600)) {
            $hinweis = Yii::t('KurseModule.base', 'Zu viele Anmeldungen in kurzer Zeit. Bitte versuche es später noch einmal.');
            return false;
        }
        if (!self::zaehlen('kurse-anmeldung-adr-' . md5(mb_strtolower((string)$a->email)), self::MAX_PRO_ADRESSE, 86400)) {
            $hinweis = Yii::t('KurseModule.base', 'Für diese E-Mail-Adresse wurden heute schon mehrere Anmeldungen abgeschickt. Bitte schau in dein Postfach (auch im Spam-Ordner) oder melde dich direkt beim Verein: {email}',
                ['email' => $a->kurs->kontakt_email]);
            return false;
        }
        if (!self::zaehlen("kurse-anmeldung-gesamt-$std", self::MAX_GESAMT_STUNDE, 3700)) {
            if (Yii::$app->cache->add("kurse-anmeldung-gesamt-warnung-$std", 1, 3700)) {
                Yii::warning('Kursanmeldung: mehr als ' . self::MAX_GESAMT_STUNDE . ' Anmeldungen in einer Stunde – weitere werden bis zur vollen Stunde abgewiesen', 'kurse');
            }
            $hinweis = Yii::t('KurseModule.base', 'Gerade gehen ungewöhnlich viele Anmeldungen ein. Bitte versuche es in einer Stunde noch einmal oder melde dich direkt beim Verein: {email}',
                ['email' => $a->kurs->kontakt_email]);
            return false;
        }

        $gleicheAdresse = fn(Anmeldung $d) => mb_strtolower((string)$d->email) === mb_strtolower((string)$a->email);
        $vorhanden = self::gleichesKind($a);
        $bestaetigt = array_values(array_filter($vorhanden, fn(Anmeldung $d) => $d->status !== Anmeldung::STATUS_UNBESTAETIGT));
        if ($bestaetigt) {
            // Kind ist schon angemeldet: nichts Neues anlegen. Dieselbe Adresse bekommt ihren Link noch einmal,
            // bei einer anderen Adresse erfährt nur die ursprüngliche davon (höchstens einmal am Tag).
            $d = $bestaetigt[0];
            try {
                if ($gleicheAdresse($d)) {
                    self::mailSchonAngemeldet($d);
                } elseif ($d->email && Yii::$app->cache->add('kurse-doppelt-hinweis-' . $d->id, 1, 86400)) {
                    self::mailWeitererVersuch($d);
                }
            } catch (\Throwable $e) {
                Yii::error($e, 'kurse');
            }
            return true;
        }
        foreach ($vorhanden as $d) {
            // Neuer Versuch mit derselben Adresse (z. B. weil die erste Mail nicht ankam): alten Versuch ersetzen.
            // Unbestätigte Anmeldungen mit ANDERER Adresse bleiben stehen – wer zuerst bestätigt, bekommt den Platz.
            if ($gleicheAdresse($d)) {
                $d->delete();
            }
        }
        try {
            if (self::anmelden($a)) {
                return true;
            }
        } catch (\Throwable $e) {
            // Ohne Bestätigungsmail ist die Anmeldung wertlos: nicht halb gespeichert liegen lassen
            Yii::error($e, 'kurse');
            if (!$a->isNewRecord) {
                $a->delete();
            }
            $a->setIsNewRecord(true);
            $a->id = null;
            $hinweis = Yii::t('KurseModule.base', 'Die Anmeldung konnte gerade nicht gespeichert werden (technischer Fehler). Bitte versuche es in ein paar Minuten noch einmal.');
        }
        return false;
    }

    /** Von Hand eingetragen (Kursverwalter): sofort Platz bzw. Warteliste, Mail nur wenn Adresse vorhanden */
    public static function vonHand(Anmeldung $a, bool $mail): bool
    {
        $a->von_hand = true;
        $a->status = Anmeldung::STATUS_UNBESTAETIGT;
        if (!$a->save()) {
            return false;
        }
        self::einordnen($a, $mail && $a->email, true);
        return true;
    }

    /**
     * E-Mail bestätigt: Platz oder Warteliste. Gibt false zurück, wenn Kurs und Warteliste voll sind
     * (die Anmeldung wird dann storniert).
     */
    public static function bestaetigen(Anmeldung $a): bool
    {
        if ($a->status !== Anmeldung::STATUS_UNBESTAETIGT) {
            return $a->status !== Anmeldung::STATUS_STORNIERT;
        }
        $ok = self::einordnen($a, true, false);
        if ($ok) {
            // Übrige unbestätigte Versuche für dasselbe Kind sind damit erledigt
            foreach (self::gleichesKind($a) as $d) {
                if ($d->id !== $a->id && $d->status === Anmeldung::STATUS_UNBESTAETIGT) {
                    $d->delete();
                }
            }
        }
        return $ok;
    }

    private static function einordnen(Anmeldung $a, bool $mail, bool $trotzdemWarteliste): bool
    {
        $tx = Yii::$app->db->beginTransaction();
        try {
            $kurs = self::sperren($a->kurs_id);
            // Erst jetzt gilt der Stand: Bestätigungslink doppelt angetippt (Mailprogramm und Browser gleichzeitig)?
            $da = $a->refresh();
            if (!$da || $a->status !== Anmeldung::STATUS_UNBESTAETIGT) {
                $tx->rollBack();
                return $da && $a->status !== Anmeldung::STATUS_STORNIERT;
            }
            if (!$trotzdemWarteliste) {
                foreach (self::gleichesKind($a) as $d) {
                    if ($d->id !== $a->id && $d->status !== Anmeldung::STATUS_UNBESTAETIGT) {
                        // Für dieses Kind wurde inzwischen eine andere Anmeldung bestätigt: diese hier zählt nicht
                        $a->status = Anmeldung::STATUS_STORNIERT;
                        $a->storniert_am = date('Y-m-d H:i:s');
                        $a->storniert_von = 'doppelt';
                        $a->save(false);
                        $tx->commit();
                        return false;
                    }
                }
            }
            $a->bestaetigt_am = date('Y-m-d H:i:s');
            // Von Hand darf die Kursleitung auch schon im Entwurf Plätze vergeben
            $vergibt = $kurs->status === Kurs::STATUS_OFFEN || ($trotzdemWarteliste && $kurs->status === Kurs::STATUS_ENTWURF);
            if ($vergibt && $kurs->freiePlaetze() > 0
                && !Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => Anmeldung::STATUS_WARTELISTE])->exists()) {
                self::platzSetzen($a, $kurs);
            } elseif ($kurs->status !== Kurs::STATUS_ABGESAGT && ($trotzdemWarteliste || $kurs->wartelisteFrei())) {
                $a->status = Anmeldung::STATUS_WARTELISTE;
            } else {
                $a->status = Anmeldung::STATUS_STORNIERT;
                $a->storniert_am = date('Y-m-d H:i:s');
                $a->storniert_von = 'voll';
            }
            $a->save(false);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        if ($mail) {
            if ($a->status === Anmeldung::STATUS_PLATZ) {
                self::mailZusage($a, false);
            } elseif ($a->status === Anmeldung::STATUS_WARTELISTE) {
                self::mailWarteliste($a);
            } else {
                self::mailVoll($a);
            }
        }
        return $a->status !== Anmeldung::STATUS_STORNIERT;
    }

    private static function sperren(int $kursId): Kurs
    {
        Yii::$app->db->createCommand('SELECT id FROM kurs WHERE id = :id FOR UPDATE', [':id' => $kursId])->execute();
        return Kurs::findOne($kursId);
    }

    private static function platzSetzen(Anmeldung $a, Kurs $kurs): void
    {
        $a->status = Anmeldung::STATUS_PLATZ;
        $a->platz_am = date('Y-m-d H:i:s');
        $a->warteliste_ab = null;
        if ($a->betrag === null && $kurs->hatPreis()) {
            $a->betrag = $kurs->preisFuer((bool)$a->mitglied);
        }
    }

    /** Kursverwalter gibt jemandem von der Warteliste (oder Unbestätigten) direkt einen Platz – auch über die Platzzahl hinaus */
    public static function platzGeben(Anmeldung $a, bool $mail = true): bool
    {
        $gesetzt = Yii::$app->db->transaction(function () use ($a) {
            $kurs = self::sperren($a->kurs_id);
            if (!$a->refresh() || (int)$a->kurs_id !== (int)$kurs->id || !in_array($a->status, [Anmeldung::STATUS_WARTELISTE, Anmeldung::STATUS_UNBESTAETIGT, Anmeldung::STATUS_STORNIERT], true)) {
                return false; // inzwischen nachgerückt oder gelöscht: nicht noch einmal zusagen
            }
            $a->bestaetigt_am = $a->bestaetigt_am ?: date('Y-m-d H:i:s');
            $a->storniert_am = null;
            $a->storniert_von = null;
            self::platzSetzen($a, $kurs);
            $a->save(false);
            return true;
        });
        return $gesetzt && $mail && $a->email && self::mailZusage($a, true);
    }

    /** Abmelden (durch Eltern oder Verein); frei gewordener Platz geht an die Warteliste */
    public static function stornieren(Anmeldung $a, string $von, bool $mail = true): void
    {
        $vorher = Yii::$app->db->transaction(function () use ($a, $von) {
            self::sperren($a->kurs_id);
            if (!$a->refresh() || $a->status === Anmeldung::STATUS_STORNIERT) {
                return null;
            }
            $vorher = $a->status;
            $a->status = Anmeldung::STATUS_STORNIERT;
            $a->storniert_am = date('Y-m-d H:i:s');
            $a->storniert_von = $von;
            $a->save(false);
            return $vorher;
        });
        if ($vorher === null) {
            return;
        }
        $hatteplatz = $vorher === Anmeldung::STATUS_PLATZ;
        if ($mail && $a->email && $a->bestaetigt_am) {
            self::mailAbgemeldet($a, $von);
        }
        if ($hatteplatz) {
            self::nachruecken($a->kurs);
        }
    }

    /**
     * Freie Plätze an die Warteliste vergeben (in Reihenfolge der Bestätigung). Nur vor Kursbeginn und bei offenem Kurs;
     * danach entscheidet der Verein von Hand. @return Anmeldung[] nachgerückt
     */
    public static function nachruecken(Kurs $kurs): array
    {
        if ($kurs->status !== Kurs::STATUS_OFFEN || $kurs->hatBegonnen()) {
            return [];
        }
        $neu = [];
        $tx = Yii::$app->db->beginTransaction();
        try {
            $kurs = self::sperren($kurs->id);
            $frei = $kurs->status === Kurs::STATUS_OFFEN ? $kurs->freiePlaetze() : 0; // inzwischen abgesagt?
            if ($frei > 0) {
                foreach (Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => Anmeldung::STATUS_WARTELISTE])
                             ->orderBy(Anmeldung::wartelisteOrdnung())->limit($frei)->all() as $a) {
                    self::platzSetzen($a, $kurs);
                    $a->save(false);
                    $neu[] = $a;
                }
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        foreach ($neu as $a) {
            if ($a->email) {
                self::mailZusage($a, true);
            }
        }
        return $neu;
    }

    /**
     * Kurse, in die Teilnehmer dieses Kurses verschoben werden können: derselbe Verein, nicht abgesagt, nicht vorbei
     * @return array<int,Kurs> nach Beginn
     */
    public static function verschiebeZiele(Kurs $kurs): array
    {
        $ziele = Kurs::find()->where(['verein_id' => $kurs->verein_id, 'status' => [Kurs::STATUS_OFFEN, Kurs::STATUS_ENTWURF]])
            ->andWhere(['!=', 'id', $kurs->id])->orderBy(['beginn' => SORT_ASC, 'id' => SORT_ASC])->all();
        return \yii\helpers\ArrayHelper::index(array_filter($ziele, fn(Kurs $k) => !$k->istVorbei()), 'id');
    }

    /** Ist das Kind im Zielkurs schon angemeldet (Platz oder Warteliste)? Dann würde es dort doppelt geführt. */
    public static function schonImKurs(Anmeldung $a, Kurs $ziel): bool
    {
        return Anmeldung::find()->where(['kurs_id' => $ziel->id, 'kind_geburtsdatum' => $a->kind_geburtsdatum,
            'kind_vorname' => $a->kind_vorname, 'kind_nachname' => $a->kind_nachname,
            'status' => [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE]])->andWhere(['!=', 'id', $a->id])->exists();
    }

    /**
     * Kinder in andere Kurse desselben Vereins verschieben, ganz oder gar nicht. Die Kursleitung bestimmt je Kind Platz oder
     * Warteliste (Platz auch über die Platzzahl hinaus, wie platzGeben); wer auf die Warteliste kommt, steht dort hinter allen
     * bisherigen, untereinander in der Reihenfolge von $plan. Danach rückt im bisherigen Kurs die Warteliste nach.
     *
     * @param array<int,array{0:int,1:string}> $plan Anmeldung => [Zielkurs, 'platz'|'warteliste']
     * @param array<int,int> $frei Zielkurs => freie Plätze, die der Kursleitung angezeigt wurden
     * @return array{verschoben:int,mails:int,nachgerueckt:int,ohneMail:string[],klaeren:string[]}
     * @throws \DomainException mit Meldung für die Kursleitung, wenn sich der Stand inzwischen geändert hat (nichts verschoben)
     */
    public static function verschieben(Kurs $von, array $plan, array $frei, string $nachricht = ''): array
    {
        ignore_user_abort(true);
        if (PHP_SAPI !== 'cli') {
            set_time_limit(300);
        }
        $klaeren = [];
        $verschoben = Yii::$app->db->transaction(function () use ($von, $plan, $frei, &$klaeren) {
            // Alle beteiligten Kurse in fester Reihenfolge sperren (sonst könnten sich zwei Verschiebungen gegenseitig blockieren)
            $ids = array_unique(array_merge([(int)$von->id], array_map(fn($p) => (int)$p[0], array_values($plan))));
            sort($ids);
            $kurse = [];
            foreach ($ids as $id) {
                $kurse[$id] = self::sperren($id);
            }
            $alt = $kurse[(int)$von->id];
            $ziele = self::verschiebeZiele($alt);
            $jetzt = time();
            $platz = $ende = [];
            foreach (array_diff($ids, [(int)$von->id]) as $id) {
                if (!isset($ziele[$id])) {
                    throw new \DomainException(Yii::t('KurseModule.base', 'In einen der gewählten Kurse kann nicht verschoben werden.'));
                }
                $platz[$id] = 0;
                $letzter = Anmeldung::find()->where(['kurs_id' => $id, 'status' => Anmeldung::STATUS_WARTELISTE])
                    ->max('COALESCE(warteliste_ab, bestaetigt_am)');
                $ende[$id] = max($jetzt, $letzter ? strtotime($letzter) + 1 : 0);
            }
            $fertig = [];
            foreach ($plan as $aid => [$zielId, $als]) {
                $a = Anmeldung::findOne((int)$aid);
                if (!$a || (int)$a->kurs_id !== (int)$alt->id || $a->anonymisiert_am
                    || !in_array($a->status, [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE], true)) {
                    throw new \DomainException(Yii::t('KurseModule.base', 'Die Teilnehmerliste hat sich inzwischen geändert. Bitte noch einmal auswählen.'));
                }
                $ziel = $ziele[(int)$zielId] ?? throw new \DomainException(Yii::t('KurseModule.base', 'In einen der gewählten Kurse kann nicht verschoben werden.'));
                if (self::schonImKurs($a, $ziel)) {
                    throw new \DomainException(Yii::t('KurseModule.base', '{kind} ist im Kurs „{kurs}“ schon angemeldet.', ['kind' => $a->getKindName(), 'kurs' => $ziel->titel]));
                }
                // Betrag: von Hand geänderte und schon bezahlte Beträge bleiben, sonst gilt der Preis des neuen Kurses
                $altPreis = $alt->hatPreis() ? $alt->preisFuer((bool)$a->mitglied) : null;
                if (!$a->bezahlt_am && ($a->betrag === null || ($altPreis !== null && abs((float)$a->betrag - $altPreis) < 0.005))) {
                    $a->betrag = null;
                }
                $neuPreis = $ziel->hatPreis() ? (float)$ziel->preisFuer((bool)$a->mitglied) : 0.0;
                if ($a->bezahlt_am && abs((float)$a->betrag - $neuPreis) >= 0.005) {
                    $klaeren[] = Yii::t('KurseModule.base', '{kind} (bezahlt {alt}, neuer Kurs {neu})',
                        ['kind' => $a->getKindName(), 'alt' => Kurs::euro($a->betrag ?? 0), 'neu' => Kurs::euro($neuPreis)]);
                }
                $erlaubt = $ziel->hatPreis() ? $ziel->zahlarten() : [];
                if (!isset($erlaubt[$a->zahlart])) {
                    $a->zahlart = array_key_first($erlaubt);
                }
                $a->kurs_id = $ziel->id;
                $a->populateRelation('kurs', $ziel);
                $a->verschoben_am = date('Y-m-d H:i:s', $jetzt);
                $a->verschoben_aus = $alt->id;
                $a->erinnerung_am = null; // an den neuen Termin wieder erinnern
                $a->zahlungserinnerung_am = null; // neue Zahlungsfrist
                if ($als === Anmeldung::STATUS_PLATZ) {
                    self::platzSetzen($a, $ziel);
                    $platz[$ziel->id]++;
                } else {
                    $a->status = Anmeldung::STATUS_WARTELISTE;
                    $a->platz_am = null;
                    $a->warteliste_ab = date('Y-m-d H:i:s', $ende[$ziel->id]++);
                }
                $fertig[] = $a;
            }
            // Inzwischen hat sich jemand angemeldet: nicht unbemerkt überbuchen
            foreach ($platz as $id => $n) {
                $jetztFrei = $ziele[$id]->freiePlaetze();
                if ($n > $jetztFrei && $jetztFrei < (int)($frei[$id] ?? 0)) {
                    throw new \DomainException(Yii::t('KurseModule.base', 'Im Kurs „{kurs}“ sind inzwischen weniger Plätze frei ({n}). Bitte die Einteilung prüfen.', ['kurs' => $ziele[$id]->titel, 'n' => $jetztFrei]));
                }
            }
            foreach ($fertig as $a) {
                $a->save(false);
            }
            return $fertig;
        });
        $mails = 0;
        $ohneMail = [];
        foreach ($verschoben as $a) {
            if (self::mailVerschoben($a, $von->titel, $nachricht)) {
                $mails++;
            } else {
                $ohneMail[] = $a->getKindName() . ($a->telefon ? " ({$a->telefon})" : '');
            }
        }
        return ['verschoben' => count($verschoben), 'mails' => $mails, 'nachgerueckt' => count(self::nachruecken($von)),
            'ohneMail' => $ohneMail, 'klaeren' => $klaeren];
    }

    /**
     * Kurs absagen: alle mit Platz oder auf der Warteliste werden informiert. Wiederholbar – bricht der Versand ab,
     * informiert ein zweiter Aufruf nur die Übrigen.
     * @param string[] $ohneMail Namen der Kinder, deren Eltern nicht per Mail erreicht wurden
     */
    public static function absagen(Kurs $kurs, string $grund, array &$ohneMail = []): int
    {
        ignore_user_abort(true);
        if (PHP_SAPI !== 'cli') {
            set_time_limit(300);
        }
        if ($kurs->status !== Kurs::STATUS_ABGESAGT) {
            $kurs->status = Kurs::STATUS_ABGESAGT;
            $kurs->absage_grund = $grund !== '' ? $grund : null;
            $kurs->save(false);
        }
        $n = 0;
        foreach (Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE, Anmeldung::STATUS_UNBESTAETIGT]])->all() as $a) {
            $warBestaetigt = $a->status !== Anmeldung::STATUS_UNBESTAETIGT;
            $a->status = Anmeldung::STATUS_STORNIERT;
            $a->storniert_am = date('Y-m-d H:i:s');
            $a->storniert_von = 'absage';
            $a->save(false);
            if (!$warBestaetigt) {
                continue;
            }
            if ($a->email && self::mailAbsage($a, $grund)) {
                $n++;
            } else {
                $ohneMail[] = $a->getKindName() . ($a->telefon ? " ({$a->telefon})" : '');
            }
        }
        return $n;
    }

    // ---------------------------------------------------------------- Mails
    //
    // Alle Mails an Eltern entstehen in deren Sprache (Anmeldung::inSprache, gespeichert beim Anmelden; sonst Deutsch) –
    // auch aus der Konsole (Cron). Von Menschen geschriebene Inhalte (Kursname, Absagegrund, Rundmail) bleiben wie geschrieben.

    private static function kursBlock(Kurs $k): string
    {
        $zeilen = [
            Yii::t('KurseModule.base', 'Kurs: {titel}', ['titel' => $k->titel . ($k->niveau ? ' (' . $k->niveau . ')' : '')]),
            Yii::t('KurseModule.base', 'Verein: {verein}', ['verein' => $k->verein->name]),
            Yii::t('KurseModule.base', 'Termine: {termine}', ['termine' => $k->getTermineText()]),
        ];
        if ($k->termine_hinweis) {
            $zeilen[] = '          ' . $k->termine_hinweis;
        }
        $zeilen[] = Yii::t('KurseModule.base', 'Ort: {ort}', ['ort' => $k->ort]);
        return implode("\n", $zeilen);
    }

    private static function zahlungBlock(Anmeldung $a): string
    {
        $k = $a->kurs;
        if (!$k->hatPreis() || $a->betrag === null || (float)$a->betrag <= 0) {
            return '';
        }
        $betrag = Kurs::euro($a->betrag);
        if ($a->bezahlt_am) {
            return Yii::t('KurseModule.base', 'Kursgebühr: {betrag} – bereits bezahlt, danke!', ['betrag' => $betrag]);
        }
        if ($a->zahlart === Anmeldung::ZAHLART_UEBERWEISUNG) {
            $frist = $a->zahlungsfrist();
            return ($frist ? Yii::t('KurseModule.base', 'Bitte überweise die Kursgebühr bis {datum}:', ['datum' => Kurs::datum($frist)])
                    : Yii::t('KurseModule.base', 'Bitte überweise die Kursgebühr vor dem ersten Kurstag:')) . "\n"
                . Yii::t('KurseModule.base', 'Betrag: {betrag}', ['betrag' => $betrag]) . "\n"
                . Yii::t('KurseModule.base', 'Empfänger: {kontoinhaber}', ['kontoinhaber' => $k->kontoinhaber]) . "\n"
                . 'IBAN: ' . trim(chunk_split((string)$k->iban, 4, ' ')) . "\n"
                . Yii::t('KurseModule.base', 'Verwendungszweck: {zweck}', ['zweck' => $a->getVerwendungszweck()]);
        }
        return Yii::t('KurseModule.base', 'Bitte bring die Kursgebühr von {betrag} am ersten Kurstag bar mit (am besten passend).', ['betrag' => $betrag]);
    }

    private static function anrede(Anmeldung $a): string
    {
        return Yii::t('KurseModule.base', 'Hallo {name},', ['name' => $a->eltern_name]);
    }

    private static function gruss(Anmeldung $a): string
    {
        return Yii::t('KurseModule.base', 'Viele Grüße') . "\n" . $a->kurs->verein->name;
    }

    private static function fuss(Anmeldung $a): string
    {
        return Yii::t('KurseModule.base', 'Deine Anmeldung ansehen oder abmelden:') . "\n" . $a->getStatusUrl()
            . "\n\n" . Yii::t('KurseModule.base', 'Fragen? Antworte einfach auf diese Mail, sie geht an {email}.', ['email' => $a->kurs->kontakt_email])
            . "\n\n" . self::gruss($a);
    }

    public static function mailBestaetigen(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $link = $a->kurs->elternUrl('bestaetigen', ['t' => $a->token], true);
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', 'du hast {kind} für folgenden Kurs angemeldet:', ['kind' => $a->getKindName()]) . "\n\n" . self::kursBlock($a->kurs) . "\n\n"
                . Yii::t('KurseModule.base', 'Bitte bestätige die Anmeldung über diesen Link. Erst dann wird ein Platz (oder ein Platz auf der Warteliste) vergeben – in der Reihenfolge der Bestätigungen.')
                . "\n\n" . $link . "\n\n"
                . Yii::t('KurseModule.base', 'Der Link gilt {stunden} Stunden. Wenn du das nicht warst, kannst du diese Mail einfach ignorieren.',
                    ['stunden' => Yii::$app->getModule('kurse')->unbestaetigtStunden]) . "\n\n"
                . self::gruss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Bitte bestätige die Anmeldung: {kurs}', ['kurs' => $a->kurs->titel]), $text,
                [$link, Yii::t('KurseModule.base', 'Anmeldung bestätigen')]);
        });
    }

    /** Erneute Anmeldung mit derselben Adresse, obwohl das Kind schon angemeldet ist: Link noch einmal schicken */
    public static function mailSchonAngemeldet(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', '{kind} ist für diesen Kurs bereits angemeldet ({status}):', ['kind' => $a->getKindName(), 'status' => $a->getStatusText()])
                . "\n\n" . self::kursBlock($a->kurs) . "\n\n"
                . Yii::t('KurseModule.base', 'Du musst nichts weiter tun – eine zweite Anmeldung haben wir nicht angelegt.') . "\n\n" . self::fuss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Schon angemeldet: {kurs}', ['kurs' => $a->kurs->titel]), $text);
        });
    }

    /** Jemand hat dasselbe Kind mit einer anderen E-Mail-Adresse angemeldet: nur die ursprüngliche Adresse erfährt davon */
    public static function mailWeitererVersuch(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', 'für {kind} wurde gerade noch einmal eine Anmeldung zu diesem Kurs abgeschickt, mit einer anderen E-Mail-Adresse:',
                    ['kind' => $a->getKindName()]) . "\n\n"
                . self::kursBlock($a->kurs) . "\n\n"
                . Yii::t('KurseModule.base', 'Deine Anmeldung besteht unverändert ({status}), eine zweite haben wir nicht angelegt. War das zum Beispiel der andere Elternteil, ist nichts weiter zu tun. Kommt dir das merkwürdig vor, antworte bitte auf diese Mail.',
                    ['status' => $a->getStatusText()])
                . "\n\n" . self::fuss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Weitere Anmeldung für {vorname}: {kurs}', ['vorname' => $a->kind_vorname, 'kurs' => $a->kurs->titel]), $text);
        });
    }

    public static function mailZusage(Anmeldung $a, bool $nachgerueckt): bool
    {
        return $a->inSprache(function () use ($a, $nachgerueckt) {
            $text = self::anrede($a) . "\n\n"
                . ($nachgerueckt
                    ? Yii::t('KurseModule.base', 'gute Nachricht: Es ist ein Platz frei geworden. {kind} ist von der Warteliste nachgerückt und hat jetzt einen festen Platz im Kurs.', ['kind' => $a->getKindName()])
                    : Yii::t('KurseModule.base', 'die Anmeldung ist bestätigt: {kind} hat einen Platz im Kurs.', ['kind' => $a->getKindName()])) . "\n\n"
                . self::kursBlock($a->kurs) . "\n\n"
                . Yii::t('KurseModule.base', 'Anmeldenummer: {nummer}', ['nummer' => $a->getNummer()]) . "\n";
            if ($z = self::zahlungBlock($a)) {
                $text .= "\n" . $z . "\n";
            }
            if (!$a->kurs->hatBegonnen() && $a->kurs->erinnerung_tage) {
                $text .= "\n" . Yii::t('KurseModule.base', 'Kurz vor dem Start erinnern wir dich noch einmal per Mail.') . "\n";
            }
            $text .= "\n" . Yii::t('KurseModule.base', 'Falls ihr doch nicht teilnehmen könnt, melde dich bitte ab – dann rückt das nächste Kind nach.') . "\n\n" . self::fuss($a);
            $betreff = $nachgerueckt ? Yii::t('KurseModule.base', 'Nachgerückt: {kurs}', ['kurs' => $a->kurs->titel])
                : Yii::t('KurseModule.base', 'Platz bestätigt: {kurs}', ['kurs' => $a->kurs->titel]);
            return self::senden($a, $betreff, $text, [$a->getStatusUrl(), Yii::t('KurseModule.base', 'Anmeldung ansehen')]);
        });
    }

    public static function mailWarteliste(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', 'danke für die Bestätigung. Der Kurs ist leider schon voll – {kind} steht auf der Warteliste (Platz {position}).',
                    ['kind' => $a->getKindName(), 'position' => $a->getWartelistenPosition()]) . "\n\n"
                . self::kursBlock($a->kurs) . "\n\n"
                . Yii::t('KurseModule.base', 'Wird ein Platz frei, rückt das nächste Kind automatisch nach und bekommt eine Mail. Du musst nichts weiter tun.') . "\n\n"
                . self::fuss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Warteliste: {kurs}', ['kurs' => $a->kurs->titel]), $text, [$a->getStatusUrl(), Yii::t('KurseModule.base', 'Anmeldung ansehen')]);
        });
    }

    /** Verein hat das Kind in einen anderen Kurs verschoben (mit Platz oder auf die Warteliste) */
    public static function mailVerschoben(Anmeldung $a, string $bisher, string $nachricht = ''): bool
    {
        return $a->inSprache(function () use ($a, $bisher, $nachricht) {
            $k = $a->kurs;
            $platz = $a->status === Anmeldung::STATUS_PLATZ;
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', '{kind} wurde vom Verein in einen anderen Kurs verschoben.', ['kind' => $a->getKindName()]) . "\n\n"
                . ($nachricht !== '' ? $nachricht . "\n\n" : '')
                . Yii::t('KurseModule.base', 'Bisher: {kurs}', ['kurs' => $bisher]) . "\n\n"
                . Yii::t('KurseModule.base', 'Ab jetzt gilt:') . "\n" . self::kursBlock($k) . "\n\n"
                . ($platz ? Yii::t('KurseModule.base', '{kind} hat im neuen Kurs einen festen Platz.', ['kind' => $a->getKindName()])
                    : Yii::t('KurseModule.base', 'Im neuen Kurs steht {kind} auf der Warteliste (Platz {position}).', ['kind' => $a->getKindName(), 'position' => $a->getWartelistenPosition()])
                        . ' ' . Yii::t('KurseModule.base', 'Wird ein Platz frei, rückt das nächste Kind automatisch nach und bekommt eine Mail. Du musst nichts weiter tun.')) . "\n\n"
                . Yii::t('KurseModule.base', 'Neue Anmeldenummer: {nummer}', ['nummer' => $a->getNummer()]) . "\n";
            $neuPreis = $k->hatPreis() ? (float)$k->preisFuer((bool)$a->mitglied) : 0.0;
            if ($a->bezahlt_am && (!$platz || abs((float)$a->betrag - $neuPreis) >= 0.005)) {
                $text .= "\n" . Yii::t('KurseModule.base', 'Wegen der bereits bezahlten Kursgebühr melden wir uns bei dir.') . "\n";
            } elseif ($platz && ($z = self::zahlungBlock($a))) {
                $text .= "\n" . $z . "\n";
            }
            $text .= "\n" . Yii::t('KurseModule.base', 'Falls ihr doch nicht teilnehmen könnt, melde dich bitte ab – dann rückt das nächste Kind nach.') . "\n\n" . self::fuss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Neuer Kurs für {vorname}: {kurs}', ['vorname' => $a->kind_vorname, 'kurs' => $k->titel]), $text,
                [$a->getStatusUrl(), Yii::t('KurseModule.base', 'Anmeldung ansehen')]);
        });
    }

    public static function mailVoll(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', 'danke für die Bestätigung. Leider sind der Kurs „{kurs}“ und die Warteliste inzwischen voll, deshalb konnten wir {kind} nicht mehr aufnehmen.',
                    ['kurs' => $a->kurs->titel, 'kind' => $a->getKindName()]) . "\n\n"
                . Yii::t('KurseModule.base', 'Bei Fragen antworte einfach auf diese Mail.') . "\n\n" . self::gruss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Kurs ausgebucht: {kurs}', ['kurs' => $a->kurs->titel]), $text);
        });
    }

    public static function mailAbgemeldet(Anmeldung $a, string $von): bool
    {
        return $a->inSprache(function () use ($a, $von) {
            $p = ['kind' => $a->getKindName(), 'kurs' => $a->kurs->titel];
            $text = self::anrede($a) . "\n\n"
                . ($von === 'eltern' ? Yii::t('KurseModule.base', 'du hast {kind} vom Kurs „{kurs}“ abgemeldet.', $p)
                    : Yii::t('KurseModule.base', '{kind} wurde vom Verein vom Kurs „{kurs}“ abgemeldet.', $p)) . "\n\n"
                . ($a->bezahlt_am ? Yii::t('KurseModule.base', 'Wegen der bereits bezahlten Kursgebühr melden wir uns bei dir.') . "\n\n" : '')
                . Yii::t('KurseModule.base', 'Bei Fragen antworte einfach auf diese Mail.') . "\n\n" . self::gruss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Abmeldung: {kurs}', ['kurs' => $a->kurs->titel]), $text);
        });
    }

    public static function mailAbsage(Anmeldung $a, string $grund): bool
    {
        return $a->inSprache(function () use ($a, $grund) {
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', 'leider müssen wir den Kurs „{kurs}“ (Beginn {datum}) absagen.', ['kurs' => $a->kurs->titel, 'datum' => $a->kurs->beginn_offen ? (string)$a->kurs->beginn_text : Kurs::datum($a->kurs->beginn)]) . "\n\n"
                . ($grund !== '' ? $grund . "\n\n" : '')
                . ($a->bezahlt_am ? Yii::t('KurseModule.base', 'Die bereits bezahlte Kursgebühr bekommst du zurück – wir melden uns dazu bei dir.') . "\n\n" : '')
                . Yii::t('KurseModule.base', 'Bei Fragen antworte einfach auf diese Mail.') . "\n\n" . self::gruss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Kurs abgesagt: {kurs}', ['kurs' => $a->kurs->titel]), $text);
        });
    }

    public static function mailErinnerung(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $k = $a->kurs;
            $tage = (int)round((strtotime($k->beginn) - strtotime(date('Y-m-d'))) / 86400);
            $p = ['kind' => $a->getKindName(), 'kurs' => $k->titel, 'tage' => $tage];
            if ($tage <= 0) {
                $satz = Yii::t('KurseModule.base', 'kleine Erinnerung: Heute beginnt der Kurs von {kind}.', $p);
                $betreff = Yii::t('KurseModule.base', 'Erinnerung: {kurs} beginnt heute', $p);
            } elseif ($tage === 1) {
                $satz = Yii::t('KurseModule.base', 'kleine Erinnerung: Morgen beginnt der Kurs von {kind}.', $p);
                $betreff = Yii::t('KurseModule.base', 'Erinnerung: {kurs} beginnt morgen', $p);
            } else {
                $satz = Yii::t('KurseModule.base', 'kleine Erinnerung: In {tage} Tagen beginnt der Kurs von {kind}.', $p);
                $betreff = Yii::t('KurseModule.base', 'Erinnerung: {kurs} beginnt in {tage} Tagen', $p);
            }
            $text = self::anrede($a) . "\n\n" . $satz . "\n\n" . self::kursBlock($k) . "\n";
            if ($z = self::zahlungBlock($a)) {
                $text .= "\n" . $z . "\n";
            }
            $text .= "\n" . Yii::t('KurseModule.base', 'Wir freuen uns auf euch! Falls ihr doch nicht kommen könnt, melde dich bitte ab.') . "\n\n" . self::fuss($a);
            return self::senden($a, $betreff, $text, [$a->getStatusUrl(), Yii::t('KurseModule.base', 'Anmeldung ansehen')]);
        });
    }

    public static function mailZahlungserinnerung(Anmeldung $a): bool
    {
        return $a->inSprache(function () use ($a) {
            $text = self::anrede($a) . "\n\n"
                . Yii::t('KurseModule.base', 'für den Kurs von {kind} haben wir noch keine Zahlung verbucht. Falls du schon überwiesen hast, ist alles gut – dann haben sich unsere Nachrichten überschnitten.',
                    ['kind' => $a->getKindName()]) . "\n\n"
                . self::zahlungBlock($a) . "\n\n" . self::fuss($a);
            return self::senden($a, Yii::t('KurseModule.base', 'Zahlungserinnerung: {kurs}', ['kurs' => $a->kurs->titel]), $text, [$a->getStatusUrl(), Yii::t('KurseModule.base', 'Anmeldung ansehen')]);
        });
    }

    /** Rundmail des Kursverwalters (Betreff und Text vom Verein wie geschrieben, Rahmen in der Sprache der Eltern) */
    public static function mailRundmail(Anmeldung $a, string $betreff, string $nachricht, array $anhaenge = []): bool
    {
        return $a->inSprache(function () use ($a, $betreff, $nachricht, $anhaenge) {
            $text = self::anrede($a) . "\n\n" . $nachricht . "\n\n"
                . Yii::t('KurseModule.base', '(Diese Nachricht betrifft den Kurs „{kurs}“ von {kind}.)', ['kurs' => $a->kurs->titel, 'kind' => $a->getKindName()])
                . "\n\n" . self::fuss($a);
            return self::senden($a, $betreff, $text, null, $anhaenge);
        });
    }

    /**
     * Mail im Stil der App (HumHub-Layout, Knopf über designwahl). Absendername: nur der Verein (Adresse der Plattform),
     * Antworten gehen an die Kontakt-E-Mail des Kurses. Wird aus den mail…-Methoden innerhalb von inSprache aufgerufen,
     * damit auch der Mailrahmen (Layout) in der Sprache der Eltern erscheint.
     */
    /**
     * Mails, die ein Kursverwalter zu einer Anmeldung erneut schicken kann – nur solche, die zum aktuellen Stand passen
     * (sonst bekämen Eltern z. B. eine Platzzusage, obwohl ihr Kind auf der Warteliste steht). Der erste Eintrag ist der Vorschlag.
     * @return array<string,string> Variante => Bezeichnung
     */
    public static function mailVarianten(Anmeldung $a): array
    {
        if (!$a->email || $a->anonymisiert_am) {
            return [];
        }
        $k = $a->kurs;
        $v = [];
        switch ($a->status) {
            case Anmeldung::STATUS_UNBESTAETIGT:
                $v['bestaetigen'] = Yii::t('KurseModule.base', 'Bitte um Bestätigung (mit Bestätigungslink)');
                break;
            case Anmeldung::STATUS_PLATZ:
                $v['zusage'] = Yii::t('KurseModule.base', 'Platz bestätigt (mit Zahlungsangaben)');
                $v['nachgerueckt'] = Yii::t('KurseModule.base', 'Von der Warteliste nachgerückt');
                if (!$a->bezahlt_am && $a->betrag !== null && (float)$a->betrag > 0) {
                    $v['zahlung'] = Yii::t('KurseModule.base', 'Zahlungserinnerung');
                }
                if ($k->status === Kurs::STATUS_OFFEN && !$k->beginn_offen && $k->beginn && $k->beginn >= date('Y-m-d')) {
                    $v['erinnerung'] = Yii::t('KurseModule.base', 'Erinnerung an den Kursbeginn');
                }
                break;
            case Anmeldung::STATUS_WARTELISTE:
                $v['warteliste'] = Yii::t('KurseModule.base', 'Warteliste (mit aktuellem Platz in der Reihe)');
                break;
            case Anmeldung::STATUS_STORNIERT:
                if ($a->storniert_von === 'voll') {
                    $v['voll'] = Yii::t('KurseModule.base', 'Kurs und Warteliste voll');
                } elseif ($a->storniert_von === 'absage') {
                    $v['absage'] = Yii::t('KurseModule.base', 'Kurs abgesagt');
                } elseif (in_array($a->storniert_von, ['eltern', 'verein'], true)) {
                    $v['abgemeldet'] = Yii::t('KurseModule.base', 'Abmeldung');
                }
                break;
        }
        return $v;
    }

    /** Eine der Mails aus mailVarianten() noch einmal an die (ggf. korrigierte) Adresse schicken */
    public static function erneutSenden(Anmeldung $a, string $variante): bool
    {
        if (!isset(self::mailVarianten($a)[$variante])) {
            return false;
        }
        if ($variante === 'bestaetigen') {
            // Der Link gilt ab jetzt wieder volle Frist – sonst löscht der Cron die Anmeldung womöglich, bevor die Familie ihn sieht
            $a->updateAttributes(['created_at' => date('Y-m-d H:i:s')]);
        }
        $ok = match ($variante) {
            'bestaetigen' => self::mailBestaetigen($a),
            'zusage' => self::mailZusage($a, false),
            'nachgerueckt' => self::mailZusage($a, true),
            'zahlung' => self::mailZahlungserinnerung($a),
            'erinnerung' => self::mailErinnerung($a),
            'warteliste' => self::mailWarteliste($a),
            'voll' => self::mailVoll($a),
            'absage' => self::mailAbsage($a, (string)$a->kurs->absage_grund),
            'abgemeldet' => self::mailAbgemeldet($a, $a->storniert_von === 'eltern' ? 'eltern' : 'verein'),
        };
        if ($ok && $a->unzustellbar_am) {
            $a->updateAttributes(['unzustellbar_am' => null, 'unzustellbar_grund' => null]);
        }
        Yii::info("Kurs-Mail „{$variante}“ an Anmeldung {$a->id} erneut gesendet: " . ($ok ? 'ok' : 'Fehler'), 'kurse');
        return $ok;
    }

    /** @param array[] $anhaenge aus Anhang::pruefen (name, typ, inhalt) */
    public static function senden(Anmeldung $a, string $betreff, string $text, ?array $knopf = null, array $anhaenge = []): bool
    {
        if (!$a->email) {
            return false;
        }
        try {
            $html = nl2br(Html::encode($text), false);
            $html = preg_replace('#https?://[^\s<]+#', '<a href="$0">$0</a>', $html);
            if ($knopf) {
                // MailButton liefert nur ein <td> – eigene Tabelle drumherum, sonst steht der Knopf als Spalte neben dem Text
                $html .= '<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-top:20px"><tr>'
                    . '<td align="center"><table role="presentation" border="0" cellspacing="0" cellpadding="0" align="center"><tr>'
                    . MailButton::widget(['url' => $knopf[0], 'text' => $knopf[1]])
                    . '</tr></table></td></tr></table>';
            }
            $mailer = Yii::$app->mailer;
            $html = $mailer->render('@humhub/views/mail/TextOnly', ['message' => $html], $mailer->htmlLayout);
            $absender = Yii::$app->settings->get('mailerSystemEmailAddress');
            // Absendername nur der Verein (Adresse bleibt die der Plattform, sonst DMARC-Spam);
            // Antworten gehen per Reply-To an die Kontakt-E-Mail des Kurses (Pflichtfeld)
            $mail = $mailer->compose()
                ->setFrom([$absender => mb_substr($a->kurs->verein->name, 0, 120)])
                ->setTo($a->email)
                ->setReplyTo($a->kurs->kontakt_email)
                ->setSubject($betreff);
            $mail->getSymfonyEmail()->text($text)->html($html);
            foreach ($anhaenge as $d) {
                $mail->attachContent($d['inhalt'], ['fileName' => $d['name'], 'contentType' => $d['typ']]);
            }
            // Zuordnung, falls die Mail unzustellbar zurückkommt (Unzustellbar::abrufen)
            $mail->getSymfonyEmail()->getHeaders()->addTextHeader(Unzustellbar::KOPF, (string)$a->id);
            $ok = $mail->send();
        } catch (\Throwable $e) {
            Yii::error($e, 'kurse');
            $ok = false;
        }
        if (!$ok) {
            Yii::warning("Kurs-Mail „{$betreff}“ an Anmeldung {$a->id} nicht versendet", 'kurse');
        }
        return $ok;
    }
}
