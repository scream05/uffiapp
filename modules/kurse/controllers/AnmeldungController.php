<?php

namespace humhub\modules\kurse\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\kurse\components\Dienst;
use humhub\modules\kurse\models\Anmeldung;
use humhub\modules\kurse\models\Kurs;
use humhub\modules\kurse\Module;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Anmeldung durch Eltern (ohne Konto, Bestätigung per Mail, persönlicher Link mit Token)
 * und Bearbeitung einzelner Anmeldungen durch Kursverwalter.
 *
 * Bestätigen und Abmelden laufen per POST hinter einer Seite mit Knopf: Virenscanner und Vorschaufunktionen
 * von Mailprogrammen rufen Links aus Mails oft automatisch auf.
 *
 * @property Module $module
 */
class AnmeldungController extends ContentContainerController
{
    protected function getAccessRules()
    {
        return [['login' => ['hand', 'bearbeiten', 'bezahlt', 'platz', 'abmelden', 'notiz', 'erneut']]];
    }

    public function beforeAction($action)
    {
        Yii::$app->response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        // Token aus den Mail-Links nicht weitergeben. Erst ganz am Ende setzen und dabei ersetzen: Der Kern hängt seinen
        // Standard-Header zusätzlich an, und bei mehreren gilt der letzte (Pentest 02.12.2026)
        Yii::$app->response->on(\yii\web\Response::EVENT_AFTER_PREPARE,
            fn($e) => $e->sender->headers->set('Referrer-Policy', 'no-referrer'));
        return parent::beforeAction($action);
    }

    public function actionCreate($kurs)
    {
        $kurs = Kurs::findOne((int)$kurs);
        if (!$kurs || $kurs->status === Kurs::STATUS_ENTWURF || !Module::istFreigeschaltet($kurs->verein_id)
            || (!$this->module->kannSehen() && !Module::kannVerwalten($kurs->verein_id))) {
            throw new NotFoundHttpException(Yii::t('KurseModule.base', 'Kurs nicht gefunden.'));
        }
        if (($grund = $kurs->anmeldungGesperrt()) !== null) {
            $this->view->info($grund);
            return $this->redirect($kurs->getUrl());
        }
        $a = new Anmeldung(['kurs_id' => $kurs->id, 'scenario' => Anmeldung::SCENARIO_ELTERN]);
        $a->zahlart = $kurs->vorbelegteZahlart();
        $a->populateRelation('kurs', $kurs);
        if (!Yii::$app->user->isGuest && !Yii::$app->request->isPost) {
            $u = Yii::$app->user->identity;
            $a->eltern_name = $u->displayName;
            $a->email = $u->email;
            $a->telefon = $u->profile->mobile ?? null;
        }
        if ($a->load(Yii::$app->request->post())) {
            if (Dienst::formularAnmelden($a, $hinweis)) {
                return $this->render('gesendet', ['a' => $a]);
            }
            if ($hinweis) {
                $this->view->error($hinweis);
            }
        }
        return $this->render('create', ['a' => $a, 'kurs' => $kurs]);
    }

    public function actionBestaetigen($t)
    {
        $a = $this->findToken($t);
        $a->spracheFuerSeite();
        if (Yii::$app->request->isPost && $a->status === Anmeldung::STATUS_UNBESTAETIGT) {
            Dienst::bestaetigen($a);
            $a->refresh();
            return $this->redirect($a->getStatusUrl(false));
        }
        if ($a->status !== Anmeldung::STATUS_UNBESTAETIGT) {
            return $this->redirect($a->getStatusUrl(false));
        }
        return $this->render('bestaetigen', ['a' => $a]);
    }

    public function actionStatus($t)
    {
        $a = $this->findToken($t);
        $a->spracheFuerSeite();
        if (Yii::$app->request->isPost && Yii::$app->request->post('aktion') === 'abmelden') {
            Dienst::stornieren($a, 'eltern');
            $this->view->success(Yii::t('KurseModule.base', 'Abmeldung gespeichert.'));
            return $this->redirect($a->getStatusUrl(false));
        }
        return $this->render('status', ['a' => $a]);
    }

    // ------------------------------------------------------------ Verwaltung

    /** Anmeldung von Hand eintragen (Papierformular, Telefon) */
    public function actionHand($kurs)
    {
        $kurs = Kurs::findOne((int)$kurs);
        if (!$kurs || !Module::kannVerwalten($kurs->verein_id)) {
            throw new ForbiddenHttpException();
        }
        $a = new Anmeldung(['kurs_id' => $kurs->id, 'scenario' => Anmeldung::SCENARIO_HAND]);
        $a->zahlart = $kurs->vorbelegteZahlart();
        $a->populateRelation('kurs', $kurs);
        if ($a->load(Yii::$app->request->post()) && Dienst::vonHand($a, (bool)Yii::$app->request->post('mail'))) {
            $this->view->success(Yii::t('KurseModule.base', '{kind}: {status}.', ['kind' => $a->getKindName(), 'status' => $a->getStatusText()]));
            return $this->redirect($kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $kurs->id, 'liste' => $a->status]));
        }
        return $this->render('hand', ['a' => $a, 'kurs' => $kurs]);
    }

    /**
     * Alle Angaben einer Anmeldung ändern; Status und Platz bleiben unverändert. Mail nur, wenn eine Mailvariante gewählt ist
     * (Formular schlägt bei geänderter Adresse die Mail zum aktuellen Stand vor).
     */
    public function actionBearbeiten($id)
    {
        $a = Anmeldung::findOne((int)$id);
        if (!$a || !Module::kannVerwalten($a->kurs->verein_id)) {
            throw new ForbiddenHttpException();
        }
        if ($a->anonymisiert_am) {
            throw new NotFoundHttpException(Yii::t('KurseModule.base', 'Diese Anmeldung wurde bereits anonymisiert.'));
        }
        $a->scenario = Anmeldung::SCENARIO_BEARBEITEN;
        $alteEmail = strtolower(trim((string)$a->email));
        if ($a->load(Yii::$app->request->post()) && $a->save()) {
            if ($a->unzustellbar_am && strtolower(trim((string)$a->email)) !== $alteEmail) {
                // Adresse korrigiert: der Rückläufer betraf die alte Adresse
                $a->updateAttributes(['unzustellbar_am' => null, 'unzustellbar_grund' => null]);
            }
            $variante = (string)Yii::$app->request->post('mail_variante', '');
            if ($variante !== '' && isset(Dienst::mailVarianten($a)[$variante])) {
                $this->meldeVersand($a, $variante, Dienst::erneutSenden($a, $variante), true);
            } else {
                $this->view->success(Yii::t('KurseModule.base', 'Änderungen bei {kind} gespeichert. Es wurde keine Mail verschickt.', ['kind' => $a->getKindName()]));
            }
            return $this->zurueck($a);
        }
        return $this->render('bearbeiten', ['a' => $a, 'kurs' => $a->kurs, 'varianten' => Dienst::mailVarianten($a)]);
    }

    /** Eine Mail zum aktuellen Stand der Anmeldung erneut schicken (Teilnehmerliste) */
    public function actionErneut($id)
    {
        $a = $this->zumVerwalten($id);
        $variante = (string)Yii::$app->request->post('mail_variante', '');
        if (!isset(Dienst::mailVarianten($a)[$variante])) {
            $this->view->error(Yii::t('KurseModule.base', 'Diese Mail passt nicht zum aktuellen Stand der Anmeldung.'));
            return $this->zurueck($a);
        }
        $this->meldeVersand($a, $variante, Dienst::erneutSenden($a, $variante), false);
        return $this->zurueck($a);
    }

    private function meldeVersand(Anmeldung $a, string $variante, bool $ok, bool $gespeichert): void
    {
        $p = ['kind' => $a->getKindName(), 'mail' => Dienst::mailVarianten($a)[$variante] ?? $variante, 'email' => $a->email];
        if ($ok) {
            $this->view->success($gespeichert
                ? Yii::t('KurseModule.base', 'Änderungen bei {kind} gespeichert. Mail „{mail}“ an {email} verschickt.', $p)
                : Yii::t('KurseModule.base', 'Mail „{mail}“ an {email} verschickt.', $p));
        } else {
            $this->view->error($gespeichert
                ? Yii::t('KurseModule.base', 'Änderungen bei {kind} gespeichert, aber die Mail an {email} konnte nicht verschickt werden.', $p)
                : Yii::t('KurseModule.base', 'Die Mail an {email} konnte nicht verschickt werden.', $p));
        }
    }

    public function actionBezahlt($id)
    {
        $a = $this->zumVerwalten($id);
        $datum = (string)Yii::$app->request->post('datum');
        $gueltig = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
        $a->bezahlt_am = $a->bezahlt_am ? null : ($gueltig ? $datum : date('Y-m-d'));
        $a->save(false);
        return $this->zurueck($a);
    }

    public function actionPlatz($id)
    {
        $a = $this->zumVerwalten($id);
        $informiert = Dienst::platzGeben($a, (bool)Yii::$app->request->post('mail', 1));
        $this->view->success($informiert
            ? Yii::t('KurseModule.base', '{kind} hat jetzt einen Platz und wurde per Mail informiert.', ['kind' => $a->getKindName()])
            : Yii::t('KurseModule.base', '{kind} hat jetzt einen Platz.', ['kind' => $a->getKindName()]));
        return $this->zurueck($a, Anmeldung::STATUS_PLATZ);
    }

    public function actionAbmelden($id)
    {
        $a = $this->zumVerwalten($id);
        $status = $a->status;
        Dienst::stornieren($a, 'verein', (bool)Yii::$app->request->post('mail', 1));
        $this->view->success(Yii::t('KurseModule.base', '{kind} abgemeldet.', ['kind' => $a->getKindName()]));
        return $this->zurueck($a, $status);
    }

    public function actionNotiz($id)
    {
        $a = $this->zumVerwalten($id);
        $a->notiz = mb_substr(trim((string)Yii::$app->request->post('notiz', '')), 0, 1000) ?: null;
        $a->save(false);
        return $this->zurueck($a);
    }

    private function zurueck(Anmeldung $a, ?string $liste = null)
    {
        return $this->redirect($a->kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $a->kurs_id, 'liste' => $liste ?? $a->status]) . '#a' . $a->id);
    }

    private function zumVerwalten($id): Anmeldung
    {
        $this->forcePostRequest();
        $a = Anmeldung::findOne((int)$id);
        if (!$a || !Module::kannVerwalten($a->kurs->verein_id)) {
            throw new ForbiddenHttpException();
        }
        return $a;
    }

    private function findToken($t): Anmeldung
    {
        $a = is_string($t) && strlen($t) === 40 ? Anmeldung::findOne(['token' => $t]) : null;
        if (!$a || $a->anonymisiert_am) {
            throw new NotFoundHttpException(Yii::t('KurseModule.base', 'Diese Anmeldung gibt es nicht (mehr). Nicht bestätigte Anmeldungen werden nach {stunden} Stunden gelöscht – dann bitte einfach neu anmelden.',
                ['stunden' => $this->module->unbestaetigtStunden]));
        }
        return $a;
    }
}
