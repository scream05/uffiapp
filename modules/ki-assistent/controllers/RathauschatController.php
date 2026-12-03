<?php

namespace humhub\modules\kiAssistent\controllers;

use humhub\components\access\ControllerAccess;
use humhub\components\Controller;
use humhub\modules\kiAssistent\components\Rathauschat;
use humhub\modules\kiAssistent\models\RcGespraech;
use Yii;

/**
 * Rathaus-Chat, Seite der Bürger (aus dem Uffi-Fenster bzw. der Uffi-Seite, rathauschat.js).
 * Der Browser kennt das Gespräch über einen zufälligen Schlüssel (localStorage), der Server nur dessen SHA-256.
 * Alle Aufrufe per POST, damit der Schlüssel nicht in Adressen und Protokollen landet.
 */
class RathauschatController extends Controller
{
    protected function getAccessRules()
    {
        return [
            [ControllerAccess::RULE_POST => ['lage', 'starten', 'abrufen', 'senden', 'beenden']],
        ];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!Rathauschat::sichtbar()) {
            throw new \yii\web\NotFoundHttpException();
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        return true;
    }

    /** Anschluss (IPv6 je /64) für Grenzen */
    private static function anschluss(): string
    {
        $ip = (string)Yii::$app->request->userIP;
        if (str_contains($ip, ':')) {
            $ip = implode(':', array_slice(explode(':', inet_ntop(inet_pton($ip) ?: '') ?: $ip), 0, 4));
        }
        return Yii::$app->user->isGuest ? 'ip-' . $ip : 'u-' . Yii::$app->user->id;
    }

    /** Zähler im Cache: true, solange unter der Grenze */
    private static function grenze(string $was, int $max, int $sekunden): bool
    {
        $key = 'rathauschat-' . $was;
        $n = (int)Yii::$app->cache->get($key);
        if ($n >= $max) {
            return false;
        }
        Yii::$app->cache->set($key, $n + 1, $sekunden);
        return true;
    }

    private static function text(): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', (string)Yii::$app->request->post('text'))), 0, Rathauschat::MAX_TEXT);
    }

    private function gespraech(): RcGespraech
    {
        $g = RcGespraech::perToken((string)Yii::$app->request->post('token'));
        if ($g === null) {
            throw new \yii\web\NotFoundHttpException(Yii::t('KiAssistentModule.base', 'Dieses Gespräch gibt es nicht mehr.'));
        }
        return $g;
    }

    /** Startansicht: Stellen, besetzt?, Warteschlange, Öffnungszeiten */
    public function actionLage()
    {
        $user = Yii::$app->user->isGuest ? null : Yii::$app->user->getIdentity();
        return $this->asJson(Rathauschat::lage() + [
            'stellen' => Rathauschat::stellen(),
            'name' => $user ? $user->displayName : '',
            'angemeldet' => $user !== null,
            'ki' => Rathauschat::modul()->isAgeConfirmed(),
        ]);
    }

    public function actionStarten()
    {
        $r = Yii::$app->request;
        $stelle = (string)$r->post('stelle');
        $text = self::text();
        $name = mb_substr(trim(strip_tags((string)$r->post('name'))), 0, 80);
        $email = trim((string)$r->post('email'));
        if (!isset(Rathauschat::stellen()[$stelle]) || $text === '') {
            return $this->asJson(['error' => Yii::t('KiAssistentModule.base', 'Bitte wähle eine Stelle und schreib dein Anliegen.')]);
        }
        if ($email !== '' && !(new \yii\validators\EmailValidator())->validate($email)) {
            return $this->asJson(['error' => Yii::t('KiAssistentModule.base', 'Die E-Mail-Adresse ist ungültig.')]);
        }
        if (!self::grenze('start-' . self::anschluss(), 5, 3600) || !self::grenze('start-alle', 60, 3600)) {
            return $this->asJson(['error' => Yii::t('KiAssistentModule.base', 'Zu viele neue Gespräche. Bitte versuch es später noch einmal.')]);
        }
        [$g, $token] = Rathauschat::starten($stelle, $name, $text, $email ?: null, $r->post('modus') === 'nachricht' ? 'nachricht' : 'live');
        if (Rathauschat::kiSollAntworten($g)) {
            Rathauschat::kiAntwort($g);
        }
        return $this->asJson(['token' => $token] + Rathauschat::fuerBuerger($g, 0));
    }

    public function actionAbrufen()
    {
        $g = $this->gespraech();
        return $this->asJson(Rathauschat::fuerBuerger($g, (int)Yii::$app->request->post('seit'),
            Yii::$app->request->post('hintergrund') !== '1'));
    }

    public function actionSenden()
    {
        $g = $this->gespraech();
        $text = self::text();
        if ($text === '') {
            return $this->asJson(['error' => Yii::t('KiAssistentModule.base', 'Die Nachricht ist leer.')]);
        }
        if ($g->status === 'geschlossen') {
            return $this->asJson(['error' => Yii::t('KiAssistentModule.base', 'Das Gespräch ist beendet. Starte bitte ein neues.')]);
        }
        if (!self::grenze('msg-' . $g->id, 20, 300)) {
            return $this->asJson(['error' => Yii::t('KiAssistentModule.base', 'Bitte etwas langsamer – zu viele Nachrichten in kurzer Zeit.')]);
        }
        Rathauschat::buergerSchreibt($g, $text);
        if (Rathauschat::kiSollAntworten($g)) {
            Rathauschat::kiAntwort($g);
        }
        return $this->asJson(Rathauschat::fuerBuerger($g, (int)Yii::$app->request->post('seit')));
    }

    public function actionBeenden()
    {
        $g = $this->gespraech();
        Rathauschat::beenden($g, 'buerger');
        return $this->asJson(['ok' => true]);
    }
}
