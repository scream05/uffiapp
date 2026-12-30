<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\components\Controller;
use humhub\modules\space\models\Space;
use humhub\modules\vereinsverwaltung\components\Verein;
use humhub\modules\vereinsverwaltung\models\Anmeldung;
use humhub\modules\vereinsverwaltung\models\Versammlung;
use humhub\modules\vereinsverwaltung\Module;
use Yii;
use yii\web\NotFoundHttpException;

/**
 * Öffentliche Anmeldung zu einer Sitzung über den Anmeldelink (seit 20.12.2026) – ohne Konto, auch für Gäste.
 * Der Link enthält einen geheimen Schlüssel je Sitzung; der Vereins-Space selbst bleibt geschlossen.
 * Wer eine E-Mail angibt, bekommt eine Bestätigung mit persönlichem Link zum Ändern oder Abmelden.
 *
 * Doppelt abgeschickt (Doppeltipp, Neuladen): Jedes Formular trägt eine Zufallskennung („absendung“). Nach dem Speichern geht es
 * auf eine eigene Bestätigungsseite; dieselbe Kennung noch einmal führt nur dorthin statt in „Captcha schon benutzt“.
 *
 * Schutz: Captcha (Gäste), verstecktes Feld, Mengenlimit je Anschluss, je Adresse und insgesamt.
 *
 * @property Module $module
 */
class AnmeldenController extends Controller
{
    private const MAX_JE_ANSCHLUSS_STUNDE = 10;
    private const MAX_JE_ADRESSE_TAG = 3;
    private const MAX_GESAMT_STUNDE = 100;
    /** So lange lässt sich die Bestätigungsseite neu laden (Sekunden) */
    private const DANKE_SEKUNDEN = 3600;

    public function beforeAction($action)
    {
        Yii::$app->response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        // Schlüssel im Link nicht weitergeben (wie Kursanmeldung, Pentest 02.12.2026)
        Yii::$app->response->on(\yii\web\Response::EVENT_AFTER_PREPARE,
            fn($e) => $e->sender->headers->set('Referrer-Policy', 'no-referrer'));
        return parent::beforeAction($action);
    }

    public function actionIndex($t = '')
    {
        $v = $this->findeSitzung((string)$t);
        $verein = new Verein(Space::findOne($v->space_id));
        $this->view->title = 'Anmeldung: ' . $v->titel;
        $a = new Anmeldung(['versammlung_id' => $v->id, 'space_id' => $v->space_id, 'scenario' => Anmeldung::SCENARIO_LINK, 'begleitung' => 0]);
        if (!Yii::$app->user->isGuest && !Yii::$app->request->isPost) {
            $p = Yii::$app->user->identity->profile;
            $a->vorname = $p->firstname ?? null;
            $a->nachname = $p->lastname ?? null;
            $a->email = Yii::$app->user->identity->email;
        }
        $absendung = Yii::$app->request->post('absendung');
        $absendung = is_string($absendung) && preg_match('/^[\w-]{32}$/', $absendung) ? $absendung : null;
        if ($absendung !== null) {
            // Der zweite Versand wartet, bis der erste fertig ist (Freigabe spätestens am Ende der Anfrage)
            $sperre = 'vv-absendung-' . $absendung;
            Yii::$app->mutex->acquire($sperre, 10);
            Yii::$app->response->on(\yii\web\Response::EVENT_AFTER_PREPARE, fn() => Yii::$app->mutex->release($sperre));
            if (Yii::$app->cache->get($this->dankeSchluessel($v, $absendung))) {
                return $this->redirect(['danke', 't' => $v->anmeldung_token, 'n' => $absendung]);
            }
        }
        $gesperrt = $v->anmeldungGesperrt();
        $hinweis = null;
        if ($gesperrt === null && $a->load(Yii::$app->request->post())) {
            if (trim((string)$a->webseite) !== '') {
                // Bot: so tun, als wäre alles gut
                return $this->fertig($v, $a, $absendung);
            }
            if ($a->validate()) {
                if (($hinweis = $this->limit($a)) === null) {
                    // Zwei Anmeldungen im selben Augenblick (oder Doppelklick): nacheinander prüfen und speichern
                    // Schon vorhanden: Die Seite zeigt dasselbe wie sonst, sonst ließe sich ablesen, wer angemeldet ist.
                    // Was gilt, steht nur in der Mail an die angegebene Adresse. Platzzahl zuerst, auch die verriete es sonst.
                    $vorhanden = null;
                    $hinweis = $this->gesperrt($v, function () use ($v, $a, &$vorhanden) {
                        if (($grund = $v->anmeldungGesperrt($a->personen())) === null && ($vorhanden = $a->vorhandene()) === null) {
                            $a->quelle = 'link';
                            $a->save(false);
                        }
                        return $grund;
                    });
                    if ($hinweis === null) {
                        if ($vorhanden === null) {
                            $verein->log('anmeldung', "{$v->titel}: Anmeldung über Link (" . $a->personen() . ' Pers.)');
                        }
                        if ($a->email) {
                            $this->bestaetigung($vorhanden ?? $a, $v, $verein, $vorhanden !== null);
                        }
                        return $this->fertig($v, $a, $absendung);
                    }
                }
            }
        }
        return $this->render('index', ['v' => $v, 'a' => $a, 'verein' => $verein, 'gesperrt' => $gesperrt, 'hinweis' => $hinweis]);
    }

    /** Gespeichert: Angaben für die Bestätigungsseite kurz merken und dorthin weiterleiten (Neuladen schickt so nichts noch einmal ab) */
    private function fertig(Versammlung $v, Anmeldung $a, ?string $absendung)
    {
        $absendung ??= Yii::$app->security->generateRandomString(32);
        Yii::$app->cache->set($this->dankeSchluessel($v, $absendung),
            $a->getAttributes(['vorname', 'nachname', 'begleitung', 'email']), self::DANKE_SEKUNDEN);
        return $this->redirect(['danke', 't' => $v->anmeldung_token, 'n' => $absendung]);
    }

    private function dankeSchluessel(Versammlung $v, string $absendung): string
    {
        return 'vv-danke-' . $v->id . '-' . hash('sha256', $absendung);
    }

    /** Bestätigungsseite nach dem Absenden; nach Ablauf zurück zum Formular */
    public function actionDanke($t = '', $n = '')
    {
        $v = $this->findeSitzung((string)$t);
        $angaben = Yii::$app->cache->get($this->dankeSchluessel($v, (string)$n));
        if (!is_array($angaben)) {
            return $this->redirect(['index', 't' => $v->anmeldung_token]);
        }
        $this->view->title = 'Anmeldung: ' . $v->titel;
        $a = new Anmeldung();
        $a->setAttributes($angaben, false);
        return $this->render('danke', ['v' => $v, 'a' => $a, 'verein' => new Verein(Space::findOne($v->space_id))]);
    }

    /** $f ausführen, während die Sitzung gesperrt ist (Platzzahl und Doppelte verlässlich prüfen) */
    private function gesperrt(Versammlung $v, callable $f): mixed
    {
        return Yii::$app->db->transaction(function () use ($v, $f) {
            Yii::$app->db->createCommand('SELECT id FROM ' . Versammlung::tableName() . ' WHERE id = :id FOR UPDATE', [':id' => $v->id])->execute();
            return $f();
        });
    }

    /** Persönlicher Link aus der Bestätigungsmail: Begleitpersonen ändern oder abmelden (nur per POST) */
    public function actionStatus($t = '')
    {
        $t = (string)$t;
        $a = strlen($t) >= 32 ? Anmeldung::findOne(['token' => $t]) : null;
        $v = $a?->versammlung;
        if ($a === null || $v === null || !$this->module->istVereinsSpace(Space::findOne($v->space_id))) {
            throw new NotFoundHttpException('Diese Anmeldung gibt es nicht (mehr).');
        }
        $verein = new Verein(Space::findOne($v->space_id));
        $this->view->title = 'Ihre Anmeldung: ' . $v->titel;
        $vorbei = date('Y-m-d H:i:s') >= $v->beginn;
        $hinweis = null;
        if (Yii::$app->request->isPost && !$vorbei) {
            if (Yii::$app->request->post('aktion') === 'abmelden') {
                $a->delete();
                $verein->log('anmeldung-abgemeldet', "{$v->titel}: Abmeldung über persönlichen Link");
                return $this->render('abgemeldet', ['v' => $v, 'verein' => $verein]);
            }
            $neu = (int)Yii::$app->request->post('begleitung', $a->begleitung);
            $mehr = $neu - (int)$a->begleitung;
            $alt = $a->begleitung;
            $a->begleitung = $neu;
            if (!$a->validate(['begleitung'])) {
                $hinweis = $a->getFirstError('begleitung');
            } elseif (!$this->gesperrt($v, function () use ($v, $a, $mehr) {
                if ($mehr > 0 && $v->anmeldung_max && $v->angemeldetePersonen() + $mehr > (int)$v->anmeldung_max) {
                    return false;
                }
                $a->save(false);
                return true;
            })) {
                $hinweis = 'So viele Plätze sind leider nicht mehr frei.';
            } else {
                $verein->log('anmeldung-geaendert', "{$v->titel}: Begleitpersonen $alt → $neu über persönlichen Link");
                $this->view->success('Gespeichert.');
                return $this->redirect($a->statusUrl());
            }
            $a->begleitung = $alt;
        }
        return $this->render('status', ['v' => $v, 'a' => $a, 'verein' => $verein, 'vorbei' => $vorbei, 'hinweis' => $hinweis]);
    }

    private function findeSitzung(string $t): Versammlung
    {
        $v = strlen($t) >= 32 ? Versammlung::findOne(['anmeldung_token' => $t]) : null;
        if ($v === null || !$this->module->istVereinsSpace(Space::findOne($v->space_id))) {
            throw new NotFoundHttpException('Diesen Anmeldelink gibt es nicht (mehr). Bitte fragen Sie beim Verein nach dem aktuellen Link.');
        }
        return $v;
    }

    private function bestaetigung(Anmeldung $a, Versammlung $v, Verein $verein, bool $vorhanden = false): void
    {
        $wo = $v->form === 'virtuell' ? 'online' : 'in ' . $v->ort . ($v->form === 'hybrid' ? ' (oder online)' : '');
        $text = "Guten Tag {$a->getName()},\n\n"
            . ($vorhanden ? "unter Ihrem Namen und dieser E-Mail-Adresse gibt es schon eine Anmeldung. Sie gilt unverändert weiter, es wurde nichts doppelt eingetragen. Es geht um die\n\n"
                : "vielen Dank für Ihre Anmeldung zur\n\n")
            . "{$v->titel}\nam {$v->zeitText()}\n$wo.\n\n"
            . 'Angemeldet: ' . $a->personen() . ($a->begleitung ? ' Personen (Sie und ' . $a->begleitung . ' Begleitperson' . ($a->begleitung > 1 ? 'en' : '') . ')' : ' Person') . "\n\n"
            . "Wenn sich etwas ändert oder Sie doch nicht kommen können, nutzen Sie bitte diesen persönlichen Link:\n" . $a->statusUrl() . "\n\n"
            . ($vorhanden ? "Wollten Sie eine weitere Person mit gleichem Namen anmelden? Dann erhöhen Sie über den Link bitte die Zahl der Begleitpersonen.\n\n" : '')
            . "Falls Sie sich nicht selbst angemeldet haben, können Sie die Anmeldung über denselben Link löschen.\n\n"
            . "Den Termin können Sie über den Anhang in Ihren Kalender übernehmen.\n\n" . $verein->gruss();
        $verein->mail($a->email, 'Anmeldung bestätigt: ' . $v->titel . ' am ' . date('d.m.Y', strtotime($v->beginn)), $text,
            'anmeldung', $v->id, null, null, [[$v->ics($verein->get('name')), 'termin.ics', 'text/calendar']]);
    }

    /** Mengenlimit; null = in Ordnung, sonst Hinweis. Erst zählen, dann prüfen. */
    private function limit(Anmeldung $a): ?string
    {
        $ip = (string)Yii::$app->request->userIP;
        if (str_contains($ip, ':') && ($bin = @inet_pton($ip)) !== false) {
            $ip = bin2hex(substr($bin, 0, 8)) . '::/64';
        }
        if (!$this->zaehlen('vv-anmeldung-ip-' . md5($ip), self::MAX_JE_ANSCHLUSS_STUNDE, 3600)) {
            return 'Zu viele Anmeldungen in kurzer Zeit. Bitte versuchen Sie es später noch einmal.';
        }
        if ($a->email && !$this->zaehlen('vv-anmeldung-adr-' . md5(mb_strtolower($a->email)), self::MAX_JE_ADRESSE_TAG, 86400)) {
            return 'Mit dieser E-Mail-Adresse wurden heute schon mehrere Anmeldungen abgeschickt. Bitte versuchen Sie es morgen wieder oder melden Sie sich direkt beim Verein.';
        }
        if (!$this->zaehlen('vv-anmeldung-gesamt-' . date('YmdH'), self::MAX_GESAMT_STUNDE, 3700)) {
            Yii::warning('Sitzungsanmeldung: Höchstzahl je Stunde erreicht', 'vereinsverwaltung');
            return 'Gerade gehen ungewöhnlich viele Anmeldungen ein. Bitte versuchen Sie es in einer Stunde noch einmal.';
        }
        return null;
    }

    /** Lesen, prüfen und erhöhen unter einer Sperre, damit gleichzeitige Anfragen nicht denselben Stand verbrauchen */
    private function zaehlen(string $key, int $max, int $sekunden): bool
    {
        if (!Yii::$app->mutex->acquire($key, 5)) {
            return false;
        }
        try {
            $n = (int)Yii::$app->cache->get($key);
            if ($n >= $max) {
                return false;
            }
            Yii::$app->cache->set($key, $n + 1, $sekunden);
            return true;
        } finally {
            Yii::$app->mutex->release($key);
        }
    }
}
