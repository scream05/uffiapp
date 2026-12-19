<?php

namespace humhub\modules\designwahl\components;

use humhub\components\captcha\AltchaCaptchaValidator;
use humhub\modules\user\models\Invite;
use Yii;
use yii\base\ActionEvent;
use yii\web\TooManyRequestsHttpException;

/**
 * Zusätzlicher Schutz der Captcha-Formulare (Registrierung, Passwort vergessen, Gast-Meldung im Mängelmelder):
 *
 * 1. Jede Captcha-Lösung gilt nur einmal. Eine schon benutzte Lösung wird vor der Aktion geleert, das Formular meldet
 *    dann den üblichen Captcha-Fehler. Das Widget wird ohnehin immer ungelöst neu angezeigt.
 * 2. Registrierung: Captcha immer prüfen, bevor die Anfrage weiterverarbeitet wird.
 * 3. Mengenlimit für Formulare, die Mails auslösen, je Anschluss (IPv4 bzw. IPv6-/64) und insgesamt.
 */
class CaptchaSchutz
{
    /** länger als die Gültigkeit einer Altcha-Aufgabe (5 Min.) */
    public const SPERRE_SEKUNDEN = 600;
    /** Mails auslösende Formulare je Anschluss und Stunde bzw. insgesamt je Stunde */
    public const JE_ANSCHLUSS = 5;
    public const GESAMT = 60;

    private const LIMIT_ROUTEN = ['user/auth/register', 'user/password-recovery/index'];

    public static function vorAktion(ActionEvent $event): void
    {
        $request = Yii::$app->request;
        if (!$request instanceof \yii\web\Request || !$request->isPost) {
            return;
        }
        self::einmalig($request);

        $route = $event->action->controller->uniqueId . '/' . $event->action->id;
        if ($route === 'user/auth/register' && Yii::$app->user->isGuest) {
            self::registrierung($event);
        }
        if ($event->isValid && in_array($route, self::LIMIT_ROUTEN, true) && self::captchaGeloest($request)) {
            self::limit($route);
        }
    }

    /** Schon benutzte Altcha-Lösungen leeren, neue als benutzt merken */
    private static function einmalig(\yii\web\Request $request): void
    {
        $body = $request->getBodyParams();
        $geaendert = false;
        foreach ($body as $form => $werte) {
            if (!is_array($werte) || !isset($werte['captcha']) || !is_string($werte['captcha']) || $werte['captcha'] === '') {
                continue;
            }
            $signatur = self::signatur($werte['captcha']);
            if ($signatur === null) {
                continue; // ungültig – das lehnt der Validator ohnehin ab
            }
            if (!Yii::$app->cache->add('captcha-genutzt-' . hash('sha256', $signatur), 1, self::SPERRE_SEKUNDEN)) {
                $body[$form]['captcha'] = '';
                $geaendert = true;
            }
        }
        if ($geaendert) {
            $request->setBodyParams($body);
        }
    }

    private static function signatur(string $wert): ?string
    {
        $json = base64_decode($wert, true);
        $daten = $json === false ? null : json_decode($json, true);
        return is_array($daten) && isset($daten['signature']) && is_string($daten['signature']) && $daten['signature'] !== ''
            ? $daten['signature'] : null;
    }

    private static function captchaGeloest(\yii\web\Request $request): bool
    {
        foreach ($request->getBodyParams() as $werte) {
            if (is_array($werte) && isset($werte['captcha']) && is_string($werte['captcha']) && $werte['captcha'] !== '') {
                return true;
            }
        }
        return false;
    }

    /** Registrierung nur mit gültigem Captcha – sonst dieselbe Antwort wie der Kern bei unbekannter Adresse */
    private static function registrierung(ActionEvent $event): void
    {
        $invite = new Invite();
        $invite->scenario = Invite::SCENARIO_INVITE;
        if (!$invite->load(Yii::$app->request->post()) || self::loesungGueltig((string)$invite->captcha)) {
            return;
        }
        $invite->addError('captcha', Yii::t('base', 'We couldn\'t verify that you\'re human. Please check the box again.'));
        $controller = $event->action->controller;
        Yii::$app->response->data = Yii::$app->request->isAjax
            ? $controller->renderAjax('register_modal', ['invite' => $invite])
            : $controller->render('register', ['invite' => $invite]);
        $event->isValid = false;
    }

    /**
     * Prüft Signatur und Ablauf einer Altcha-Lösung, ohne sie zu verbrauchen. Den Verbrauch merkt sich erst der Validator
     * des Kerns bei der eigentlichen Registrierung – würde er schon hier merken, wäre die Lösung dort „schon benutzt“.
     */
    private static function loesungGueltig(string $wert): bool
    {
        $json = base64_decode($wert, true);
        $daten = $json === false ? null : json_decode($json, true);
        if (!is_array($daten)) {
            return false;
        }
        try {
            return (bool)(new \AltchaOrg\Altcha\Altcha(AltchaCaptchaValidator::getHmacKey()))->verifySolution($daten, true);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function limit(string $route): void
    {
        $ip = (string)Yii::$app->request->userIP;
        if (str_contains($ip, ':')) {
            $bin = @inet_pton($ip);
            $ip = $bin === false ? $ip : bin2hex(substr($bin, 0, 8)) . '::/64';
        }
        $stunde = date('YmdH');
        $cache = Yii::$app->cache;
        $kAnschluss = 'captcha-limit-' . md5("$route|$ip|$stunde");
        $kGesamt = 'captcha-limit-' . md5("$route|alle|$stunde");
        $anschluss = (int)$cache->get($kAnschluss);
        $gesamt = (int)$cache->get($kGesamt);
        if ($anschluss >= self::JE_ANSCHLUSS || $gesamt >= self::GESAMT) {
            Yii::warning("Captcha-Limit erreicht: $route (Anschluss $anschluss, gesamt $gesamt)", 'designwahl');
            throw new TooManyRequestsHttpException(Yii::t('DesignwahlModule.base',
                'Zu viele Anfragen. Bitte versuch es in einer Stunde noch einmal.'));
        }
        $cache->set($kAnschluss, $anschluss + 1, 3600);
        $cache->set($kGesamt, $gesamt + 1, 3600);
    }
}
