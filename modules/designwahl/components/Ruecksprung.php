<?php

namespace humhub\modules\designwahl\components;

use humhub\modules\user\models\Invite;
use Yii;
use yii\base\ActionEvent;

/**
 * Gäste, die etwas tun wollen, wofür man ein Konto braucht (z. B. „Verein verwalten“): Anmelde- und
 * Registrierungsseite sagen, warum man dort ist, und danach geht es an der alten Stelle weiter.
 *
 * Nach der Anmeldung reicht dafür die Rücksprungadresse des Kerns (Sitzung). Bei neuen Konten öffnet der Link aus der
 * Bestätigungsmail oft einen anderen Browser als die Web-App – deshalb merken wir das Ziel zusätzlich zur Einladung
 * (Moduleinstellung „ruecksprung“: Einladungs-ID → Ziel, höchstens TAGE lang, keine Mailadresse).
 */
class Ruecksprung
{
    private const SITZUNG = 'dnRuecksprung';
    private const EINSTELLUNG = 'ruecksprung';
    private const TAGE = 14;

    /** @param string $url eigene, vollständige Adresse (nie aus der Anfrage übernehmen) */
    public static function starten(string $url, string $name, ?int $einladung = null): void
    {
        Yii::$app->user->setReturnUrl($url);
        Yii::$app->session->set(self::SITZUNG, ['url' => $url, 'name' => $name, 'einladung' => $einladung]);
    }

    /** Offener Vorgang dieses Gastes; null, sobald die Rücksprungadresse des Kerns auf etwas anderes zeigt */
    private static function offen(): ?array
    {
        $session = Yii::$app->session;
        if (!$session->getIsActive() && !$session->getHasSessionId()) {
            return null; // Gästen ohne Sitzung keine anlegen
        }
        $d = $session->get(self::SITZUNG);
        $ziel = (string)Yii::$app->user->getReturnUrl('');
        if (is_array($d) && $ziel === $d['url']) {
            return $d;
        }
        // „Verein/Betrieb vorschlagen“: Rücksprung setzt der Kern, wenn er Gäste zur Anmeldung schickt
        $pfad = (string)parse_url($ziel, PHP_URL_PATH);
        return preg_match('~/(vereine/verein|gewerbe/betrieb)/create$~', $pfad) ? ['url' => $pfad, 'name' => '', 'einladung' => null] : null;
    }

    /** Hinweis für die Anmelde- und Registrierungsseite */
    public static function hinweis(): ?string
    {
        $d = Yii::$app->user->isGuest ? self::offen() : null;
        if ($d && $d['name'] === '') {
            return Yii::t('DesignwahlModule.base', 'Um einen neuen Eintrag vorzuschlagen, brauchst du ein eigenes Konto. Melde dich an oder registriere dich. Danach geht es an dieser Stelle weiter.');
        }
        return $d ? Yii::t('DesignwahlModule.base', 'Um die Seite von „{name}“ zu pflegen, brauchst du ein eigenes Konto. Melde dich an oder registriere dich. Danach kommst du dorthin zurück und kannst deine Funktion angeben.', ['name' => $d['name']]) : null;
    }

    public static function vorAktion(ActionEvent $event): void
    {
        $token = $event->action->controller->uniqueId === 'user/registration' && $event->action->id === 'index' && Yii::$app->user->isGuest
            ? Yii::$app->request->get('token') : null;
        if (!is_string($token) || $token === '') {
            return;
        }
        $einladung = Invite::findOne(['token' => $token]);
        $d = $einladung ? (self::gemerkt()[$einladung->id] ?? null) : null;
        if ($d) {
            self::starten($d['url'], $d['name'], $einladung->id);
        }
    }

    public static function nachAktion(ActionEvent $event): void
    {
        $route = $event->action->uniqueId;
        if ($route === 'user/auth/register' && Yii::$app->request->isPost && Yii::$app->user->isGuest && ($d = self::offen()) !== null) {
            $mail = Yii::$app->request->post('Invite')['email'] ?? null;
            $einladung = is_string($mail) && $mail !== '' ? Invite::findOne(['email' => trim($mail)]) : null;
            if ($einladung) {
                self::merken($einladung->id, ['url' => $d['url'], 'name' => $d['name'], 'zeit' => time()]);
            }
        } elseif ($route === 'user/registration/index' && !Yii::$app->user->isGuest && is_array($d = Yii::$app->session->get(self::SITZUNG))) {
            Yii::$app->session->remove(self::SITZUNG);
            if ($d['einladung']) {
                self::merken((int)$d['einladung'], null);
            }
        }
    }

    private static function gemerkt(): array
    {
        $alle = json_decode((string)Yii::$app->getModule('designwahl')->settings->get(self::EINSTELLUNG), true);
        return array_filter(is_array($alle) ? $alle : [], fn($d) => ($d['zeit'] ?? 0) > time() - self::TAGE * 86400);
    }

    private static function merken(int $einladung, ?array $d): void
    {
        $alle = self::gemerkt();
        unset($alle[$einladung]);
        if ($d !== null) {
            $alle[$einladung] = $d;
        }
        Yii::$app->getModule('designwahl')->settings->set(self::EINSTELLUNG, json_encode(array_slice($alle, -300, null, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
