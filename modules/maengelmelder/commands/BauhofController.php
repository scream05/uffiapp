<?php

namespace humhub\modules\maengelmelder\commands;

use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\maengelmelder\models\BauhofNachricht;
use humhub\modules\maengelmelder\models\MaengelKontakt;
use humhub\modules\maengelmelder\models\MaengelStatus;
use humhub\modules\maengelmelder\Module;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use humhub\modules\whatsapp\components\Api;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Bauhof (Mängelmelder per WhatsApp):
 *   /app/yii bauhof/vorlagen            Status der WhatsApp-Vorlagen bei Meta
 *   /app/yii bauhof/vorlagen 1          fehlende Vorlagen zur Prüfung einreichen
 *   /app/yii bauhof/aufraeumen          Verlauf/Fotos/Kontaktdaten lange abgeschlossener Meldungen löschen (täglich per Crontab)
 *   /app/yii bauhof/gastmeldungen       Meldungen ohne Konto: Stand anzeigen
 *   /app/yii bauhof/gastmeldungen an    einschalten (legt das Systemkonto an), „aus“ schaltet ab
 *   /app/yii bauhof/buergerinfo an|aus  Infos an Meldende bei Statusänderung (E-Mail/WhatsApp)
 *   /app/yii bauhof/in-termine 228,229  Mitarbeiter-Fotos, die Veranstaltungen sind, in den Termin-Eingang verschieben
 */
class BauhofController extends Controller
{
    private function module(): Module
    {
        return Yii::$app->getModule('maengelmelder');
    }

    /** Vorlagen für den Erstkontakt (Kategorie „Utility“, Deutsch) */
    private function definitionen(): array
    {
        $mod = $this->module();
        return [
            $mod->vorlagen['auftrag'] => [
                'name' => $mod->vorlagen['auftrag'],
                'language' => $mod->vorlagenSprache,
                'category' => 'UTILITY',
                'components' => [
                    ['type' => 'BODY',
                        'text' => "Neuer Auftrag vom Bauhof Uffenheim: Nr. {{1}} – {{2}}, Ort: {{3}}.\n\nTippe auf „Auftrag anzeigen“, um Beschreibung, Fotos und Karte zu bekommen.",
                        'example' => ['body_text' => [['12', 'Straße / Gehweg', 'Marktplatz 1, Uffenheim']]]],
                    ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Auftrag anzeigen']]],
                ],
            ],
            $mod->vorlagen['buergerEingang'] => [
                'name' => $mod->vorlagen['buergerEingang'],
                'language' => $mod->vorlagenSprache,
                'category' => 'UTILITY',
                'components' => [
                    ['type' => 'BODY',
                        'text' => "Deine Mängelmeldung Nr. {{1}} ({{2}}) bei Rund um Uffni ist eingegangen. Über Änderungen am Bearbeitungsstand informieren wir dich hier.\n\nDu kannst auf diese Nachricht antworten; deine Antwort geht an den Bauhof. Keine Nachrichten mehr? Antworte mit STOPP.",
                        'example' => ['body_text' => [['12', 'Straßenbeleuchtung']]]],
                ],
            ],
            $mod->vorlagen['buergerStatus'] => [
                'name' => $mod->vorlagen['buergerStatus'],
                'language' => $mod->vorlagenSprache,
                'category' => 'UTILITY',
                'components' => [
                    ['type' => 'BODY',
                        'text' => "Neuer Stand zu deiner Mängelmeldung Nr. {{1}} ({{2}}): {{3}}\nHinweis des Bauhofs: {{4}}\n\nDu kannst auf diese Nachricht antworten; deine Antwort geht an den Bauhof. Keine Nachrichten mehr? Antworte mit STOPP.",
                        'example' => ['body_text' => [['12', 'Straßenbeleuchtung', 'In Arbeit', 'Lampe wird am Freitag getauscht']]]],
                ],
            ],
            $mod->vorlagen['nachricht'] => [
                'name' => $mod->vorlagen['nachricht'],
                'language' => $mod->vorlagenSprache,
                'category' => 'UTILITY',
                'components' => [
                    ['type' => 'BODY',
                        'text' => "Du hast eine neue Nachricht vom Bauhof Uffenheim (von {{1}}).\n\nTippe auf „Nachricht lesen“, um sie anzuzeigen.",
                        'example' => ['body_text' => [['Bauhofleitung']]]],
                    ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Nachricht lesen']]],
                ],
            ],
        ];
    }

    public function actionVorlagen($anlegen = 0)
    {
        $vorhanden = [];
        foreach (Api::vorlagen() as $v) {
            $vorhanden[$v['name']] = $v;
        }
        foreach ($this->definitionen() as $name => $def) {
            if (isset($vorhanden[$name])) {
                $v = $vorhanden[$name];
                $this->stdout("$name ({$v['language']}): {$v['status']}" . (!empty($v['rejected_reason']) && $v['rejected_reason'] !== 'NONE' ? " – {$v['rejected_reason']}" : '') . "\n");
            } elseif ($anlegen) {
                $res = Api::vorlageAnlegen($def);
                $this->stdout("$name: eingereicht, Status " . ($res['status'] ?? '?') . "\n");
            } else {
                $this->stdout("$name: fehlt (mit „bauhof/vorlagen 1“ einreichen)\n");
            }
        }
        return ExitCode::OK;
    }

    /**
     * Verlauf und WhatsApp-Fotos von Meldungen löschen, die seit $bauhofAufbewahrungTage abgeschlossen sind,
     * dazu Nachrichten ohne Meldung nach derselben Frist und verwaiste Dateien.
     */
    /**
     * Antworten der meldenden Personen per E-Mail abholen (Crontab alle 5 Min., Log rss/bauhof.log):
     * bauhof/mail-abrufen [1=Probelauf, nichts speichern, nichts als gelesen markieren]
     */
    public function actionMailAbrufen($probelauf = 0)
    {
        // Läuft der vorige Abruf noch (Postfach langsam), diesen auslassen
        if (!Yii::$app->mutex->acquire('bauhof-mail-abrufen', 0)) {
            return ExitCode::OK;
        }
        try {
            foreach (\humhub\modules\maengelmelder\components\MailEingang::abrufen((bool)$probelauf) as $zeile) {
                $this->stdout(date('Y-m-d H:i') . " Mail-Eingang $zeile\n");
            }
        } catch (\Throwable $e) {
            $this->stderr(date('Y-m-d H:i') . ' Mail-Eingang: ' . $e->getMessage() . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        } finally {
            Yii::$app->mutex->release('bauhof-mail-abrufen');
        }
        return ExitCode::OK;
    }

    /**
     * Status einer Meldung setzen wie im Bauhof (Kommentar, Mitarbeiter, Infos an Meldende):
     * bauhof/status <content-id> <gemeldet|pruefung|arbeit|erledigt|abgelehnt> [hinweis] [als-benutzer=admin]
     * Danach zeigt es die Bürger-Nachrichten der Meldung samt Zustellweg.
     */
    public function actionStatus($id, $status, $hinweis = null, $als = 'admin')
    {
        $content = Content::findOne((int)$id);
        $user = User::findOne(['username' => $als]);
        if (!$content || !$user) {
            $this->stderr("Meldung oder Benutzer nicht gefunden.\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
        if (!\humhub\modules\maengelmelder\components\Bauhof::statusSetzen($content, (string)$status, $hinweis, $user)) {
            $this->stderr("Status nicht gesetzt (unbekannt oder unverändert).\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("Status von $id: " . MaengelStatus::forContent($content)->getLabel() . "\n");
        foreach (BauhofNachricht::find()->where(['content_id' => $content->id, 'buerger' => 1])->orderBy(['id' => SORT_DESC])->limit(3)->all() as $n) {
            $this->stdout(sprintf("  #%d %s %s %s zustellung=%s fehler=%s\n", $n->id, $n->created_at, $n->richtung, $n->typ,
                $n->zustellung ?? '-', $n->fehler ?? '-'));
        }
        return ExitCode::OK;
    }

    /** Antwortadresse einer Meldung anzeigen: bauhof/antwortadresse <content-id> */
    public function actionAntwortadresse($id)
    {
        $this->stdout(\humhub\modules\maengelmelder\components\MailEingang::antwortAdresse((int)$id) . "\n");
        return ExitCode::OK;
    }

    /** Eine gespeicherte Mail (.eml im Container) testweise auswerten: bauhof/mail-test <datei> [0=wirklich übernehmen] */
    public function actionMailTest($datei, $probelauf = 1)
    {
        $this->stdout(\humhub\modules\maengelmelder\components\MailEingang::verarbeiten((string)file_get_contents($datei), (bool)$probelauf) . "\n");
        return ExitCode::OK;
    }

    /** Mitarbeiter-Fotos (bauhof_nachricht-IDs, kommagetrennt) in den Termin-Eingang verschieben */
    public function actionInTermine($ids)
    {
        $nachrichten = BauhofNachricht::find()->where(['id' => array_map('intval', explode(',', (string)$ids)),
            'richtung' => BauhofNachricht::EIN, 'buerger' => 0, 'typ' => ['image', 'document']])->all();
        $anzahl = \humhub\modules\maengelmelder\components\Bauhof::inTermine($nachrichten);
        $this->stdout("$anzahl von " . count($nachrichten) . " Foto(s) in den Termin-Eingang verschoben\n");
        return $anzahl ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    public function actionAufraeumen()
    {
        $frist = date('Y-m-d H:i:s', time() - $this->module()->bauhofAufbewahrungTage * 86400);
        $alt = MaengelStatus::find()->select('content_id')->where(['status' => MaengelStatus::CLOSED])
            ->andWhere(['<', 'updated_at', $frist])->column();
        $n = 0;
        foreach (BauhofNachricht::find()->where(['content_id' => $alt])
                     ->orWhere(['and', ['content_id' => null], ['<', 'created_at', $frist]])->each() as $msg) {
            $msg->delete();
            $n++;
        }
        // Dateien, deren Nachricht schon weg ist (z. B. Meldung gelöscht)
        $f = 0;
        foreach (File::find()->where(['object_model' => BauhofNachricht::class])
                     ->andWhere(['not exists', BauhofNachricht::find()->where('bauhof_nachricht.id = file.object_id')])->each() as $file) {
            $file->delete();
            $f++;
        }
        // Kontaktdaten: nach $kontaktAufbewahrungTage ab Abschluss, bei gelöschten Meldungen sofort
        $kontaktFrist = date('Y-m-d H:i:s', time() - $this->module()->kontaktAufbewahrungTage * 86400);
        // Nachrichten mit der meldenden Person: mit derselben Frist wie die Kontaktdaten
        foreach (BauhofNachricht::find()->where(['buerger' => 1, 'content_id' => MaengelStatus::find()->select('content_id')
            ->where(['status' => MaengelStatus::CLOSED])->andWhere(['<', 'updated_at', $kontaktFrist])])->each() as $msg) {
            $n += $this->loesche("Nachricht {$msg->id}", fn() => $msg->delete());
        }
        $k = MaengelKontakt::deleteAll(['or',
            ['content_id' => MaengelStatus::find()->select('content_id')->where(['status' => MaengelStatus::CLOSED])
                ->andWhere(['<', 'updated_at', $kontaktFrist])],
            ['content_id' => Content::find()->select('id')->where(['state' => Content::STATE_DELETED])],
        ]);
        // Höchstfrist auch für nie abgeschlossene Meldungen: Kontaktdaten und Nachrichten mit der meldenden Person
        $hoechst = date('Y-m-d H:i:s', time() - $this->module()->kontaktHoechstTage * 86400);
        $uralt = Content::find()->select('id')->where(['<', 'created_at', $hoechst]);
        foreach (BauhofNachricht::find()->where(['buerger' => 1, 'content_id' => $uralt])->each() as $msg) {
            $n += $this->loesche("Nachricht {$msg->id}", fn() => $msg->delete());
        }
        $k += MaengelKontakt::deleteAll(['content_id' => $uralt]);
        // Nie geprüfte Gastmeldungen (Entwürfe des Gast-Kontos) samt Fotos und Kontaktdaten löschen
        $g = 0;
        $gast = User::findOne(['username' => $this->module()->gastKonto]);
        if ($gast) {
            foreach (Content::find()->where(['state' => Content::STATE_DRAFT, 'created_by' => $gast->id,
                'object_model' => \humhub\modules\post\models\Post::class])
                         ->andWhere(['<', 'created_at', date('Y-m-d H:i:s', time() - $this->module()->gastEntwurfTage * 86400)])->all() as $c) {
                MaengelKontakt::deleteAll(['content_id' => $c->id]);
                $g += $this->loesche("Gastmeldung {$c->id}", fn() => $c->getModel()?->hardDelete());
            }
        }
        if ($n || $f || $k || $g) {
            $this->stdout(date('Y-m-d H:i:s') . ": $n Nachrichten, $f verwaiste Dateien, $k Kontaktdaten, $g ungeprüfte Gastmeldungen gelöscht\n");
        }
        return ExitCode::OK;
    }

    /** Löschfristen: Ein Datensatz mit Fehler darf die übrigen nicht aufhalten (nächster Lauf versucht ihn wieder) */
    private function loesche(string $was, callable $f): int
    {
        try {
            $f();
            return 1;
        } catch (\Throwable $e) {
            Yii::error("Aufräumen, $was: $e", 'maengelmelder');
            $this->stderr(date('Y-m-d H:i:s') . " ! $was: {$e->getMessage()}\n");
            return 0;
        }
    }

    /**
     * Bauhof-Mitarbeiter per Messenger (WhatsApp/Telegram) an- oder abschalten: bauhof/messenger an|aus.
     * Aus (seit 04.12.2026): Aufträge nur noch auf der Bauhof-Seite, keine Nachrichten aufs Handy.
     */
    public function actionMessenger($schalter = null)
    {
        $mod = $this->module();
        if (in_array($schalter, ['an', 'aus'], true)) {
            $mod->settings->set('bauhofMessenger', $schalter === 'an' ? 1 : 0);
        }
        $this->stdout('Bauhof-Messenger: ' . ($mod->bauhofMessengerAktiv() ? 'an (' . $mod->bauhofKanal() . ')' : 'aus') . "\n");
        return ExitCode::OK;
    }

    /** Infos an Meldende (E-Mail/WhatsApp bei Statusänderung) ein- oder ausschalten: bauhof/buergerinfo an|aus */
    public function actionBuergerinfo($schalter = null)
    {
        $mod = $this->module();
        if (in_array($schalter, ['an', 'aus'], true)) {
            $mod->settings->set('buergerInfo', $schalter === 'an' ? 1 : 0);
        }
        $this->stdout('Infos an Meldende: E-Mail ' . ($mod->buergerInfoAktiv() ? 'an' : 'aus')
            . ', WhatsApp ' . ($mod->buergerWhatsappAktiv() ? 'an' : 'aus')
            . ', mit E-Mail: ' . MaengelKontakt::find()->where(['info_mail' => 1])->count()
            . ', mit WhatsApp: ' . MaengelKontakt::find()->where(['info_whatsapp' => 1])->count() . "\n");
        return ExitCode::OK;
    }

    /**
     * WhatsApp-Infos an Meldende: an|aus, oder „auto“ (per Crontab): schaltet ein, sobald Meta beide Vorlagen
     * genehmigt hat, und tut danach nichts mehr.
     */
    public function actionBuergerinfoWhatsapp($schalter = null)
    {
        $mod = $this->module();
        if ($schalter === 'auto') {
            if ($mod->settings->get('buergerInfoWhatsapp') !== null) {
                return ExitCode::OK; // schon entschieden (an oder bewusst aus)
            }
            $status = [];
            foreach (Api::vorlagen() as $v) {
                $status[$v['name']] = $v['status'] ?? '';
            }
            $noetig = [$mod->vorlagen['buergerEingang'], $mod->vorlagen['buergerStatus']];
            if (array_filter($noetig, fn($n) => ($status[$n] ?? '') !== 'APPROVED')) {
                return ExitCode::OK;
            }
            $mod->settings->set('buergerInfoWhatsapp', 1);
            $this->stdout(date('Y-m-d H:i:s') . ": Vorlagen genehmigt – WhatsApp-Infos an Meldende eingeschaltet\n");
        } elseif (in_array($schalter, ['an', 'aus'], true)) {
            $mod->settings->set('buergerInfoWhatsapp', $schalter === 'an' ? 1 : 0);
        }
        return $this->actionBuergerinfo();
    }

    /**
     * Meldungen ohne Konto ein- oder ausschalten. Beim Einschalten wird das Systemkonto angelegt, unter dem
     * Gastmeldungen erscheinen (ohne Passwort, Adresse .invalid: keine Anmeldung, keine Mails), Mitglied nur im Mängelmelder.
     */
    public function actionGastmeldungen($schalter = null)
    {
        $mod = $this->module();
        if ($schalter === 'an') {
            $user = User::findOne(['username' => $mod->gastKonto]);
            if ($user === null) {
                $user = new User(['scenario' => 'editAdmin']);
                $user->username = $mod->gastKonto;
                $user->email = $mod->gastKonto . '@website.invalid';
                $user->status = User::STATUS_ENABLED;
                if (!$user->save()) {
                    $this->stderr('Konto: ' . json_encode($user->getErrors()) . "\n");
                    return ExitCode::UNSPECIFIED_ERROR;
                }
                $user->profile->scenario = 'editAdmin';
                $user->profile->firstname = 'Bürgermeldung'; // seit 10.12.2026 (vorher „Gastmeldung (ohne Konto)“), auch Absender anonymer Benachrichtigungen (Anonym)
                $user->profile->lastname = '';
                $user->profile->about = 'Mängelmeldungen von Bürgerinnen und Bürgern ohne Konto, vom Bauhof geprüft und freigegeben.';
                $user->profile->save();
                $this->stdout("+ Konto {$mod->gastKonto}\n");
                // Keine Mails/Push, keine Zusammenfassung
                $settings = Yii::$app->getModule('notification')->settings->user($user);
                foreach (Yii::$app->notification->getNotificationCategories($user) as $category) {
                    foreach (Yii::$app->notification->getTargets($user) as $target) {
                        if ($target->id !== 'web') {
                            $settings->set($target->getSettingKey($category), 0);
                        }
                    }
                }
                Yii::$app->getModule('activity')->settings->user($user)->set('mailSummaryInterval', 0);
            }
            if ($user->profile !== null && $user->profile->firstname === 'Gastmeldung') {
                $user->profile->updateAttributes(['firstname' => 'Bürgermeldung', 'lastname' => '']);
                $this->stdout("~ Konto {$mod->gastKonto} heißt jetzt „Bürgermeldung“\n");
            }
            // Nur im Space des Mängelmelders Mitglied (neue Konten landen sonst automatisch in mehreren Spaces)
            $space = Space::findOne(['url' => $mod->bauhofSpace]);
            if ($space && !$space->isMember($user->id)) {
                $space->addMember($user->id, 1, false);
            }
            foreach (\humhub\modules\space\models\Membership::find()->where(['user_id' => $user->id])
                         ->andWhere(['not', ['space_id' => $space?->id]])->all() as $membership) {
                $membership->delete();
            }
            foreach (\humhub\modules\activity\models\Activity::find()->where(['activity.created_by' => $user->id,
                         'activity.class' => \humhub\modules\space\activities\MemberAddedActivity::class])->all() as $activity) {
                $activity->delete();
            }
            $mod->settings->set('gastMeldungen', 1);
        } elseif ($schalter === 'aus') {
            $mod->settings->set('gastMeldungen', 0);
        }
        $offen = Content::find()->where(['state' => Content::STATE_DRAFT, 'created_by' => $mod->getGastKonto()?->id ?? 0])->count();
        $this->stdout('Gastmeldungen: ' . ($mod->gastMeldungenAktiv() ? 'an' : 'aus') . ", zu prüfen: $offen\n");
        return ExitCode::OK;
    }
}
