<?php

namespace humhub\modules\vereinsverwaltung\components;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\space\models\Space;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Gemeinsame Basis: nur im Vereins-Space, nur angemeldet, Rechte über Vereinsrollen. Seiten nur auf Deutsch (intern).
 */
abstract class BaseController extends ContentContainerController
{
    public Rechte $rechte;
    public Verein $verein;
    public Kasse $kasse;

    protected function getAccessRules()
    {
        return [['login']];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!$this->contentContainer instanceof Space || !$this->module->istVereinsSpace($this->contentContainer)) {
            throw new NotFoundHttpException();
        }
        $this->rechte = new Rechte($this->contentContainer, Yii::$app->user->getIdentity());
        if (!$this->rechte->sichtbar()) {
            throw new NotFoundHttpException();
        }
        $this->verein = new Verein($this->contentContainer);
        $this->kasse = new Kasse($this->verein);
        Yii::$app->response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        return true;
    }

    protected function pruefe(string $recht): void
    {
        if (!$this->rechte->darf($recht)) {
            throw new ForbiddenHttpException('Dafür fehlt dir die passende Rolle im Verein. Rollen vergibt der Vorsitz unter „Einstellungen“.');
        }
    }

    public function url(string $route, array $params = []): string
    {
        return $this->contentContainer->createUrl('/vereinsverwaltung/' . $route, $params);
    }

    /** Zurück mit Meldung */
    protected function zurueck(string $route, array $params = [], ?string $ok = null, ?string $fehler = null)
    {
        if ($ok !== null) {
            Yii::$app->session->setFlash('vv-ok', $ok);
        }
        if ($fehler !== null) {
            Yii::$app->session->setFlash('vv-fehler', $fehler);
        }
        return $this->redirect($this->url($route, $params));
    }

    protected function datum(?string $wert, ?string $vorgabe = null): ?string
    {
        $w = trim((string)$wert);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $w, $m)) {
            $w = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $w, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return $w;
        }
        return $vorgabe;
    }

    /** Eigenständige Druckseite (ohne Menü) */
    protected function druck(string $view, array $params, string $titel)
    {
        $this->layout = false;
        return $this->renderPartial('/_/druck', ['inhalt' => $this->renderPartial($view, $params), 'titel' => $titel, 'verein' => $this->verein]);
    }
}
