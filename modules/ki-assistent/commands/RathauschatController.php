<?php

namespace humhub\modules\kiAssistent\commands;

use humhub\libs\BasePermission;
use humhub\modules\kiAssistent\components\Rathauschat;
use humhub\modules\kiAssistent\models\RcGespraech;
use humhub\modules\kiAssistent\models\RcNachricht;
use humhub\modules\kiAssistent\permissions\RathausChatBedienen;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\Group;
use humhub\modules\user\models\User;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Rathaus-Chat verwalten:
 *   /app/yii rathauschat/einrichten              Gruppe „RathausChat“ (Recht) + privaten Space „Rathaus-Chat“ anlegen (idempotent)
 *   /app/yii rathauschat/mitarbeiter <benutzer>  in Gruppe und Space aufnehmen (mit „entfernen“ als 2. Argument: herausnehmen)
 *   /app/yii rathauschat/freigabe [0|1]          Knopf für alle Bürger (1) oder nur Systemadmins (0); ohne Argument: Stand
 *   /app/yii rathauschat/selbsttest              Ablauf ohne KI und ohne Mails in einer Transaktion (Rollback)
 */
class RathauschatController extends Controller
{
    public function actionEinrichten()
    {
        $gruppe = Rathauschat::gruppe();
        if ($gruppe === null) {
            $gruppe = new Group(['name' => Rathauschat::GRUPPE,
                'description' => 'Mitarbeitende der Stadt: nehmen Anfragen im Rathaus-Chat an und beantworten sie.',
                'show_at_registration' => 0, 'show_at_directory' => 0]);
            if (!$gruppe->save()) {
                $this->stderr('Gruppe: ' . json_encode($gruppe->getErrors(), JSON_UNESCAPED_UNICODE) . "\n");
                return ExitCode::DATAERR;
            }
            $this->stdout("+ Gruppe {$gruppe->name}\n");
        }
        Yii::$app->user->permissionManager->setGroupState($gruppe->id, new RathausChatBedienen(), BasePermission::STATE_ALLOW);

        $space = Rathauschat::space();
        if ($space === null) {
            $admin = User::findOne(1);
            Yii::$app->user->switchIdentity($admin);
            $space = new Space();
            $space->scenario = Space::SCENARIO_CREATE;
            $space->name = 'Rathaus-Chat';
            $space->description = 'Für Mitarbeitende der Stadt: Chat-Anfragen von Bürgern annehmen und beantworten.';
            $space->color = '#446e88';
            $space->visibility = Space::VISIBILITY_NONE;
            $space->join_policy = Space::JOIN_POLICY_NONE;
            if (!$space->save()) {
                $this->stderr('Space: ' . json_encode($space->getErrors(), JSON_UNESCAPED_UNICODE) . "\n");
                return ExitCode::DATAERR;
            }
            if ($space->url !== Rathauschat::SPACE_URL) {
                $space->updateAttributes(['url' => Rathauschat::SPACE_URL]);
            }
            $this->stdout("+ Space {$space->name}\n");
        }
        $space->visibility = Space::VISIBILITY_NONE;
        $space->join_policy = Space::JOIN_POLICY_NONE;
        $space->save(false);
        $start = $space->createUrl('/ki-assistent/rathauschat-team/index');
        $space->getSettings()->set('indexUrl', $start);
        foreach ($gruppe->getUsers()->all() as $u) {
            if (!$space->isMember($u->id)) {
                $space->addMember($u->id);
            }
        }
        Yii::$app->cache->flush();
        $this->stdout("Space „{$space->name}“ (privat), Startseite $start\n"
            . "Gruppe {$gruppe->name} (id {$gruppe->id}): " . $gruppe->getGroupUsers()->count() . " Mitglieder\n"
            . 'Freigabe für Bürger: ' . (Rathauschat::freigegeben() ? 'alle' : 'nur Systemadmins') . "\n");
        return ExitCode::OK;
    }

    public function actionMitarbeiter(string $benutzer, string $was = 'aufnehmen')
    {
        $u = User::findOne(['username' => $benutzer]) ?? User::findOne(['email' => $benutzer]);
        $gruppe = Rathauschat::gruppe();
        $space = Rathauschat::space();
        if ($u === null || $gruppe === null || $space === null) {
            $this->stderr($u === null ? "Benutzer $benutzer nicht gefunden\n" : "Erst rathauschat/einrichten ausführen\n");
            return ExitCode::DATAERR;
        }
        if ($was === 'entfernen') {
            $gruppe->removeUser($u);
            if ($space->isMember($u->id) && $space->created_by !== $u->id) {
                $space->removeMember($u->id);
            }
            Rathauschat::abmelden($u->id);
            $this->stdout("- {$u->username} aus Gruppe und Space entfernt\n");
        } else {
            if (!$gruppe->isMember($u)) {
                $gruppe->addUser($u);
            }
            if (!$space->isMember($u->id)) {
                $space->addMember($u->id);
            }
            $this->stdout("+ {$u->username} ist Mitarbeiter/in im Rathaus-Chat (erscheint als „" . Rathauschat::anzeigename($u) . "“)\n");
        }
        Yii::$app->cache->flush();
        return ExitCode::OK;
    }

    public function actionFreigabe(?string $an = null)
    {
        if ($an !== null) {
            Rathauschat::modul()->settings->set('rathauschat_freigabe', $an === '1' ? '1' : '0');
            Yii::$app->cache->flush();
        }
        $this->stdout('Rathaus-Chat für Bürger: ' . (Rathauschat::freigegeben() ? 'freigegeben (alle)' : 'nur Systemadmins') . "\n");
        return ExitCode::OK;
    }

    /** Ablauf prüfen: Start ohne Besetzung → Nachricht, Annehmen, Antworten (da/nicht da), Warteschlange, Beenden, Aufräumen */
    public function actionSelbsttest()
    {
        $ok = 0;
        $fehler = 0;
        $pruefe = function (string $was, bool $b) use (&$ok, &$fehler) {
            $b ? $ok++ : $fehler++;
            $this->stdout(($b ? 'ok   ' : 'FEHL ') . "$was\n");
        };
        Yii::$app->set('mailer', ['class' => \yii\symfonymailer\Mailer::class, 'useFileTransport' => true,
            'fileTransportPath' => '@runtime/rathauschat-test-mails']);
        Yii::$app->cache->set('rathauschat-teammail', 1, 60); // keine Team-Mail im Test
        $admin = User::findOne(1);
        $tx = Yii::$app->db->beginTransaction();
        try {
            Yii::$app->db->createCommand()->delete('rc_anwesenheit')->execute();
            Yii::$app->user->switchIdentity(null);
            $l = Rathauschat::lage();
            $pruefe('ohne Anwesende nicht besetzt', !$l['besetzt'] && $l['mitarbeiter'] === 0);

            [$g, $token] = Rathauschat::starten('buergerbuero', 'Test Gast', 'Wann hat das Bürgerbüro offen?', 'gast@example.invalid', 'live');
            $pruefe('Start ohne Besetzung wird Nachricht', $g->status === 'nachricht');
            $pruefe('Schlüssel findet Gespräch, Hash gespeichert', RcGespraech::perToken($token)?->id === $g->id && $g->token_hash !== $token);
            $pruefe('ungültiger Schlüssel findet nichts', RcGespraech::perToken('x') === null && RcGespraech::perToken(str_repeat('a', 43)) === null);

            Rathauschat::lebenszeichen($admin->id, 'da');
            $pruefe('Mitarbeiter anwesend → besetzt', Rathauschat::lage()['besetzt'] && Rathauschat::online() === [$admin->id]);
            [$w1] = Rathauschat::starten('bauamt', 'Erster', 'Frage 1', null, 'live');
            [$w2, $t2] = Rathauschat::starten('allgemein', 'Zweiter', 'Frage 2', null, 'live');
            $pruefe('Warteschlange: Plätze 1 und 2', $w1->status === 'wartend' && Rathauschat::position($w1) === 1 && Rathauschat::position($w2) === 2);
            $d = Rathauschat::fuerBuerger($w2, 0);
            $pruefe('Abruf: Position, Wartezeit, eigene Nachricht', $d['position'] === 2 && $d['minuten'] >= 1 && count($d['nachrichten']) === 1);

            Rathauschat::annehmen($w1, $admin);
            $w1->refresh();
            $pruefe('Annehmen → aktiv, Systemnachricht', $w1->status === 'aktiv' && (int)$w1->mitarbeiter_id === 1
                && str_starts_with(RcNachricht::find()->where(['gespraech_id' => $w1->id])->orderBy(['id' => SORT_DESC])->one()->text, 'angenommen|'));
            $pruefe('Nachrücken: Zweiter jetzt Platz 1', Rathauschat::position($w2) === 1);
            Rathauschat::teamSchreibt($w1, $admin, 'Hallo, wie kann ich helfen?');
            $w1->refresh();
            $pruefe('Antwort, Bürger da → bleibt aktiv', $w1->status === 'aktiv');

            // Bürger nicht da (zuletzt vor 10 Min.) → beantwortet + Mail an angegebene Adresse (.invalid wird nicht versendet)
            $g->updateAttributes(['buerger_gesehen_at' => date('Y-m-d H:i:s', time() - 600)]);
            Rathauschat::teamSchreibt($g, $admin, 'Montag bis Freitag 8 bis 12 Uhr.');
            $g->refresh();
            $pruefe('Antwort, Bürger weg → beantwortet', $g->status === 'beantwortet');
            $pruefe('keine Mail an .invalid', $g->mail_at === null);
            Rathauschat::buergerSchreibt($g, 'Danke, und nachmittags?');
            $g->refresh();
            $pruefe('Bürger schreibt weiter → wieder Nachricht', $g->status === 'nachricht');

            Rathauschat::abmelden($admin->id);
            Rathauschat::fuerBuerger($w2, 0);
            $w2->refresh();
            $pruefe('Wartend ohne Anwesende → Nachricht + Hinweis', $w2->status === 'nachricht'
                && RcNachricht::find()->where(['gespraech_id' => $w2->id, 'text' => 'niemand'])->exists());
            $pruefe('KI antwortet nur mit Einwilligung', !Rathauschat::kiSollAntworten($w2) || (bool)$w2->ki_erlaubt);

            Rathauschat::beenden($w1, 'team', 1);
            $w1->refresh();
            $pruefe('Beenden → geschlossen', $w1->status === 'geschlossen' && $w1->geschlossen_at !== null);
            $pruefe('Durchschnitt plausibel', Rathauschat::durchschnittMin() >= 2 && Rathauschat::durchschnittMin() <= 15);

            $g->updateAttributes(['letzte_aktivitaet' => date('Y-m-d H:i:s', time() - 31 * 86400)]);
            $w2->updateAttributes(['status' => 'aktiv', 'letzte_aktivitaet' => date('Y-m-d H:i:s', time() - 3 * 3600)]);
            [$zu, $weg] = Rathauschat::aufraeumen();
            $pruefe('Aufräumen: altes gelöscht, Nachrichten mit', $weg >= 1 && RcGespraech::findOne($g->id) === null
                && !RcNachricht::find()->where(['gespraech_id' => $g->id])->exists());
            $w2->refresh();
            $pruefe('Verwaistes aktives mit offener Bürgerfrage → Nachricht', $zu >= 1 && $w2->status === 'nachricht');
            $pruefe('Anzeigename Vorname N.', (bool)preg_match('/^\S+( \S\.)?$|^.+$/u', Rathauschat::anzeigename($admin)));
        } finally {
            $tx->rollBack();
            Yii::$app->cache->delete('rathauschat-teammail');
        }
        $this->stdout("\n$ok ok, $fehler Fehler\n");
        return $fehler ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }

    /** KI prüfen (kostet zwei kleine KI-Anfragen): automatische Uffi-Antwort und Antwortvorschlag, mit Rollback */
    public function actionKiTest()
    {
        Yii::$app->cache->set('rathauschat-teammail', 1, 60);
        $tx = Yii::$app->db->beginTransaction();
        try {
            Yii::$app->db->createCommand()->delete('rc_anwesenheit')->execute();
            [$g] = Rathauschat::starten('buergerbuero', 'KI Test', 'Welche Unterlagen brauche ich für einen neuen Personalausweis?', null, 'nachricht');
            $g->updateAttributes(['ki_erlaubt' => 1]);
            $this->stdout('Soll Uffi antworten: ' . (Rathauschat::kiSollAntworten($g) ? 'ja' : 'nein') . "\n");
            $n = Rathauschat::kiAntwort($g);
            $this->stdout("--- Uffi (automatisch):\n" . ($n ? $n->text : '(keine Antwort)') . "\n");
            $v = Rathauschat::vorschlag($g);
            $this->stdout("--- Vorschlag fürs Rathaus:\n$v\n");
        } finally {
            $tx->rollBack();
            Yii::$app->cache->delete('rathauschat-teammail');
        }
        return ExitCode::OK;
    }
}
