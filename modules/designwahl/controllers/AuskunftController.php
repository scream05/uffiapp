<?php

namespace humhub\modules\designwahl\controllers;

use humhub\modules\designwahl\components\Auskunft;
use humhub\modules\user\components\BaseAccountController;
use humhub\modules\user\components\CheckPasswordValidator;
use Yii;
use yii\web\ForbiddenHttpException;

/**
 * Konto → „Meine Daten“: Auskunft nach Art. 15 DSGVO. Die Daten selbst gibt es erst nach Eingabe des Passworts, angezeigt oder als
 * ZIP-Archiv – ein offen liegendes, angemeldetes Handy soll nicht genügen, um alles auf einmal mitzunehmen.
 */
class AuskunftController extends BaseAccountController
{
    /** Falsche Passwörter je Konto, danach eine Viertelstunde Pause */
    public const VERSUCHE = 5;

    public function actionIndex()
    {
        $user = $this->getUser();
        if (Yii::$app->user->impersonation->isActive()) {
            throw new ForbiddenHttpException('Auskunft nur für die Person selbst, nicht über „Als Benutzer anmelden“.');
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store, private');

        $request = Yii::$app->request;
        $fehler = null;
        $bereiche = null;
        if ($request->isPost) {
            $fehler = $this->passwortFehler($user);
            if ($fehler === null) {
                set_time_limit(300);
                $auskunft = new Auskunft($user);
                if ($request->post('zip') !== null) {
                    return $this->senden($auskunft);
                }
                $bereiche = $auskunft->bereiche();
            }
        }
        return $this->render('index', ['fehler' => $fehler, 'bereiche' => $bereiche, 'mitPasswort' => CheckPasswordValidator::hasPassword($user)]);
    }

    private function passwortFehler($user): ?string
    {
        if (!CheckPasswordValidator::hasPassword($user)) {
            return null;
        }
        $schluessel = 'dnAuskunftVersuche.' . $user->id;
        $versuche = (int)Yii::$app->cache->get($schluessel);
        if ($versuche >= self::VERSUCHE) {
            return Yii::t('DesignwahlModule.base', 'Zu viele falsche Eingaben. Bitte versuche es in einer Viertelstunde noch einmal.');
        }
        $passwort = Yii::$app->request->post('passwort');
        if (is_string($passwort) && $passwort !== '' && $user->currentPassword->validatePassword($passwort)) {
            Yii::$app->cache->delete($schluessel);
            return null;
        }
        Yii::$app->cache->set($schluessel, $versuche + 1, 900);
        return Yii::t('DesignwahlModule.base', 'Das Passwort stimmt nicht.');
    }

    private function senden(Auskunft $auskunft)
    {
        $html = $this->renderPartial('archiv', ['bereiche' => $auskunft->bereiche()]);
        $pfad = $auskunft->archiv($html);
        $datei = fopen($pfad, 'rb');
        unlink($pfad); // bleibt lesbar, bis die Übertragung endet, und liegt danach nirgends mehr
        return Yii::$app->response->sendStreamAsFile($datei, 'meine-daten-' . date('Y-m-d') . '.zip', ['mimeType' => 'application/zip']);
    }
}
