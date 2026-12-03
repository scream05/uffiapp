<?php

namespace humhub\modules\kiAssistent\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\kiAssistent\assets\RathauschatTeamAsset;
use humhub\modules\kiAssistent\components\Rathauschat;
use humhub\modules\kiAssistent\models\RcGespraech;
use humhub\modules\kiAssistent\models\RcNachricht;
use humhub\modules\user\models\User;
use Yii;

/**
 * Rathaus-Chat, Seite der Mitarbeitenden: Space „Rathaus-Chat“ → „Anfragen“ (nur Rolle „RathausChat“ und Systemadmins).
 * Anwesenheit per Lebenszeichen der offenen Seite (rathauschat-team.js, alle 20 s).
 */
class RathauschatTeamController extends ContentContainerController
{
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($this->contentContainer->url !== Rathauschat::SPACE_URL || !Rathauschat::darfBedienen()) {
            throw new \yii\web\ForbiddenHttpException();
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        return true;
    }

    protected function getAccessRules()
    {
        return [
            ['login'],
            [\humhub\components\access\ControllerAccess::RULE_POST => ['liste', 'anwesenheit', 'oeffnen', 'annehmen', 'senden', 'vorschlag', 'beenden', 'abmelden']],
        ];
    }

    private function me(): User
    {
        return Yii::$app->user->getIdentity();
    }

    private function gespraech(): RcGespraech
    {
        $g = RcGespraech::findOne((int)Yii::$app->request->post('id'));
        if ($g === null) {
            throw new \yii\web\NotFoundHttpException('Gespräch nicht gefunden.');
        }
        return $g;
    }

    public function actionIndex()
    {
        RathauschatTeamAsset::register($this->view);
        return $this->render('index', [
            'space' => $this->contentContainer,
            'status' => Rathauschat::lebenszeichen($this->me()->id),
            'name' => Rathauschat::anzeigename($this->me()),
            'freigegeben' => Rathauschat::freigegeben(),
        ]);
    }

    /** Lebenszeichen + Status (da/pause) */
    public function actionAnwesenheit()
    {
        return $this->asJson(['status' => Rathauschat::lebenszeichen($this->me()->id, Yii::$app->request->post('status'))]);
    }

    public function actionAbmelden()
    {
        Rathauschat::abmelden($this->me()->id);
        return $this->asJson(['ok' => true]);
    }

    /** Übersicht: Warteschlange, Nachrichten, laufende und kürzlich beantwortete Gespräche */
    public function actionListe()
    {
        $me = $this->me()->id;
        Rathauschat::lebenszeichen($me);
        $zeile = function (RcGespraech $g) use ($me) {
            $letzte = RcNachricht::find()->where(['gespraech_id' => $g->id])->andWhere(['!=', 'von', 'system'])->orderBy(['id' => SORT_DESC])->one();
            $ma = $g->mitarbeiter_id ? User::findOne($g->mitarbeiter_id) : null;
            return [
                'id' => (int)$g->id, 'name' => $g->name, 'stelle' => Rathauschat::stelleDeutsch($g->stelle), 'status' => $g->status,
                'seit' => Yii::$app->formatter->asRelativeTime($g->created_at),
                'vorschau' => $letzte ? mb_substr($letzte->text, 0, 90) : '',
                'offen' => $letzte !== null && $letzte->von === 'buerger', // wartet auf Antwort
                'mitarbeiter' => $ma ? Rathauschat::anzeigename($ma) : null, 'meins' => (int)$g->mitarbeiter_id === $me,
                'sprache' => $g->sprache, 'ki' => (bool)$g->ki_erlaubt,
                'buerger_da' => $g->buerger_gesehen_at !== null && strtotime($g->buerger_gesehen_at) >= time() - Rathauschat::BUERGER_DA_SEK,
                'letzte' => (int)($letzte->id ?? 0),
            ];
        };
        $q = fn($status) => RcGespraech::find()->where(['status' => $status]);
        return $this->asJson([
            'wartend' => array_map($zeile, $q('wartend')->orderBy(['id' => SORT_ASC])->all()),
            'aktiv' => array_map($zeile, $q('aktiv')->orderBy(['letzte_aktivitaet' => SORT_DESC])->all()),
            'nachricht' => array_map($zeile, $q('nachricht')->orderBy(['id' => SORT_ASC])->all()),
            'beantwortet' => array_map($zeile, RcGespraech::find()->where(['status' => ['beantwortet', 'geschlossen']])
                ->orderBy(['letzte_aktivitaet' => SORT_DESC])->limit(15)->all()),
            'online' => count(Rathauschat::online()),
        ]);
    }

    /** Ein Gespräch mit allen Nachrichten (ab „seit“) */
    public function actionOeffnen()
    {
        $g = $this->gespraech();
        $nachrichten = [];
        foreach (RcNachricht::find()->where(['gespraech_id' => $g->id])->andWhere(['>', 'id', (int)Yii::$app->request->post('seit')])
                     ->orderBy(['id' => SORT_ASC])->all() as $n) {
            $nachrichten[] = Rathauschat::nachrichtDaten($n);
        }
        $ma = $g->mitarbeiter_id ? User::findOne($g->mitarbeiter_id) : null;
        return $this->asJson([
            'id' => (int)$g->id, 'name' => $g->name, 'stelle' => Rathauschat::stelleDeutsch($g->stelle), 'status' => $g->status,
            'mitarbeiter' => $ma ? Rathauschat::anzeigename($ma) : null, 'meins' => (int)$g->mitarbeiter_id === $this->me()->id,
            'ki' => (bool)$g->ki_erlaubt, 'sprache' => $g->sprache, 'angemeldet' => $g->user_id !== null,
            'mail' => $g->email !== null || $g->user_id !== null,
            'buerger_da' => $g->buerger_gesehen_at !== null && strtotime($g->buerger_gesehen_at) >= time() - Rathauschat::BUERGER_DA_SEK,
            'nachrichten' => $nachrichten,
        ]);
    }

    public function actionAnnehmen()
    {
        $g = $this->gespraech();
        if ($g->status === 'aktiv' && $g->mitarbeiter_id && (int)$g->mitarbeiter_id !== $this->me()->id) {
            return $this->asJson(['error' => 'Dieses Gespräch hat schon jemand anderes übernommen.']);
        }
        Rathauschat::annehmen($g, $this->me());
        return $this->asJson(['ok' => true]);
    }

    public function actionSenden()
    {
        $g = $this->gespraech();
        $text = mb_substr(trim((string)Yii::$app->request->post('text')), 0, Rathauschat::MAX_TEXT);
        if ($text === '' || $g->status === 'geschlossen') {
            return $this->asJson(['error' => $text === '' ? 'Die Nachricht ist leer.' : 'Das Gespräch ist beendet.']);
        }
        Rathauschat::teamSchreibt($g, $this->me(), $text);
        return $this->asJson(['ok' => true, 'status' => $g->status]);
    }

    public function actionVorschlag()
    {
        $g = $this->gespraech();
        if (!$g->ki_erlaubt) {
            return $this->asJson(['error' => 'Der Bürger hat der KI-Nutzung nicht zugestimmt – bitte selbst antworten.']);
        }
        try {
            return $this->asJson(['text' => Rathauschat::vorschlag($g)]);
        } catch (\Throwable $e) {
            Yii::error('Rathaus-Chat Vorschlag: ' . $e->getMessage(), 'ki-assistent');
            return $this->asJson(['error' => 'Die KI ist gerade nicht erreichbar.']);
        }
    }

    public function actionBeenden()
    {
        Rathauschat::beenden($this->gespraech(), 'team', $this->me()->id);
        return $this->asJson(['ok' => true]);
    }
}
