<?php

namespace humhub\modules\mitteilungsblatt\commands;

use humhub\modules\mitteilungsblatt\components\Abruf;
use humhub\modules\mitteilungsblatt\components\Bekanntmachungen;
use humhub\modules\mitteilungsblatt\models\Ausgabe;
use humhub\modules\mitteilungsblatt\models\Bekanntmachung;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Crontab: /app/yii mitteilungsblatt/abrufen  (neue Ausgaben von uffenheim.de, eine Logzeile je Lauf)
 */
class MitteilungsblattController extends Controller
{
    /** @param int $probelauf 1 = nur anzeigen, was auf uffenheim.de steht */
    public function actionAbrufen($probelauf = 0)
    {
        $module = Yii::$app->getModule('mitteilungsblatt');
        try {
            [$neu, $aktualisiert, $geloescht] = (new Abruf($module, fn($s) => $this->stdout($s)))->holen((bool)$probelauf);
        } catch (\Throwable $e) {
            $this->stderr(date('Y-m-d H:i') . ' Mitteilungsblatt: ' . $e->getMessage() . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
        if (!$probelauf) {
            $this->stdout(date('Y-m-d H:i') . " Mitteilungsblatt: $neu neu, $aktualisiert aktualisiert, $geloescht gelöscht, "
                . Ausgabe::find()->count() . " im Archiv\n");
        }
        return ExitCode::OK;
    }

    /**
     * Ältere Ausgaben aus einem Ordner im Container übernehmen (ohne Beiträge im Stream), z. B. aus der Wayback Machine.
     * Optional quellen.json im Ordner: {"datei.pdf": "Herkunfts-URL"} für den Link „Original“.
     * @param string $ordner Ordner mit PDF-Dateien
     * @param int $probelauf 1 = nur erkennen, nichts speichern
     */
    public function actionEinlesen($ordner, $probelauf = 0)
    {
        $quellen = json_decode((string)@file_get_contents("$ordner/quellen.json"), true) ?: [];
        $abruf = new Abruf(Yii::$app->getModule('mitteilungsblatt'), fn($s) => $this->stdout($s));
        $dateien = glob("$ordner/*.pdf");
        foreach ($dateien as $datei) {
            try {
                $zeile = $abruf->einlesen($datei, $quellen[basename($datei)] ?? '', (bool)$probelauf);
            } catch (\Throwable $e) {
                $zeile = '! ' . basename($datei) . ': ' . $e->getMessage();
            }
            $this->stdout($zeile . "\n");
        }
        $this->stdout(count($dateien) . ' Dateien, ' . Ausgabe::find()->count() . " Ausgaben im Archiv\n");
        return ExitCode::OK;
    }

    /**
     * Für alle Mitglieder freigeben (1) oder nur für Admins (0). Ohne Angabe: Stand anzeigen.
     * Mit Freigabe bekommen neue Ausgaben einen Beitrag im Space; die neueste vorhandene mit „beitrag“ nachholen.
     */
    public function actionFreigeben($an = null)
    {
        $module = Yii::$app->getModule('mitteilungsblatt');
        if ($an !== null) {
            $module->settings->set('freigegeben', $an ? 1 : 0);
        }
        $this->stdout('Mitteilungsblatt ' . ($module->istFreigegeben() ? 'für alle Mitglieder freigegeben' : 'nur für Admins') . "\n");
        return ExitCode::OK;
    }

    /**
     * Amtliche Bekanntmachungen auslesen (Claude): ohne Angabe nur Ausgaben, die noch nicht durchgesehen sind,
     * sonst ein Jahr (2026), eine Ausgabe (2026/17) oder „alle“ (auch schon durchgesehene neu).
     * @param int $probelauf 1 = nur anzeigen, nichts speichern
     */
    public function actionBekanntmachungen($auswahl = null, $probelauf = 0)
    {
        $query = Ausgabe::find()->orderBy(['jahr' => SORT_ASC, 'nr' => SORT_ASC]);
        if ($auswahl === null) {
            $query->where(['bm_geprueft' => null]);
        } elseif (preg_match('#^(\d{4})/(\d+)$#', $auswahl, $m)) {
            $query->where(['jahr' => (int)$m[1], 'nr' => (int)$m[2]]);
        } elseif (preg_match('/^\d{4}$/', $auswahl)) {
            $query->where(['jahr' => (int)$auswahl]);
        } elseif ($auswahl !== 'alle') {
            $this->stderr("Auswahl: leer, Jahr (2026), Ausgabe (2026/17) oder „alle“\n");
            return ExitCode::USAGE;
        }
        $in = $out = $anzahl = 0;
        foreach ($query->all() as $a) {
            try {
                [$liste, $i, $o] = Bekanntmachungen::auslesen($a, (bool)$probelauf);
            } catch (\Throwable $e) {
                $this->stdout("! {$a->titel}: {$e->getMessage()}\n");
                continue;
            }
            $in += $i;
            $out += $o;
            $anzahl += count($liste);
            $this->stdout("{$a->titel} vom {$a->datum}: " . count($liste) . "\n");
            foreach ($liste as $e) {
                $this->stdout("  S. {$e['seite']} [{$e['art']}] {$e['titel']}" . ($e['stelle'] ? " – {$e['stelle']}" : '')
                    . ($e['frist_bis'] ? " (Frist {$e['frist_bis']}: {$e['frist_text']})" : '') . ($e['personenbezug'] ? ' [Personen]' : '') . "\n");
            }
        }
        $this->stdout("$anzahl Bekanntmachungen, $in Eingabe- / $out Ausgabe-Tokens\n");
        return ExitCode::OK;
    }

    /** Seite „Bekanntmachungen“ für alle freigeben (1) oder nur für Admins (0). Ohne Angabe: Stand anzeigen. */
    public function actionBekanntmachungenFreigeben($an = null)
    {
        $module = Yii::$app->getModule('mitteilungsblatt');
        if ($an !== null) {
            $module->settings->set('bekanntmachungen_frei', $an ? 1 : 0);
        }
        $this->stdout('Bekanntmachungen ' . ($module->bekanntmachungenFrei() ? 'für alle sichtbar' : 'nur für Admins')
            . ', ' . Bekanntmachung::find()->count() . " im Verzeichnis\n");
        return ExitCode::OK;
    }

    /**
     * Falsch erkannte Bekanntmachung aus der Übersicht nehmen (1) oder wieder zeigen (0); in der App über „Bearbeiten“ (Admins).
     * Die Nummer steht in der Adresse des Eintrags (#bm-<id>).
     */
    public function actionBekanntmachungAusblenden($id, $aus = 1)
    {
        $b = Bekanntmachung::findOne((int)$id);
        if ($b === null) {
            $this->stderr("Bekanntmachung nicht gefunden\n");
            return ExitCode::DATAERR;
        }
        $b->updateAttributes(['ausgeblendet' => $aus ? 1 : 0]);
        $this->stdout(($aus ? 'ausgeblendet: ' : 'sichtbar: ') . $b->titel . "\n");
        return ExitCode::OK;
    }

    /** Beitrag im Space zur neuesten Ausgabe (falls es noch keinen gibt) */
    public function actionBeitrag()
    {
        $a = Ausgabe::find()->orderBy(['jahr' => SORT_DESC, 'nr' => SORT_DESC])->one();
        if ($a === null || $a->post_id) {
            $this->stdout($a ? "Beitrag zu {$a->titel} gibt es schon\n" : "Keine Ausgabe im Archiv\n");
            return ExitCode::OK;
        }
        (new Abruf(Yii::$app->getModule('mitteilungsblatt'), fn($s) => $this->stdout($s)))->beitrag($a);
        $this->stdout($a->post_id ? "Beitrag zu {$a->titel} angelegt\n" : '');
        return ExitCode::OK;
    }
}
