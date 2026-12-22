<?php

namespace humhub\modules\designwahl\components;

use humhub\modules\user\components\Impersonation;
use Yii;
use yii\db\Query;

/**
 * „Zuletzt aktiv“ je Konto (Tabelle designwahl_zuletzt_aktiv): Zeitpunkt der letzten Nutzung, überschrieben höchstens
 * alle 5 Minuten. Anders als user.last_login (nur bei echter Anmeldung) zählt hier jeder Aufruf eines angemeldeten
 * Kontos, auch wenn es dauerhaft eingeloggt bleibt (App, „Angemeldet bleiben“). Nur Administration → Benutzer zeigt es.
 */
class ZuletztAktiv
{
    const TABELLE = 'designwahl_zuletzt_aktiv';
    const ABSTAND = 300;

    /** Nach jeder Web-Anfrage: angemeldetes Konto als aktiv vermerken (nicht bei „Als Benutzer anmelden“ und Testaufrufen) */
    public static function erfassen(): void
    {
        try {
            $user = Yii::$app->user;
            if ($user->isGuest || self::alsAndererNutzer()
                || str_contains((string)Yii::$app->request->userAgent, 'UffiTest')) {
                return;
            }
            $id = (int)$user->id;
            $schluessel = 'dnZuletztAktiv.' . $id;
            if (Yii::$app->cache->get($schluessel)) {
                return;
            }
            Yii::$app->cache->set($schluessel, 1, self::ABSTAND);
            // wie user.last_login: Ortszeit der Plattform (date(), siehe user\components\User::afterLogin)
            Yii::$app->db->createCommand('INSERT INTO ' . self::TABELLE . ' (user_id, zeit) VALUES (:u, :z)'
                . ' ON DUPLICATE KEY UPDATE zeit = VALUES(zeit)', [':u' => $id, ':z' => date('Y-m-d H:i:s')])->execute();
        } catch (\Throwable $e) {
            Yii::error($e, 'designwahl');
        }
    }

    /**
     * „Als Benutzer anmelden“ aktiv? Gestreamte Antworten (Uffi-Chat) haben die Sitzung hier schon geschlossen und die Header
     * gesendet – dann nicht neu öffnen (ErrorException), die gelesenen Werte stehen noch in $_SESSION.
     */
    private static function alsAndererNutzer(): bool
    {
        return headers_sent() && !Yii::$app->session->getIsActive()
            ? isset($_SESSION[Impersonation::SESSION_KEY])
            : Yii::$app->user->impersonation->isActive();
    }

    /** SQL-Ausdruck für Sortierung: letzte Nutzung, sonst letzte Anmeldung (Konten vor Einführung am 05.12.2026) */
    public static function ausdruck(): string
    {
        return 'COALESCE((SELECT za.zeit FROM ' . self::TABELLE . ' za WHERE za.user_id = user.id), user.last_login)';
    }

    /** [user_id => 'Y-m-d H:i:s'] für die angezeigten Konten */
    public static function fuer(array $ids): array
    {
        return $ids ? (new Query())->select(['zeit', 'user_id'])->from(self::TABELLE)
            ->where(['user_id' => $ids])->indexBy('user_id')->column() : [];
    }

    /** Beim Löschen eines Kontos (Status „gelöscht“, Datensatz bleibt) */
    public static function loeschen(int $userId): void
    {
        Yii::$app->db->createCommand()->delete(self::TABELLE, ['user_id' => $userId])->execute();
    }
}
