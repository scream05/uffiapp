<?php

namespace humhub\modules\vereine\commands;

use humhub\modules\vereine\components\Bfv;
use humhub\modules\vereine\components\Spielquellen;
use humhub\modules\vereine\models\Verein;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Spiele der Vereine vom BFV und den anderen Spielquellen (components/Spielquellen.php):
 *   /app/yii vereine/spiele        Abgleich aller Vereine mit Spielquelle (Crontab täglich 5:20)
 *   /app/yii vereine/live          Liveticker laufender Spiele (Crontab minütlich, ruft ohne laufendes Spiel nichts ab)
 *   /app/yii vereine/nachtrag      Ergebnisse der anderen Quellen nachholen (Crontab halbstündlich; ruft nur ab, wenn ein
 *                                  Spiel von heute/gestern vorbei ist und noch kein Ergebnis hat)
 *   /app/yii vereine/ticker <spiel-id>   Liveticker eines Spiels anzeigen (Prüfung, speichert nichts)
 *   /app/yii vereine/name-sperren "Vorname Name"   Namen nach Widerspruch aus allen Spielberichten entfernen (auch künftig)
 *   /app/yii vereine/bfv <verein-id> <bfv-kennung|->   Verein mit dem BFV verknüpfen bzw. lösen („-“)
 *   /app/yii vereine/ergebnis-link <verein-id> <https-adresse|-> ["wo, z. B. beim Schützengau Uffenheim"]   nur Link
 *       zu Ergebnissen (für Quellen, die keinen Abruf erlauben); „-“ entfernt ihn
 *   /app/yii vereine/spielquelle <verein-id> <dbb|bvv|bbv|-> [kennung] [name]   Verein mit einer anderen Quelle verknüpfen
 *       bzw. lösen; Kennung: dbb Vereinsnummer (3777), bvv Suchbegriff im Mannschaftsnamen („SB Uffenheim“), bbv Vereinsnummer (07-0350)
 *   /app/yii vereine/simulation <benutzername|alle> <gegner|-> [stand]   Vorführung: laufendes Heimspiel der ersten Fußballmannschaft
 *       im Kasten der Startseite, mit Kennzeichnung „Demo“, nur für dieses Konto bzw. für alle samt Gästen; „-“ schaltet es ab
 */
class VereineController extends Controller
{
    public function actionSimulation(string $benutzer, string $gegner, string $stand = '0:0')
    {
        $user = $benutzer === 'alle' ? null : \humhub\modules\user\models\User::findOne(['username' => $benutzer]);
        if (($user === null && $benutzer !== 'alle') || !preg_match('/^\d+:\d+$/', $stand)) {
            $this->stderr("Konto nicht gefunden oder Stand nicht in der Form 2:0\n");
            return ExitCode::USAGE;
        }
        $settings = Yii::$app->getModule('vereine')->settings;
        $settings = $user ? $settings->user($user) : $settings;
        if ($gegner === '-') {
            $settings->delete('spielSimulation');
            $this->stdout("Simulation für {$benutzer} aus\n");
            return ExitCode::OK;
        }
        $settings->set('spielSimulation', json_encode(['heim' => '1. FV Uffenheim', 'gast' => $gegner, 'stand' => $stand], JSON_UNESCAPED_UNICODE));
        $this->stdout("Simulation für {$benutzer}: 1. FV Uffenheim – {$gegner} {$stand}\n");
        return ExitCode::OK;
    }

    /** Tagesabgleich und Nachtrag schreiben dieselben Tabellen: nie gleichzeitig */
    private const SPERRE = 'vereine-abgleich';

    public function actionSpiele()
    {
        if (!Yii::$app->mutex->acquire(self::SPERRE, 600)) {
            $this->stderr(date('Y-m-d H:i:s') . " ! Abgleich läuft noch, übersprungen\n");
            return ExitCode::TEMPFAIL;
        }
        try {
            return $this->spiele();
        } finally {
            Yii::$app->mutex->release(self::SPERRE);
        }
    }

    private function spiele(): int
    {
        $fehler = false;
        foreach (Verein::find()->where(['not', ['bfv_id' => null]])->all() as $verein) {
            try {
                $log = Spielquellen::abrufen($verein);
            } catch (\Throwable $e) {
                $log = ['! ' . $e->getMessage()];
            }
            $fehler = $fehler || (bool)preg_grep('/^!/', $log);
            $this->stdout(date('Y-m-d H:i:s') . " {$verein->name}: " . implode('; ', $log) . "\n");
        }
        Yii::$app->cache->delete('ki-assistent-context-aktuell'); // Spielstände stehen im veränderlichen Teil
        return $fehler ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }

    public function actionNachtrag()
    {
        if (!Yii::$app->mutex->acquire(self::SPERRE, 0)) {
            return ExitCode::OK; // Tagesabgleich läuft und holt dieselben Ergebnisse
        }
        try {
            return $this->nachtrag();
        } finally {
            Yii::$app->mutex->release(self::SPERRE);
        }
    }

    private function nachtrag(): int
    {
        // Fußball holt live() selbst nach; hier nur DBB, BVV, BBV (sonst stünde das Ergebnis erst am nächsten Morgen da)
        $vereinIds = [];
        foreach (\humhub\modules\vereine\models\VereinSpiel::find()->innerJoinWith('mannschaft.verein v')
                     ->where(['datum' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d')]])
                     ->andWhere(['not', ['v.spiele_quelle' => 'bfv']])->andWhere(['not', ['v.bfv_id' => null]])
                     ->andWhere(['or', ['ergebnis' => null], ['ergebnis' => '']])->all() as $spiel) {
            if ($spiel->istVorbei()) {
                $vereinIds[$spiel->mannschaft->verein_id] = true;
            }
        }
        $fehler = false;
        foreach (Verein::findAll(array_keys($vereinIds) ?: [0]) as $verein) {
            try {
                $log = Spielquellen::abrufen($verein);
            } catch (\Throwable $e) {
                $log = ['! ' . $e->getMessage()];
            }
            $fehler = $fehler || (bool)preg_grep('/^!/', $log);
            $this->stdout(date('Y-m-d H:i:s') . " Nachtrag {$verein->name}: " . implode('; ', $log) . "\n");
        }
        if ($vereinIds) {
            Yii::$app->cache->delete('ki-assistent-context-aktuell');
        }
        return $fehler ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }

    public function actionLive()
    {
        // Minütlich: läuft der vorige Lauf noch (BFV langsam), diesen auslassen statt Prozesse zu stapeln
        if (!Yii::$app->mutex->acquire('vereine-live', 0)) {
            return ExitCode::OK;
        }
        try {
            $log = Bfv::live();
        } finally {
            Yii::$app->mutex->release('vereine-live');
        }
        if ($log) {
            $this->stdout(date('Y-m-d H:i:s') . ' ' . implode('; ', $log) . "\n");
        }
        return preg_grep('/^!/', $log) ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }

    public function actionTicker($spielId, $mitNamen = 1)
    {
        $this->stdout(json_encode(Bfv::ticker($spielId, (bool)$mitNamen), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
        return ExitCode::OK;
    }

    public function actionNameSperren($name)
    {
        $name = trim($name);
        if (mb_strlen($name) < 3) {
            $this->stderr("Bitte den vollständigen Namen angeben\n");
            return ExitCode::DATAERR;
        }
        $liste = array_values(array_unique(array_merge(Bfv::gesperrteNamen(), [$name])));
        Yii::$app->getModule('vereine')->settings->set('tickerGesperrt', json_encode($liste, JSON_UNESCAPED_UNICODE));
        $n = 0;
        foreach (\humhub\modules\vereine\models\VereinSpiel::find()->where(['like', 'ticker', $name])->all() as $spiel) {
            $ereignisse = array_map(fn($e) => ['t' => str_ireplace($name, '–', $e['t']), 'k' => str_ireplace($name, '–', $e['k'])] + $e,
                json_decode((string)$spiel->ticker, true) ?: []);
            $spiel->updateAttributes(['ticker' => json_encode($ereignisse, JSON_UNESCAPED_UNICODE)]);
            $n++;
        }
        $this->stdout("„{$name}“ gesperrt, in $n Spielberichten entfernt (gesperrt: " . count($liste) . ")\n");
        return ExitCode::OK;
    }

    public function actionBfv($id, $bfvId)
    {
        $verein = Verein::findOne((int)$id);
        if ($verein === null || ($bfvId !== '-' && !preg_match('/^[0-9A-Z]{32}$/', $bfvId))) {
            $this->stderr("Verein nicht gefunden oder Kennung ungültig (32 Zeichen aus bfv.de/vereine/<name>/<kennung>)\n");
            return ExitCode::DATAERR;
        }
        if ($bfvId === '-') {
            foreach ($verein->mannschaften as $m) {
                $m->delete();
            }
            $verein->updateAttributes(['bfv_id' => null, 'bfv_name' => null]);
            $this->stdout("{$verein->name}: Verknüpfung mit dem BFV gelöst, Spiele gelöscht\n");
            return ExitCode::OK;
        }
        $verein->updateAttributes(['bfv_id' => $bfvId, 'spiele_quelle' => 'bfv']);
        $this->stdout("{$verein->name}: mit dem BFV verknüpft, rufe Spiele ab …\n");
        return $this->actionSpiele();
    }

    public function actionErgebnisLink($id, $url, $wo = null)
    {
        $verein = Verein::findOne((int)$id);
        if ($verein === null || $url !== '-' && !preg_match('#^https://[^\s]{4,250}$#', $url)) {
            $this->stderr("Verein nicht gefunden oder Adresse ungültig (https://…)\n");
            return ExitCode::DATAERR;
        }
        $verein->updateAttributes($url === '-' ? ['ergebnisse_url' => null, 'ergebnisse_text' => null]
            : ['ergebnisse_url' => $url, 'ergebnisse_text' => $wo ? mb_substr($wo, 0, 100) : null]);
        $this->stdout("{$verein->name}: " . ($url === '-' ? 'Link entfernt' : "Link gesetzt ($url)") . "\n");
        return ExitCode::OK;
    }

    public function actionSpielquelle($id, $quelle, $kennung = null, $name = null)
    {
        $verein = Verein::findOne((int)$id);
        $muster = ['dbb' => '/^\d{1,8}$/', 'bvv' => '/^.{3,40}$/u', 'bbv' => '/^\d{2}-\d{4}$/'];
        if ($verein === null || $quelle !== '-' && (!isset($muster[$quelle]) || !preg_match($muster[$quelle], (string)$kennung))) {
            $this->stderr("Verein nicht gefunden, Quelle unbekannt oder Kennung ungültig (dbb: Vereinsnummer, bvv: Suchbegriff, bbv: 07-0350)\n");
            return ExitCode::DATAERR;
        }
        if ($quelle === '-') {
            foreach ($verein->mannschaften as $m) {
                $m->delete();
            }
            $verein->updateAttributes(['bfv_id' => null, 'bfv_name' => null, 'spiele_quelle' => 'bfv']);
            $this->stdout("{$verein->name}: Verknüpfung gelöst, Spiele gelöscht\n");
            return ExitCode::OK;
        }
        $verein->updateAttributes(['bfv_id' => $kennung, 'spiele_quelle' => $quelle, 'bfv_name' => $name ? mb_substr($name, 0, 150) : null]);
        $this->stdout("{$verein->name}: mit " . Spielquellen::QUELLEN[$quelle]['kurz'] . " verknüpft, rufe Spiele ab …\n");
        try {
            $log = Spielquellen::abrufen($verein);
        } catch (\Throwable $e) {
            $log = ['! ' . $e->getMessage()];
        }
        $this->stdout(implode("\n", $log) . "\n");
        Yii::$app->cache->delete('ki-assistent-context-aktuell'); // Spielstände stehen im veränderlichen Teil
        return preg_grep('/^!/', $log) ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }
}
