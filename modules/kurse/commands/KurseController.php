<?php

namespace humhub\modules\kurse\commands;

use humhub\modules\kurse\components\Anhang;
use humhub\modules\kurse\components\Dienst;
use humhub\modules\kurse\models\Anmeldung;
use humhub\modules\kurse\models\Kurs;
use humhub\modules\kurse\Module;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Regelmäßige Aufgaben des Kursmoduls (Crontab alle 15 Minuten: /app/yii kurse/cron):
 * - nicht bestätigte Anmeldungen nach 48 Stunden löschen
 * - Erinnerung x Tage vor Kursbeginn (einmal je Anmeldung, nur tagsüber)
 * - Zahlungserinnerung einmal, wenn die Überweisungsfrist abgelaufen ist
 * - Kinderdaten ein halbes Jahr nach Kursende anonymisieren
 *
 * Einstellungen: /app/yii kurse/oeffentlich 0|1 (Kursseiten für alle sichtbar oder nur für Admins/Kursverwalter)
 *
 * @property Module $module
 */
class KurseController extends Controller
{
    /**
     * Vereinsinhalte der Kursseite fest übersetzen (Tabelle kurs_inhalt_uebersetzung, verfällt nicht):
     *   kurse/uebersetzen 76            fehlende Texte in allen Sprachen
     *   kurse/uebersetzen 76 uk         nur Ukrainisch
     *   kurse/uebersetzen 76 alle neu   alles neu übersetzen (z. B. nach Änderung der Übersetzungsregeln)
     *   kurse/uebersetzen 76 uk zeigen  gespeicherte Übersetzungen zum Gegenlesen ausgeben
     */
    public function actionUebersetzen($vereinId, $sprache = 'alle', $modus = '')
    {
        $verein = \humhub\modules\vereine\models\Verein::findOne((int)$vereinId);
        if (!$verein) {
            $this->stderr("Verein $vereinId nicht gefunden\n");
            return ExitCode::DATAERR;
        }
        $sprachen = $sprache === 'alle' ? array_keys(\humhub\modules\kiAssistent\components\Uebersetzer::SPRACHEN) : [$sprache];
        $texte = \humhub\modules\kurse\components\Inhalt::texte($verein);
        $this->stdout(count($texte) . " Texte auf der Kursseite von {$verein->name}\n");
        $ok = true;
        foreach ($sprachen as $s) {
            if ($modus === 'zeigen') {
                foreach ($texte as $t) {
                    $ue = \humhub\modules\kurse\components\Inhalt::gespeichert($t, $s);
                    $this->stdout("- " . str_replace("\n", " ⏎ ", mb_substr($t, 0, 300)) . "\n  → " . ($ue === null ? '(fehlt)' : str_replace("\n", " ⏎ ", $ue)) . "\n");
                }
                continue;
            }
            [$neu, $fehler] = \humhub\modules\kurse\components\Inhalt::uebersetzen($texte, $s, $modus === 'neu');
            $this->stdout("$s: $neu übersetzt" . ($fehler ? ', ' . count($fehler) . ' nicht brauchbar: ' . implode(' | ', array_map(fn($t) => mb_substr($t, 0, 40), $fehler)) : '') . "\n");
            $ok = $ok && !$fehler;
        }
        return $ok ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    /**
     * Sammelübersetzung prüfen (wie für die Kursseite): kurse/uebersetzen-test uk "Satz eins" "Satz zwei"
     * Speichert die Ergebnisse im Übersetzungs-Zwischenspeicher (ki_uebersetzung) und gibt sie aus.
     */
    public function actionUebersetzenTest($sprache, ...$texte)
    {
        $neu = \humhub\modules\kiAssistent\components\Uebersetzer::translateBatch($texte, $sprache);
        $this->stdout("neu übersetzt: $neu\n");
        foreach ($texte as $t) {
            $this->stdout("- $t\n  → " . (\humhub\modules\kiAssistent\components\Uebersetzer::cached(trim($t), $sprache) ?? '(keine)') . "\n");
        }
        return ExitCode::OK;
    }

    /**
     * Unzustellbare Kursmails (Fehlermeldungen im Postfach der Plattform) an die Kursleitung melden.
     * kurse/unzustellbar [1 = Probelauf] [Tage zurück, Standard 3] [1 = nur als erledigt markieren, ohne Hinweise]
     */
    public function actionUnzustellbar($probe = 0, $tage = 3, $markieren = 0)
    {
        foreach (\humhub\modules\kurse\components\Unzustellbar::abrufen((bool)$probe, (int)$tage, (bool)$markieren) as $zeile) {
            if (!str_contains($zeile, 'übersprungen') || $probe) {
                $this->stdout(date('Y-m-d H:i ') . $zeile . "\n");
            }
        }
        return ExitCode::OK;
    }

    /** Ein Eintrag mit Fehler darf Erinnerungen und Löschfristen der übrigen nicht aufhalten */
    private function einzeln(string $was, callable $f): bool
    {
        try {
            return (bool)$f();
        } catch (\Throwable $e) {
            Yii::error("Kurs-Cron, $was: $e", 'kurse');
            $this->stderr(date('Y-m-d H:i') . " ! $was: {$e->getMessage()}\n");
            return false;
        }
    }

    /** @param int $probe 1 = Mails nur als Datei in @runtime/mail (Test) */
    public function actionCron($probe = 0)
    {
        // Läuft der vorige Lauf noch (Mailserver langsam), gäbe es sonst doppelte Erinnerungen
        if (!Yii::$app->mutex->acquire('kurse-cron', 0)) {
            return ExitCode::OK;
        }
        try {
            return $this->cron((bool)$probe);
        } finally {
            Yii::$app->mutex->release('kurse-cron');
        }
    }

    private function cron(bool $probe): int
    {
        if ($probe) {
            Yii::$app->mailer->useFileTransport = true;
        }
        /** @var Module $module */
        $module = Yii::$app->getModule('kurse');
        $log = [];

        $alt = date('Y-m-d H:i:s', strtotime('-' . $module->unbestaetigtStunden . ' hours'));
        $n = Anmeldung::deleteAll(['and', ['status' => Anmeldung::STATUS_UNBESTAETIGT], ['<', 'created_at', $alt]]);
        if ($n) {
            $log[] = "$n unbestätigte gelöscht";
        }

        $stunde = (int)date('G');
        if ($stunde >= $module->mailAbStunde && $stunde < $module->mailBisStunde) {
            $heute = date('Y-m-d');
            // Bei offenem Beginn ist das Datum nur ungefähr → keine Erinnerung
            foreach (Kurs::find()->where(['status' => Kurs::STATUS_OFFEN, 'beginn_offen' => 0])->andWhere(['not', ['erinnerung_tage' => null]])
                         ->andWhere(['>=', 'beginn', $heute])->all() as $kurs) {
                if (date('Y-m-d', strtotime($kurs->beginn . ' -' . $kurs->erinnerung_tage . ' days')) > $heute) {
                    continue;
                }
                $n = 0;
                foreach (Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => Anmeldung::STATUS_PLATZ, 'erinnerung_am' => null])
                             ->andWhere(['not', ['email' => null]])->all() as $a) {
                    // Wer erst in den letzten 24 Stunden einen Platz bekommen hat, hat gerade erst alle Infos per Mail erhalten
                    if ($a->platz_am > date('Y-m-d H:i:s', strtotime('-1 day'))) {
                        $a->updateAttributes(['erinnerung_am' => date('Y-m-d H:i:s')]);
                        continue;
                    }
                    if ($this->einzeln("Erinnerung {$a->id}", fn() => Dienst::mailErinnerung($a))) {
                        $a->updateAttributes(['erinnerung_am' => date('Y-m-d H:i:s')]);
                        $n++;
                    }
                }
                if ($n) {
                    $log[] = "Kurs {$kurs->id}: $n Erinnerung(en)";
                }
            }

            foreach (Anmeldung::find()->joinWith('kurs k')->where(['kurs_anmeldung.status' => Anmeldung::STATUS_PLATZ,
                'kurs_anmeldung.zahlart' => Anmeldung::ZAHLART_UEBERWEISUNG, 'kurs_anmeldung.bezahlt_am' => null,
                'kurs_anmeldung.zahlungserinnerung_am' => null, 'k.status' => Kurs::STATUS_OFFEN])
                         ->andWhere(['not', ['k.zahlungsfrist_tage' => null]])->andWhere(['not', ['kurs_anmeldung.email' => null]])
                         ->andWhere(['>', 'kurs_anmeldung.betrag', 0])->all() as $a) {
                if ($this->einzeln("Zahlungserinnerung {$a->id}", fn() => ($frist = $a->zahlungsfrist()) !== null && $frist < $heute && Dienst::mailZahlungserinnerung($a))) {
                    $a->updateAttributes(['zahlungserinnerung_am' => date('Y-m-d H:i:s')]);
                    $log[] = "Zahlungserinnerung {$a->getNummer()}";
                }
            }
        }

        $n = $this->anonymisieren($module->loeschenNachTagen);
        if ($n) {
            $log[] = "$n Anmeldung(en) anonymisiert";
        }

        if ($log) {
            $this->stdout(date('Y-m-d H:i') . ' ' . implode('; ', $log) . "\n");
        }
        return ExitCode::OK;
    }

    /** Personenbezogene Daten ein halbes Jahr nach Kursende löschen; Nummer, Status, Betrag und Zahlungsvermerk bleiben */
    private function anonymisieren(int $tage): int
    {
        $grenze = date('Y-m-d', strtotime("-$tage days"));
        $n = 0;
        foreach (Kurs::find()->all() as $kurs) {
            // Beginn steht noch nicht fest (Datum nur ungefähr): kein verlässliches Kursende, nichts löschen – außer der Kurs
            // ist abgesagt, dann zählt der Tag der letzten Änderung
            $abgesagt = $kurs->status === Kurs::STATUS_ABGESAGT;
            $ende = $kurs->beginn_offen ? ($abgesagt ? substr((string)($kurs->updated_at ?: $kurs->created_at), 0, 10) : null) : $kurs->getEndeDatum();
            if (!$ende || $ende >= $grenze) {
                continue;
            }
            $n += Anmeldung::updateAll([
                'kind_vorname' => '–', 'kind_nachname' => '–', 'kind_geburtsdatum' => null, 'schwimmstand' => null,
                'eltern_name' => '–', 'email' => null, 'telefon' => null, 'notfall_telefon' => null, 'notiz' => null,
                'user_id' => null, 'unzustellbar_am' => null, 'unzustellbar_grund' => null,
                'anonymisiert_am' => date('Y-m-d H:i:s'),
            ], ['kurs_id' => $kurs->id, 'anonymisiert_am' => null]);
        }
        return $n;
    }

    /**
     * Selbsttest der Platzvergabe mit einem unsichtbaren Testkurs (Verein nicht freigeschaltet, Mails nur als Datei
     * in @runtime/mail). Mit $behalten = 1 bleiben Kurs und Anmeldungen für Tests im Browser stehen
     * (Token werden ausgegeben); aufräumen mit kurse/selbsttest-loeschen.
     */
    public function actionSelbsttest($vereinId, $behalten = 0)
    {
        Yii::$app->mailer->useFileTransport = true;
        $fehler = 0;
        $pruefe = function (bool $ok, string $was) use (&$fehler) {
            $this->stdout(($ok ? '  ok   ' : '  FEHLER ') . $was . "\n");
            $fehler += $ok ? 0 : 1;
        };
        $kurs = new Kurs([
            'verein_id' => (int)$vereinId, 'status' => Kurs::STATUS_OFFEN, 'titel' => 'SELBSTTEST Seepferdchen', 'niveau' => 'Seepferdchen',
            'ort' => 'Hallenbad Uffenheim', 'beginn' => date('Y-m-d', strtotime('+10 days')), 'zeit_von' => '15:00', 'zeit_bis' => '15:45',
            'einheiten' => 10, 'alter_min' => 5, 'alter_max' => 8, 'plaetze' => 2, 'warteliste_max' => 1,
            'preis_mitglied' => 60, 'preis_nichtmitglied' => 90, 'zahlart_bar' => 1, 'zahlart_ueberweisung' => 1,
            'kontoinhaber' => 'Testverein', 'iban' => 'DE89 3704 0044 0532 0130 00', 'zahlungsfrist_tage' => 14, 'erinnerung_tage' => 3,
            'kontakt_email' => Yii::$app->settings->get('mailerSystemEmailAddress'),
        ]);
        if (!$kurs->save()) {
            $this->stderr(print_r($kurs->errors, true));
            return ExitCode::DATAERR;
        }
        $this->stdout("Testkurs {$kurs->id}\n");
        // Kurstage: Montag + Samstag, 12 Einheiten ab Montag 11.01.2027 → 6 Wochen, letzter Termin Samstag 20.02.2027
        $sprache = Yii::$app->language;
        Yii::$app->language = 'de';
        $locale = Yii::$app->formatter->locale;
        Yii::$app->formatter->locale = 'de-DE';
        $kt = new Kurs(['titel' => 'x', 'beginn' => '2027-01-11', 'einheiten' => 12]);
        $kt->load(['Kurs' => ['wochentageListe' => ['6', '1']]]);
        $pruefe($kt->wochentage === '1,6' && $kt->getWochentageListe() === [1, 6], 'Kurstage gespeichert als 1,6');
        $pruefe($kt->getEndeDatum() === '2027-02-20', 'Ende aus Kurstagen berechnet: ' . $kt->getEndeDatum());
        $pruefe(str_contains($kt->getTermineText(), 'Kurstage: Mo. + Sa.'), 'Anzeige: ' . $kt->getTermineText());
        $kt->validate(['wochentageListe']);
        $pruefe(!$kt->hasErrors(), 'Beginn Montag passt zu Mo + Sa');
        $kt->beginn = '2027-01-12';
        $kt->validate(['wochentageListe']);
        $pruefe($kt->hasErrors('wochentageListe'), 'Beginn Dienstag passt nicht zu Mo + Sa');
        $kt->setWochentageListe('');
        $kt->beginn = '2027-01-11';
        $pruefe($kt->wochentage === null && $kt->getEndeDatum() === '2027-03-29', 'ohne Kurstage wöchentlich wie bisher');
        // Abweichende Uhrzeit je Kurstag
        $kz = new Kurs(['titel' => 'x', 'beginn' => '2027-01-11', 'einheiten' => 12, 'zeit_von' => '16:00', 'zeit_bis' => '16:45']);
        $kz->load(['Kurs' => ['wochentageListe' => ['1', '6'], 'tageszeitenListe' => [
            1 => ['von' => '', 'bis' => ''], 6 => ['von' => '11:15', 'bis' => '12:00'], 3 => ['von' => '09:00', 'bis' => '10:00']]]]);
        $pruefe($kz->getTageszeitenListe() === [6 => ['von' => '11:15', 'bis' => '12:00']], 'nur angekreuzte Tage mit Uhrzeit gespeichert');
        $pruefe(str_contains($kz->getTermineText(), 'Kurstage: Mo. 16:00–16:45 Uhr + Sa. 11:15–12:00 Uhr · 12 Einheiten'), 'Anzeige: ' . $kz->getTermineText());
        $kz->setTageszeitenListe([6 => ['von' => '12:00', 'bis' => '11:00']]);
        $kz->validate(['tageszeitenListe']);
        $pruefe($kz->hasErrors('tageszeitenListe'), 'Ende vor Anfang abgelehnt');
        $kz->setTageszeitenListe([]);
        $pruefe(str_contains($kz->getTermineText(), 'Kurstage: Mo. + Sa. · 16:00–16:45 Uhr'), 'ohne abweichende Zeiten wie bisher');
        // Beginn steht noch nicht fest
        $ko = new Kurs(['titel' => 'x', 'ort' => 'x', 'plaetze' => 1, 'kontakt_email' => 'a@example.invalid', 'beginn' => '2027-01-12',
            'einheiten' => 12, 'beginn_offen' => 1, 'beginn_text' => '']);
        $ko->setWochentageListe(['1', '6']);
        $ko->validate(['beginn_text', 'wochentageListe']);
        $pruefe($ko->hasErrors('beginn_text') && !$ko->hasErrors('wochentageListe'), 'offener Beginn: Text Pflicht, Wochentag des ungefähren Datums egal');
        $ko->beginn_text = 'voraussichtlich im Januar 2027';
        $pruefe(str_starts_with($ko->getTermineText(), 'Beginn: voraussichtlich im Januar 2027 · Kurstage'), 'Anzeige: ' . $ko->getTermineText());
        $ko->beginn = '2020-01-01';
        $pruefe(!$ko->hatBegonnen() && !$ko->istVorbei(), 'offener Beginn zählt nie als begonnen/vorbei');
        Yii::$app->language = $sprache;
        Yii::$app->formatter->locale = $locale;
        $neu = function (string $vorname, string $geb, bool $mitglied = false) use ($kurs) {
            $a = new Anmeldung(['kurs_id' => $kurs->id, 'scenario' => Anmeldung::SCENARIO_ELTERN]);
            $a->populateRelation('kurs', $kurs);
            $a->setAttributes(['kind_vorname' => $vorname, 'kind_nachname' => 'Test', 'kind_geburtsdatum' => $geb, 'eltern_name' => 'Eltern Test',
                'email' => 'test@example.invalid', 'telefon' => '0170 1234567', 'mitglied' => $mitglied ? 1 : 0, 'zahlart' => 'ueberweisung',
                'bedingungen_ok' => 1, 'datenschutz_ok' => 1, 'webseite' => '']);
            return $a;
        };
        $alt6 = date('Y-m-d', strtotime('-6 years'));
        $zuJung = $neu('Zujung', date('Y-m-d', strtotime('-3 years')));
        $pruefe(!$zuJung->validate() && $zuJung->hasErrors('kind_geburtsdatum'), 'Alter unter Mindestalter abgelehnt');
        $zuAlt = $neu('Zualt', date('Y-m-d', strtotime('-10 years')));
        $pruefe(!$zuAlt->validate(), 'Alter über Höchstalter abgelehnt');
        $bot = $neu('Bot', $alt6);
        $bot->webseite = 'http://spam';
        $pruefe(!$bot->validate(), 'Honeypot greift');

        $a = [];
        foreach (['Anna', 'Ben', 'Carl', 'Dora'] as $i => $n) {
            $a[$n] = $neu($n, $alt6, $i === 0);
            $pruefe(Dienst::anmelden($a[$n]), "$n angemeldet (unbestätigt)");
        }
        $pruefe($kurs->zaehle(Anmeldung::STATUS_PLATZ) === 0, 'unbestätigte belegen keinen Platz');
        // Bestätigungsreihenfolge entscheidet, nicht die Anmeldereihenfolge
        foreach (['Ben', 'Anna', 'Dora', 'Carl'] as $n) {
            Dienst::bestaetigen($a[$n]);
            $a[$n]->refresh();
        }
        $pruefe($a['Ben']->status === 'platz' && $a['Anna']->status === 'platz', 'Ben und Anna haben Platz');
        $pruefe($a['Dora']->status === 'warteliste' && $a['Dora']->getWartelistenPosition() === 1, 'Dora Warteliste Platz 1');
        $pruefe($a['Carl']->status === 'storniert' && $a['Carl']->storniert_von === 'voll', 'Carl abgewiesen (Warteliste voll)');
        $pruefe((float)$a['Anna']->betrag === 60.0 && (float)$a['Ben']->betrag === 90.0, 'Betrag Mitglied 60 / Nichtmitglied 90');
        $pruefe($a['Ben']->getVerwendungszweck() === 'K' . $kurs->id . '-' . $a['Ben']->id . ' Ben Test', 'Verwendungszweck ' . $a['Ben']->getVerwendungszweck());
        $pruefe($a['Ben']->zahlungsfrist() === date('Y-m-d', strtotime('+10 days')), 'Zahlungsfrist nicht nach Kursbeginn');

        Dienst::stornieren($a['Ben'], 'eltern');
        $a['Dora']->refresh();
        $pruefe($a['Dora']->status === 'platz', 'Dora rückt nach Abmeldung von Ben nach');
        $pruefe($kurs->zaehle('platz') === 2, 'wieder 2/2 belegt');

        $hand = new Anmeldung(['kurs_id' => $kurs->id, 'scenario' => Anmeldung::SCENARIO_HAND]);
        $hand->populateRelation('kurs', $kurs);
        $hand->setAttributes(['kind_vorname' => 'Emil', 'kind_nachname' => 'Papier', 'eltern_name' => 'Eltern Papier', 'zahlart' => 'bar']);
        $pruefe(Dienst::vonHand($hand, false) && $hand->status === 'warteliste', 'von Hand ohne Mail → Warteliste (auch über Grenze)');
        Dienst::platzGeben($hand, false);
        $pruefe($hand->status === 'platz' && $kurs->zaehle('platz') === 3, 'Platz geben über die Platzzahl hinaus');

        // Verwalter bearbeitet die Anmeldung: alle Angaben änderbar, Status bleibt, keine Mail
        $mailsVorher = count(glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml'));
        $b = Anmeldung::findOne($hand->id);
        $b->scenario = Anmeldung::SCENARIO_BEARBEITEN;
        $b->load(['Anmeldung' => ['kind_vorname' => 'Emilia', 'kind_geburtsdatum' => date('Y-m-d', strtotime('-6 years')),
            'email' => 'papier@example.invalid', 'mitglied' => 1, 'betrag' => '60', 'bezahlt_am' => date('Y-m-d'), 'notiz' => 'geändert']]);
        $ok = $b->save();
        $b->refresh();
        $pruefe($ok && $b->kind_vorname === 'Emilia' && $b->email === 'papier@example.invalid' && (int)$b->mitglied === 1
            && (float)$b->betrag === 60.0 && $b->bezahlt_am === date('Y-m-d') && $b->status === 'platz', 'Bearbeiten: Angaben geändert, Status bleibt Platz');
        $pruefe(count(glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml')) === $mailsVorher, 'Bearbeiten verschickt keine Mail');
        $b->load(['Anmeldung' => ['bezahlt_am' => '', 'betrag' => '-5']]);
        $pruefe(!$b->validate(['betrag']), 'Bearbeiten: negativer Betrag abgelehnt');
        $b->refresh();

        // Mail erneut senden (Kursverwalter): nur Mails, die zum Stand passen; geht an die aktuelle Adresse; Rückläufer-Vermerk verschwindet
        $emls = fn() => glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml') ?: [];
        $neueste = function () use ($emls) {
            $f = $emls();
            usort($f, fn($x, $y) => filemtime($x) <=> filemtime($y) ?: strcmp($x, $y));
            return $f ? file_get_contents(end($f)) : '';
        };
        $pruefe(array_keys(Dienst::mailVarianten($b)) === ['zusage', 'nachgerueckt', 'erinnerung'], 'Varianten bei Platz, bezahlt: ' . implode(',', array_keys(Dienst::mailVarianten($b))));
        $pruefe(isset(Dienst::mailVarianten($a['Anna'])['zahlung']), 'Platz, nicht bezahlt: Zahlungserinnerung wählbar');
        $pruefe(array_keys(Dienst::mailVarianten($a['Carl'])) === ['voll'] && array_keys(Dienst::mailVarianten(Anmeldung::findOne($a['Ben']->id))) === ['abgemeldet'],
            'abgewiesen → nur „voll“, abgemeldet → nur „Abmeldung“');
        $b->updateAttributes(['unzustellbar_am' => date('Y-m-d H:i:s'), 'unzustellbar_grund' => 'Diese Adresse gibt es nicht (mehr) – vermutlich ein Tippfehler oder ein aufgegebenes Postfach.']);
        $vorher = count($emls());
        $pruefe(!Dienst::erneutSenden($b, 'warteliste') && count($emls()) === $vorher, 'unpassende Variante (Warteliste bei Platz) abgelehnt, keine Mail');
        $pruefe(Dienst::erneutSenden($b, 'zusage') && count($emls()) === $vorher + 1, 'Zusage erneut gesendet: genau eine Mail');
        $pruefe(str_contains($neueste(), 'papier@example.invalid'), 'Mail ging an die korrigierte Adresse');
        $b->refresh();
        $pruefe($b->unzustellbar_am === null && $b->unzustellbar_grund === null, 'Rückläufer-Vermerk nach erneutem Senden entfernt');
        $gina = $neu('Gina', $alt6);
        Dienst::anmelden($gina);
        $gina->updateAttributes(['created_at' => date('Y-m-d H:i:s', strtotime('-47 hours'))]);
        $pruefe(array_keys(Dienst::mailVarianten($gina)) === ['bestaetigen'] && Dienst::erneutSenden($gina, 'bestaetigen'), 'unbestätigt: Bestätigungslink erneut gesendet');
        $gina->refresh();
        $pruefe(strtotime($gina->created_at) > time() - 60 && str_contains($neueste(), $gina->token), 'Link mit gleichem Token, Löschfrist beginnt neu');
        $gina->delete();

        // Rundmail mit Anhang: erlaubte Dateien gehen mit, falsche Typen und zu große werden abgelehnt
        $tmp = [];
        $datei = function (string $name, string $inhalt, ?int $groesse = null) use (&$tmp) {
            $tmp[] = $p = tempnam(sys_get_temp_dir(), 'kurs');
            file_put_contents($p, $inhalt);
            return new \yii\web\UploadedFile(['name' => $name, 'tempName' => $p, 'size' => $groesse ?? strlen($inhalt), 'error' => UPLOAD_ERR_OK]);
        };
        $pdf = "%PDF-1.4\n%Selbsttest\n%%EOF\n";
        [$anh, $f] = Anhang::pruefen([$datei('Packliste für Eltern.pdf', $pdf)]);
        $pruefe($f === null && count($anh) === 1, 'Anhang: PDF angenommen');
        $vorher = count($emls());
        $pruefe(Dienst::mailRundmail($b, 'SELBSTTEST Rundmail', 'Text', $anh) && count($emls()) === $vorher + 1
            && str_contains($neueste(), base64_encode($pdf)) && str_contains($neueste(), 'application/pdf'), 'Rundmail enthält die Datei unverändert');
        $pruefe(Dienst::mailRundmail($b, 'SELBSTTEST Rundmail', 'Text') && !str_contains($neueste(), 'attachment'), 'Rundmail ohne Anhang wie bisher');
        $pruefe(Anhang::pruefen([$datei('x.exe', 'MZ')])[1] !== null && Anhang::pruefen([$datei('x.docm', 'PK')])[1] !== null
            && Anhang::pruefen([$datei('getarnt.pdf', '<?php echo 1;')])[1] !== null, 'Anhang: Programm, Makro-Datei und getarnte Datei abgelehnt');
        $pruefe(Anhang::pruefen([$datei('a.pdf', $pdf, 6 << 20), $datei('b.pdf', $pdf, 6 << 20)])[1] !== null, 'Anhang: zusammen zu groß abgelehnt');
        $pruefe(Anhang::pruefen(array_fill(0, 6, $datei('a.pdf', $pdf)))[1] !== null, 'Anhang: mehr als 5 Dateien abgelehnt');
        array_map('unlink', $tmp);

        $kurs->plaetze = 4;
        $kurs->save();
        $pruefe(Dienst::nachruecken($kurs) === [], 'Nachrücken ohne Warteliste: nichts');

        // Formular der Eltern: Missbrauchsschutz (Namen, Doppelte ohne Auskunft, Grenze je Adresse)
        $cache = Yii::$app->cache;
        $adr = fn(string $wer) => "selbsttest-$wer@example.invalid";
        $aufraeumen = function () use ($cache, $adr) {
            $cache->delete('kurse-anmeldung-ip-' . md5('konsole'));
            foreach (['a', 'b', 'c'] as $w) {
                $cache->delete('kurse-anmeldung-adr-' . md5($adr($w)));
            }
        };
        $aufraeumen();
        $formular = function (string $wer, string $vorname = 'Fritz') use ($neu, $alt6, $adr) {
            $f = $neu($vorname, $alt6);
            $f->email = $adr($wer);
            $hinweis = null;
            return [Dienst::formularAnmelden($f, $hinweis), $f, $hinweis];
        };
        $fritz = fn() => Anmeldung::find()->where(['kurs_id' => $kurs->id, 'kind_vorname' => 'Fritz'])->andWhere(['!=', 'status', 'storniert']);
        $link = $neu('Fritz', $alt6);
        $link->eltern_name = 'https://boese.example Gewinn';
        $pruefe(!$link->validate() && $link->hasErrors('eltern_name'), 'Name mit Link abgelehnt');
        $okName = $neu('Anne-Marie', $alt6);
        $okName->setAttributes(['kind_nachname' => "O'Neil-Müller", 'eltern_name' => 'Dr. Jörg & Ana von Thun']);
        $pruefe($okName->validate(), 'Übliche Namen (Bindestrich, Apostroph, Dr., &) gehen');
        [$ok] = $formular('a');
        $pruefe($ok && (int)$fritz()->count() === 1, 'Formular: Fritz angemeldet (unbestätigt)');
        [$ok] = $formular('a');
        $pruefe($ok && (int)$fritz()->count() === 1, 'gleiche Adresse noch einmal: alter Versuch ersetzt');
        $erste = $fritz()->one();
        [$ok, $zweite] = $formular('b');
        $pruefe($ok && (int)$fritz()->count() === 2 && Anmeldung::findOne($erste->id) !== null,
            'andere Adresse: eigener Versuch, der erste bleibt stehen (kein Verdrängen)');
        $pruefe(Dienst::bestaetigen($zweite) && Anmeldung::findOne($erste->id) === null && (int)$fritz()->count() === 1,
            'wer zuerst bestätigt, gilt; der andere Versuch ist erledigt');
        $vorher = count(glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml'));
        [$ok, , $hinweis] = $formular('c');
        $pruefe($ok && $hinweis === null && (int)$fritz()->count() === 1, 'schon angemeldet, andere Adresse: gleiche Antwort wie sonst, nichts angelegt');
        $nachher = count(glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml'));
        $pruefe($nachher === $vorher + 1, 'dabei genau eine Mail – an die ursprüngliche Adresse');
        [$ok] = $formular('c');
        $pruefe($ok && count(glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml')) === $nachher, 'zweiter Versuch am selben Tag: keine weitere Mail');
        [$ok] = $formular('b');
        $pruefe($ok && (int)$fritz()->count() === 1, 'schon angemeldet, gleiche Adresse: Link kommt noch einmal, nichts angelegt');
        $spaet = $neu('Fritz', $alt6);
        $spaet->email = $adr('a');
        Dienst::anmelden($spaet);
        $pruefe(!Dienst::bestaetigen($spaet) && $spaet->status === 'storniert' && $spaet->storniert_von === 'doppelt', 'späte Bestätigung eines Doppelten zählt nicht');
        $aufraeumen();
        $n = 0;
        for ($i = 0; $i < 6; $i++) {
            [$ok, , $hinweis] = $formular('a', 'Kind' . chr(65 + $i));
            $n += $ok ? 1 : 0;
        }
        $pruefe($n === Dienst::MAX_PRO_ADRESSE && $hinweis !== null, 'höchstens ' . Dienst::MAX_PRO_ADRESSE . ' Anmeldungen je E-Mail-Adresse und Tag');
        $aufraeumen();

        $this->verschiebenTesten($kurs, $pruefe, $emls);

        $mails = glob(Yii::getAlias(Yii::$app->mailer->fileTransportPath) . '/*.eml');
        $this->stdout('Mails als Datei: ' . count($mails) . ' in ' . Yii::getAlias(Yii::$app->mailer->fileTransportPath) . "\n");
        $this->stdout("Token Anna: {$a['Anna']->token}\nToken Dora: {$a['Dora']->token}\nToken Carl: {$a['Carl']->token}\n");

        if (!$behalten) {
            $kurs->delete();
            $this->stdout("Testkurs gelöscht\n");
        }
        $this->stdout($fehler ? "$fehler FEHLER\n" : "Alles ok\n");
        return $fehler ? ExitCode::SOFTWARE : ExitCode::OK;
    }

    /** Teil des Selbsttests: Teilnehmer in andere Kurse verschieben (eigene Testkurse, werden wieder gelöscht) */
    private function verschiebenTesten(Kurs $vorlage, callable $pruefe, callable $emls): void
    {
        $vorlage->refresh(); // Vorgabewerte der Datenbank
        $neuerKurs = function (string $titel, int $plaetze, float $preis) use ($vorlage) {
            $k = new Kurs();
            $k->setAttributes($vorlage->getAttributes(null, ['id', 'created_at', 'created_by', 'updated_at', 'updated_by']), false);
            $k->setAttributes(['titel' => "SELBSTTEST $titel", 'plaetze' => $plaetze, 'warteliste_max' => null, 'preis_mitglied' => $preis, 'preis_nichtmitglied' => $preis], false);
            $k->save(false);
            return $k;
        };
        $kind = function (Kurs $k, string $name, bool $mail = true) {
            $a = new Anmeldung(['kurs_id' => $k->id, 'scenario' => Anmeldung::SCENARIO_HAND]);
            $a->populateRelation('kurs', $k);
            $a->setAttributes(['kind_vorname' => $name, 'kind_nachname' => 'Wechsel', 'kind_geburtsdatum' => date('Y-m-d', strtotime('-6 years')),
                'eltern_name' => 'Eltern Wechsel', 'email' => $mail ? 'wechsel@example.invalid' : null, 'zahlart' => 'ueberweisung']);
            Dienst::vonHand($a, false);
            return $a;
        };
        $abgelehnt = function (callable $f): bool {
            try {
                $f();
            } catch (\DomainException $e) {
                return true;
            }
            return false;
        };
        $kurse = [$von = $neuerKurs('Von', 4, 85), $voll = $neuerKurs('Voll', 1, 155), $leer = $neuerKurs('Leer', 3, 85)];
        try {
            [$p1, $p2, $p3, $p4, $w1] = array_map(fn($n) => $kind($von, $n), ['Pa', 'Pb', 'Pc', 'Pd', 'Wa']);
            $kind($voll, 'Belegt');
            $wartet = $kind($voll, 'Wartet');
            $p3->updateAttributes(['email' => null]);
            $p4->updateAttributes(['bezahlt_am' => date('Y-m-d')]);
            $bestaetigt = date('Y-m-d H:i:s', strtotime('-5 days')); // früher bestätigt als „Wartet“, trotzdem ans Ende
            $p1->updateAttributes(['bestaetigt_am' => $bestaetigt]);
            $pruefe($w1->status === 'warteliste' && $wartet->status === 'warteliste', 'Verschieben: Ausgangslage (Warteliste in beiden Kursen)');
            $pruefe(isset(Dienst::verschiebeZiele($von)[$voll->id]) && !isset(Dienst::verschiebeZiele($von)[$von->id]), 'Zielkurse: andere Kurse des Vereins, nicht der eigene');

            $vorher = count($emls());
            $pruefe($abgelehnt(fn() => Dienst::verschieben($von, [$p1->id => [$voll->id, 'warteliste'], $p2->id => [$voll->id, 'platz']], [$voll->id => 1]))
                && $von->zaehle('platz') === 4 && count($emls()) === $vorher, 'inzwischen voller Kurs: nichts verschoben, keine Mail');

            $e = Dienst::verschieben($von, [$p2->id => [$voll->id, 'warteliste'], $p1->id => [$voll->id, 'warteliste'],
                $p3->id => [$leer->id, 'platz'], $p4->id => [$voll->id, 'platz']], [$voll->id => 0, $leer->id => 3], 'SELBSTTEST-GRUND');
            foreach ([$p1, $p2, $p3, $p4, $w1, $wartet] as $a) {
                $a->refresh();
            }
            $pruefe($wartet->getWartelistenPosition() === 1 && $p2->getWartelistenPosition() === 2 && $p1->getWartelistenPosition() === 3,
                'Warteliste: Verschobene hinter den Wartenden, in gewählter Reihenfolge');
            $pruefe($p1->bestaetigt_am === $bestaetigt && $p1->betrag === null && $p1->platz_am === null, 'Bestätigungszeitpunkt bleibt, Betrag erst mit Platz');
            $pruefe($p3->status === 'platz' && (int)$p3->kurs_id === $leer->id && (float)$p3->betrag === 85.0, 'Platz im Kurs mit freien Plätzen');
            $pruefe($p4->status === 'platz' && $voll->zaehle('platz') === 2 && (float)$p4->betrag === 85.0 && $p4->bezahlt_am !== null, 'Platz im vollen Kurs auf Wunsch, bezahlter Betrag bleibt');
            $pruefe($w1->status === 'platz' && $e['nachgerueckt'] === 1 && $von->zaehle('platz') === 1, 'bisheriger Kurs: Warteliste rückt nach');
            $pruefe($e['verschoben'] === 4 && $e['mails'] === 3 && count($e['ohneMail']) === 1 && count($e['klaeren']) === 1, 'Ergebnis: 3 Mails, 1 ohne Adresse, 1 Gebühr zu klären');
            $neu = array_slice($emls(), 0);
            $texte = implode('', array_map(fn($f) => quoted_printable_decode(file_get_contents($f)), $neu));
            $pruefe(count($neu) === $vorher + 4 && substr_count($texte, 'SELBSTTEST-GRUND') >= 3 && str_contains($texte, 'auf der Warteliste (Platz 3)'), 'Infomails mit Grund und Wartelistenplatz, dazu 1 Nachrück-Mail');

            Dienst::stornieren($p4, 'verein', false);
            $pruefe($voll->zaehle('platz') === 1 && Anmeldung::findOne($wartet->id)->status === 'warteliste', 'überbuchter Kurs: Abmeldung lässt noch niemanden nachrücken');
            $voll->updateAttributes(['plaetze' => 3]);
            $nach = array_map(fn($a) => $a->id, Dienst::nachruecken($voll));
            $pruefe($nach === [$wartet->id, $p2->id], 'Nachrücken in der Reihenfolge der neuen Warteliste');

            $kind($leer, 'Wa');
            $pruefe($abgelehnt(fn() => Dienst::verschieben($von, [$w1->id => [$leer->id, 'platz']], [$leer->id => 1])), 'Kind im Zielkurs schon angemeldet: abgelehnt');
            $pruefe($abgelehnt(fn() => Dienst::verschieben($von, [$p1->id => [$leer->id, 'platz']], [$leer->id => 1])), 'Kind nicht (mehr) im bisherigen Kurs: abgelehnt');
            $leer->updateAttributes(['status' => Kurs::STATUS_ABGESAGT]);
            $pruefe($abgelehnt(fn() => Dienst::verschieben($von, [$w1->id => [$leer->id, 'platz']], [$leer->id => 1])), 'abgesagter Kurs als Ziel: abgelehnt');
        } finally {
            foreach ($kurse as $k) {
                $k->delete();
            }
        }
    }

    public function actionSelbsttestLoeschen()
    {
        $n = 0;
        foreach (Kurs::find()->where(['like', 'titel', 'SELBSTTEST%', false])->all() as $k) {
            $n += $k->delete() ? 1 : 0;
        }
        $this->stdout("$n Testkurs(e) gelöscht\n");
        return ExitCode::OK;
    }

    /** Einmalig: Modul im Space des Vereinsverzeichnisses aktivieren (vorher /app/yii module/enable kurse) */
    public function actionEinrichten()
    {
        $space = Yii::$app->getModule('kurse')->getSpace();
        if ($space === null) {
            $this->stderr("Space des Vereinsverzeichnisses nicht gefunden\n");
            return ExitCode::DATAERR;
        }
        if (!$space->moduleManager->isEnabled('kurse')) {
            $space->moduleManager->enable('kurse');
            $this->stdout("+ kurse im Space {$space->name}\n");
        } else {
            $this->stdout("= kurse im Space {$space->name} schon aktiv\n");
        }
        return $this->actionOeffentlich();
    }

    public function actionOeffentlich($an = null)
    {
        /** @var Module $module */
        $module = Yii::$app->getModule('kurse');
        if ($an !== null) {
            $module->settings->set('oeffentlich', (int)(bool)$an);
        }
        $this->stdout('Kursseiten öffentlich: ' . ($module->isOeffentlich() ? 'ja' : 'nein (nur Admins und Kursverwalter)') . "\n");
        return ExitCode::OK;
    }

    /**
     * Eigene Kursseite eines Vereins einrichten oder anzeigen:
     *   kurse/seite <verein_id>                         Stand anzeigen
     *   kurse/seite <verein_id> <slug> [0|1] [#farbe]   Adresse /kurse/<slug>, 0 = Vorschau, 1 = für alle
     *   kurse/seite <verein_id> -                       eigene Seite entfernen
     */
    public function actionSeite($vereinId, $slug = null, $aktiv = null, $farbe = null)
    {
        $kv = \humhub\modules\kurse\models\KursVerein::findOne((int)$vereinId);
        if (!$kv) {
            $this->stderr("Verein $vereinId ist nicht für das Kursmodul freigeschaltet.\n");
            return ExitCode::DATAERR;
        }
        if ($slug === '-') {
            $kv->slug = null;
            $kv->seite_aktiv = false;
        } elseif ($slug !== null) {
            if (!\humhub\modules\kurse\models\KursVerein::gueltigerSlug($slug)) {
                $this->stderr("Ungültige Adresse „{$slug}“ (a–z, 0–9, Bindestrich, 3–60 Zeichen; nicht: " . implode(', ', \humhub\modules\kurse\models\KursVerein::RESERVIERT) . ")\n");
                return ExitCode::DATAERR;
            }
            $kv->slug = $slug;
        }
        if ($aktiv !== null) {
            $kv->seite_aktiv = (bool)$aktiv;
        }
        if ($farbe !== null) {
            if ($farbe !== '-' && !preg_match('/^#[0-9a-fA-F]{6}$/', $farbe)) {
                $this->stderr("Farbe bitte als #rrggbb\n");
                return ExitCode::DATAERR;
            }
            $kv->farbe = $farbe === '-' ? null : strtolower($farbe);
        }
        if (!$kv->save(false)) {
            $this->stderr("Speichern fehlgeschlagen\n");
            return ExitCode::SOFTWARE;
        }
        \humhub\modules\kurse\models\KursVerein::cacheLeeren();
        if (!$kv->hatSeite()) {
            $this->stdout("Verein $vereinId: keine eigene Kursseite\n");
        } else {
            $this->stdout("Verein $vereinId: " . $kv->seiteUrl('', [], true) . "\n"
                . 'Status: ' . ($kv->seite_aktiv ? 'für alle sichtbar' : 'Vorschau (nur Admins/Kursverwalter)') . ' · Farbe ' . $kv->getFarbe() . "\n");
            if (!$kv->seite_aktiv) {
                $this->stdout('Vorschau-Link: ' . $kv->seiteUrl('', ['vorschau' => $kv->vorschauSchluessel()], true) . "\n");
            }
        }
        return ExitCode::OK;
    }

    /**
     * Impressum-Link der eigenen Kursseite:
     *   kurse/impressum <verein_id>          Stand anzeigen
     *   kurse/impressum <verein_id> <url>    Impressum des Vereins verlinken
     *   kurse/impressum <verein_id> -        wieder das Impressum der Plattform
     */
    public function actionImpressum($vereinId, $url = null)
    {
        $kv = \humhub\modules\kurse\models\KursVerein::findOne((int)$vereinId);
        if (!$kv) {
            $this->stderr("Verein $vereinId ist nicht für das Kursmodul freigeschaltet.\n");
            return ExitCode::DATAERR;
        }
        if ($url !== null) {
            if ($url !== '-' && !preg_match('#^https://[^\s"<>]+$#', $url)) {
                $this->stderr("Bitte eine https-Adresse angeben\n");
                return ExitCode::DATAERR;
            }
            $kv->impressum_url = $url === '-' ? null : $url;
            $kv->save(false);
            \humhub\modules\kurse\models\KursVerein::cacheLeeren();
        }
        $this->stdout("Verein $vereinId Impressum: " . ($kv->impressum_url ?: 'Impressum der Plattform') . "\n");
        return ExitCode::OK;
    }
}
