<?php

namespace humhub\modules\nachbarn\commands;

use humhub\modules\nachbarn\components\Abruf;
use yii\console\Controller;
use yii\console\ExitCode;
use Yii;

class NachbarnController extends Controller
{
    /** Stündlich per Crontab: Neuigkeiten und Termine aller Gemeinden abrufen. Mit 1 = Probelauf ohne Speichern. */
    public function actionAbrufen($probelauf = 0)
    {
        $mutex = Yii::$app->mutex;
        if (!$mutex->acquire('nachbarn-abruf')) {
            $this->stdout(date('Y-m-d H:i:s') . ": läuft schon\n");
            return ExitCode::OK;
        }
        try {
            $abruf = new Abruf(Yii::$app->getModule('nachbarn'), (bool)$probelauf);
            $r = $abruf->alle();
            foreach ($abruf->protokoll as $zeile) {
                $this->stdout("  $zeile\n");
            }
            $this->stdout(sprintf("%s: %d neu, %d geändert, %d Fehler%s\n", date('Y-m-d H:i:s'),
                $r['neu'], $r['geaendert'], $r['fehler'], $probelauf ? ' (Probelauf)' : ''));
            return $r['fehler'] ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
        } finally {
            $mutex->release('nachbarn-abruf');
        }
    }
}
