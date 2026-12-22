<?php

namespace humhub\modules\nachbarnhelfen\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\nachbarnhelfen\models\Eintrag;
use humhub\modules\nachbarnhelfen\models\Meldung;
use humhub\modules\nachbarnhelfen\Module;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Seite „Nachbarn helfen“ im gleichnamigen Space: Liste, neuer Eintrag, erledigt/verlängern/löschen, melden, Hinweise.
 * Zugriff regelt HumHub über den Space (Probebetrieb: privat, nur Mitglieder und Admins).
 *
 * @property Module $module
 */
class IndexController extends ContentContainerController
{
    protected function getAccessRules()
    {
        return [
            ['login'],
            ['post' => ['erledigt', 'verlaengern', 'loeschen', 'melden', 'meldung-verwerfen']],
        ];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($this->contentContainer->url !== $this->module->spaceUrl) {
            throw new NotFoundHttpException();
        }
        return true;
    }

    private function koordination(): bool
    {
        return $this->module->istKoordination(Yii::$app->user->getIdentity(), $this->contentContainer);
    }

    /** Einmal am Tag: abgelaufene/erledigte Einträge nach der Frist löschen (Meldungen per Fremdschlüssel mit) */
    private function aufraeumen(): void
    {
        $heute = date('Y-m-d');
        if ($this->module->settings->get('aufgeraeumt') === $heute) {
            return;
        }
        $grenze = date('Y-m-d', strtotime('-' . $this->module->loeschenNachTagen . ' days'));
        $n = Eintrag::deleteAll(['or',
            ['<', 'laeuft_bis', $grenze],
            ['and', ['status' => 'erledigt'], ['<', 'erledigt_am', $grenze . ' 00:00:00']],
        ]);
        if ($n > 0) {
            Yii::info("$n alte Einträge gelöscht", 'nachbarnhelfen');
        }
        $this->module->settings->set('aufgeraeumt', $heute);
    }

    private function finde(int $id): Eintrag
    {
        $e = Eintrag::findOne($id);
        if ($e === null) {
            throw new NotFoundHttpException();
        }
        return $e;
    }

    private function eigenerOderKoordination(Eintrag $e): void
    {
        if ($e->created_by !== (int)Yii::$app->user->id && !$this->koordination()) {
            throw new ForbiddenHttpException();
        }
    }

    private function zurueck()
    {
        $ziel = Yii::$app->request->post('zurueck', '');
        // Nur Pfade dieser Seite, keine fremden Adressen
        $basis = $this->contentContainer->createUrl('/nachbarnhelfen/index/index');
        if (!is_string($ziel) || !str_starts_with($ziel, $basis)) {
            $ziel = $basis;
        }
        return $this->redirect($ziel);
    }

    public function actionIndex(string $art = '', string $kategorie = '', string $ortsteil = '')
    {
        $this->aufraeumen();
        $art = in_array($art, ['suche', 'biete'], true) ? $art : '';
        $kategorie = in_array($kategorie, Module::KATEGORIEN, true) ? $kategorie : '';
        $ortsteil = in_array($ortsteil, Module::ortsteile(), true) ? $ortsteil : '';

        $query = Eintrag::find()->with('user')
            ->where(['status' => 'offen'])->andWhere(['>=', 'laeuft_bis', date('Y-m-d')])
            ->andFilterWhere(['art' => $art ?: null, 'kategorie' => $kategorie ?: null, 'ortsteil' => $ortsteil ?: null])
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])->limit(100);
        $eintraege = $query->all();

        $meine = Eintrag::find()->where(['created_by' => Yii::$app->user->id])
            ->orderBy(['status' => SORT_DESC, 'created_at' => SORT_DESC])->limit(30)->all();

        $koordination = $this->koordination();
        $meldungen = $koordination
            ? Meldung::find()->with(['eintrag', 'user', 'eintrag.user'])->orderBy(['created_at' => SORT_DESC])->limit(50)->all()
            : [];

        $this->view->setPageTitle(Yii::t('NachbarnhelfenModule.base', 'Nachbarn helfen'));
        return $this->render('index', [
            'space' => $this->contentContainer,
            'modul' => $this->module,
            'art' => $art,
            'kategorie' => $kategorie,
            'ortsteil' => $ortsteil,
            'eintraege' => $eintraege,
            'meine' => $meine,
            'koordination' => $koordination,
            'meldungen' => $meldungen,
            'gemeldet' => Meldung::find()->select('eintrag_id')->where(['user_id' => Yii::$app->user->id])->column(),
        ]);
    }

    public function actionNeu(string $art = 'suche')
    {
        $e = new Eintrag();
        $e->art = in_array($art, ['suche', 'biete'], true) ? $art : 'suche';
        $e->wann = 'einmalig';
        $e->ortsteil = \humhub\modules\designwahl\components\Gemeinde::name();
        $e->fuer_andere = 0;

        $offen = Eintrag::find()->where(['created_by' => Yii::$app->user->id, 'status' => 'offen'])
            ->andWhere(['>=', 'laeuft_bis', date('Y-m-d')])->count();
        $zuViele = $offen >= $this->module->maxOffen;

        if (!$zuViele && Yii::$app->request->isPost && $e->load(Yii::$app->request->post())) {
            // Datum und Uhrzeit sind keine Telefonnummern („24.12.2026 14.30 Uhr“)
            $ohneDatum = preg_replace(['/\b\d{1,2}\.\s?\d{1,2}\.(\s?(20)?\d{2}\b)?/u', '/\b\d{1,2}[:.]\d{2}\b(?=\s*(Uhr|h\b|[-–]))/u'], ' x ', (string)$e->text);
            if (preg_match('/\+?\d[\d \/().-]{6,}\d/u', $ohneDatum) || preg_match('/@\S+\.\w{2,}/u', (string)$e->text)) {
                $e->addError('text', Yii::t('NachbarnhelfenModule.base',
                    'Bitte keine Telefonnummer oder E-Mail-Adresse in den Eintrag schreiben – die tauscht ihr per Nachricht aus.'));
            } elseif ($e->validate()) {
                $bis = strtotime('+' . $this->module->laufzeitTage . ' days');
                if ($e->wann === 'einmalig' && $e->datum !== null) {
                    $bis = min($bis, strtotime($e->datum));
                }
                $e->laeuft_bis = date('Y-m-d', $bis);
                $e->status = 'offen';
                $e->created_by = (int)Yii::$app->user->id;
                $e->created_at = date('Y-m-d H:i:s');
                $e->save(false);
                $this->view->success(Yii::t('NachbarnhelfenModule.base', 'Dein Eintrag ist online.'));
                return $this->redirect($this->contentContainer->createUrl('/nachbarnhelfen/index/index'));
            }
        }
        $this->view->setPageTitle(Yii::t('NachbarnhelfenModule.base', 'Neuer Eintrag'));
        return $this->render('neu', ['space' => $this->contentContainer, 'modul' => $this->module, 'eintrag' => $e, 'zuViele' => $zuViele]);
    }

    public function actionErledigt(int $id)
    {
        $e = $this->finde($id);
        $this->eigenerOderKoordination($e);
        $e->updateAttributes(['status' => 'erledigt', 'erledigt_am' => date('Y-m-d H:i:s')]);
        $this->view->success(Yii::t('NachbarnhelfenModule.base', 'Schön, dass es geklappt hat! Der Eintrag ist geschlossen.'));
        return $this->zurueck();
    }

    public function actionVerlaengern(int $id)
    {
        $e = $this->finde($id);
        if ($e->created_by !== (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException();
        }
        $bis = strtotime('+' . $this->module->laufzeitTage . ' days');
        if ($e->wann === 'einmalig' && $e->datum !== null) {
            if ($e->datum < date('Y-m-d')) {
                $this->view->error(Yii::t('NachbarnhelfenModule.base', 'Das Datum ist vorbei. Lege bitte einen neuen Eintrag an.'));
                return $this->zurueck();
            }
            $bis = min($bis, strtotime($e->datum));
        }
        $e->updateAttributes(['status' => 'offen', 'erledigt_am' => null, 'laeuft_bis' => date('Y-m-d', $bis)]);
        $this->view->success(Yii::t('NachbarnhelfenModule.base', 'Der Eintrag läuft jetzt bis {datum}.',
            ['datum' => Yii::$app->formatter->asDate($bis, 'php:d.m.Y')]));
        return $this->zurueck();
    }

    public function actionLoeschen(int $id)
    {
        $e = $this->finde($id);
        $this->eigenerOderKoordination($e);
        $e->delete();
        $this->view->success(Yii::t('NachbarnhelfenModule.base', 'Eintrag gelöscht.'));
        return $this->zurueck();
    }

    public function actionMelden(int $id)
    {
        $e = $this->finde($id);
        if ($e->created_by === (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException();
        }
        $grund = trim(mb_substr((string)Yii::$app->request->post('grund', ''), 0, 300));
        if ($grund === '') {
            $grund = Yii::t('NachbarnhelfenModule.base', '(ohne Begründung)');
        }
        if (!Meldung::find()->where(['eintrag_id' => $e->id, 'user_id' => Yii::$app->user->id])->exists()) {
            $m = new Meldung(['eintrag_id' => $e->id, 'user_id' => (int)Yii::$app->user->id, 'grund' => $grund,
                'created_at' => date('Y-m-d H:i:s')]);
            $m->save(false);
            Yii::warning("Eintrag {$e->id} gemeldet von Nutzer " . Yii::$app->user->id, 'nachbarnhelfen');
        }
        $this->view->success(Yii::t('NachbarnhelfenModule.base', 'Danke! Die Koordination schaut sich den Eintrag an.'));
        return $this->zurueck();
    }

    public function actionMeldungVerwerfen(int $id)
    {
        if (!$this->koordination()) {
            throw new ForbiddenHttpException();
        }
        Meldung::deleteAll(['id' => $id]);
        return $this->zurueck();
    }

    public function actionHinweise()
    {
        $this->view->setPageTitle(Yii::t('NachbarnhelfenModule.base', 'Gut zu wissen'));
        return $this->render('hinweise', ['space' => $this->contentContainer, 'modul' => $this->module]);
    }
}
