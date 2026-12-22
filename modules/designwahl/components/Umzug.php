<?php

namespace humhub\modules\designwahl\components;

use humhub\helpers\DeviceDetectorHelper;
use Yii;

/**
 * Frühere Adressen der Instanz (Gemeindeprofil „plattform.alte_adressen“) auf dieselbe Seite unter der heutigen
 * Adresse („plattform.url“) weiterleiten, seit 22.12.2026. Nur Seitenaufrufe im Browser (GET mit „Accept: text/html“):
 * Kalender-Abos, Webhooks, nachgeladene Teile, Service Worker und die HumHub-App laufen unter der alten Adresse weiter.
 * Bewusst 302 statt 301, damit Browser die Weiterleitung nicht dauerhaft speichern (abschalten = Eintrag im Profil leeren).
 */
class Umzug
{
    public static function weiterleiten(): void
    {
        $request = Yii::$app->request;
        if (!$request instanceof \yii\web\Request || !($request->getIsGet() || $request->getIsHead())) {
            return;
        }
        $host = strtolower((string)parse_url((string)$request->getHostInfo(), PHP_URL_HOST));
        $neu = rtrim(Gemeinde::plattform('url'), '/');
        if ($host === '' || $neu === '' || $host === parse_url($neu, PHP_URL_HOST)
            || !in_array($host, (array)Gemeinde::get('plattform.alte_adressen', []), true)
            || $request->getIsAjax() || $request->getIsPjax()
            || !str_contains((string)$request->headers->get('Accept', ''), 'text/html')
            || DeviceDetectorHelper::isAppRequest()) {
            return;
        }
        Yii::$app->response->redirect($neu . '/' . ltrim($request->getUrl(), '/'), 302, false);
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        Yii::$app->end();
    }
}
