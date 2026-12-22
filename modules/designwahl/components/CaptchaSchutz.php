<?php

namespace humhub\modules\designwahl\components;

use Yii;
use yii\base\ActionEvent;
use yii\web\TooManyRequestsHttpException;

/**
 * Mengenlimit für Formulare mit Captcha, die Mails auslösen (Registrierung, Passwort vergessen), je Anschluss
 * (IPv4 bzw. IPv6-/64) und insgesamt.
 *
 * Einmal-Gültigkeit der Lösung und Captcha-Prüfung vor der Registrierung macht seit HumHub 1.19.6 der Kern selbst.
 * Eine eigene Vorabprüfung darf es nicht mehr geben: Sie verbraucht die Lösung, und der Kern lehnt sie danach als
 * „schon benutzt“ ab (Registrierung ging vom 17. bis 21.12.2026 nicht).
 */
class CaptchaSchutz
{
    /** Mails auslösende Formulare je Anschluss und Stunde bzw. insgesamt je Stunde */
    public const JE_ANSCHLUSS = 5;
    public const GESAMT = 60;

    private const LIMIT_ROUTEN = ['user/auth/register', 'user/password-recovery/index'];

    public static function vorAktion(ActionEvent $event): void
    {
        $request = Yii::$app->request;
        if (!$request instanceof \yii\web\Request) {
            return;
        }
        // Bewusst ohne isPost: Der Kern verarbeitet das Formular bei jeder Methode mit Inhalt, und die gemeldete Methode
        // lässt sich fälschen (X-Http-Method-Override, _method) – damit war das Limit zu umgehen (22.12.2026).
        $route = $event->action->controller->uniqueId . '/' . $event->action->id;
        if ($event->isValid && in_array($route, self::LIMIT_ROUTEN, true) && self::captchaGeloest($request)) {
            self::limit($route);
        }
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
