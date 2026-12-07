<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\modules\vereinsverwaltung\components\BaseController;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\models\Buchung;
use humhub\modules\vereinsverwaltung\models\Pruefung;
use Yii;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

/** Kassenbuch (Bank + Bar), Belege, Kassenbericht nach Sphären, Jahresabschluss, Kassenprüfung */
class KasseController extends BaseController
{
    private const BELEG_TYPEN = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public function actionIndex($jahr = null, $konto = '')
    {
        $this->pruefe('kasse.lesen');
        $jahr = (int)($jahr ?: date('Y'));
        $q = Buchung::find()->where(['space_id' => $this->contentContainer->id])->andWhere(['between', 'datum', "$jahr-01-01", "$jahr-12-31"]);
        if (isset(Buchung::KONTEN[$konto])) {
            $q->andWhere(['konto' => $konto]);
        }
        $erstes = Buchung::find()->where(['space_id' => $this->contentContainer->id])->min('datum');
        $jahre = range((int)date('Y'), $erstes ? (int)substr($erstes, 0, 4) : (int)date('Y'));
        return $this->render('index', [
            'jahr' => $jahr, 'konto' => $konto, 'jahre' => $jahre,
            'buchungen' => $q->orderBy(['datum' => SORT_DESC, 'id' => SORT_DESC])->all(),
            'anfang' => $this->kasse->saldo(($jahr - 1) . '-12-31'),
            'ende' => $this->kasse->saldo("$jahr-12-31"),
            'abgeschlossen' => $this->verein->istAbgeschlossen($jahr),
            'pruefungen' => Pruefung::find()->where(['space_id' => $this->contentContainer->id, 'jahr' => $jahr])->orderBy('geprueft_am')->all(),
            'leer' => !Buchung::find()->where(['space_id' => $this->contentContainer->id])->exists(),
        ]);
    }

    public function actionBuchen()
    {
        $this->forcePostRequest();
        $this->pruefe('kasse.schreiben');
        $p = Yii::$app->request->post();
        $betrag = Geld::parse($p['betrag'] ?? '');
        if ($betrag !== null) {
            $betrag = abs($betrag) * (($p['richtung'] ?? '') === 'aus' ? -1 : 1);
        }
        $r = $this->kasse->buchen([
            'datum' => $this->datum($p['datum'] ?? ''), 'konto' => $p['konto'] ?? '', 'betrag' => $betrag, 'text' => $p['text'] ?? '',
            'partner' => $p['partner'] ?? '', 'sphaere' => $p['sphaere'] ?? '', 'kategorie' => $p['kategorie'] ?? '',
        ]);
        if (!$r instanceof Buchung) {
            Yii::$app->session->setFlash('vv-formular', $p);
            return $this->zurueck('kasse/index', [], null, $r);
        }
        $hinweis = $this->belegSpeichern($r, UploadedFile::getInstanceByName('beleg'));
        return $this->zurueck('kasse/index', ['jahr' => substr($r->datum, 0, 4)], "Gebucht: Beleg {$r->beleg_nr}." . ($hinweis ? " $hinweis" : ''));
    }

    /** Geld zwischen Bank und Barkasse (zwei Buchungen, ergebnisneutral) */
    public function actionUmbuchen()
    {
        $this->forcePostRequest();
        $this->pruefe('kasse.schreiben');
        $p = Yii::$app->request->post();
        $betrag = Geld::parse($p['betrag'] ?? '');
        $von = ($p['von'] ?? '') === 'bar' ? 'bar' : 'bank';
        $nach = $von === 'bank' ? 'bar' : 'bank';
        $datum = $this->datum($p['datum'] ?? '');
        if ($betrag === null || $betrag <= 0) {
            return $this->zurueck('kasse/index', [], null, 'Bitte einen Betrag angeben.');
        }
        $text = $von === 'bank' ? 'Barabhebung für die Kasse' : 'Bareinzahlung auf das Bankkonto';
        $a = $this->kasse->buchen(['datum' => $datum, 'konto' => $von, 'betrag' => -$betrag, 'text' => $text, 'sphaere' => 'transit', 'kategorie' => 'transit']);
        if (!$a instanceof Buchung) {
            return $this->zurueck('kasse/index', [], null, $a);
        }
        $b = $this->kasse->buchen(['datum' => $datum, 'konto' => $nach, 'betrag' => $betrag, 'text' => $text . ' (Gegenbuchung ' . $a->beleg_nr . ')', 'sphaere' => 'transit', 'kategorie' => 'transit']);
        return $this->zurueck('kasse/index', [], 'Umbuchung erfasst (' . $a->beleg_nr . ($b instanceof Buchung ? ' / ' . $b->beleg_nr : '') . ').');
    }

    public function actionStornieren()
    {
        $this->forcePostRequest();
        $this->pruefe('kasse.schreiben');
        $b = $this->finde(Yii::$app->request->post('id'));
        $r = $this->kasse->stornieren($b, trim((string)Yii::$app->request->post('grund')));
        return $r instanceof Buchung
            ? $this->zurueck('kasse/index', [], "Storniert mit Gegenbuchung {$r->beleg_nr}.")
            : $this->zurueck('kasse/index', [], null, $r);
    }

    public function actionBelegHochladen()
    {
        $this->forcePostRequest();
        $this->pruefe('kasse.schreiben');
        $b = $this->finde(Yii::$app->request->post('id'));
        if ($b->beleg_datei) {
            return $this->zurueck('kasse/index', ['jahr' => substr($b->datum, 0, 4)], null, 'Zu dieser Buchung gibt es schon einen Beleg.');
        }
        $hinweis = $this->belegSpeichern($b, UploadedFile::getInstanceByName('beleg'));
        return $this->zurueck('kasse/index', ['jahr' => substr($b->datum, 0, 4)], $hinweis ? null : 'Beleg gespeichert.', $hinweis ?: null);
    }

    public function actionBeleg($id)
    {
        $this->pruefe('kasse.lesen');
        $b = $this->finde($id);
        $pfad = $b->beleg_datei ? $this->module->belegVerzeichnis . '/' . $b->beleg_datei : null;
        if ($pfad === null || !is_file($pfad)) {
            throw new NotFoundHttpException();
        }
        $ext = strtolower(pathinfo($pfad, PATHINFO_EXTENSION));
        return Yii::$app->response->sendFile($pfad, $b->beleg_nr . '_' . ($b->beleg_name ?: 'Beleg.' . $ext), ['mimeType' => self::BELEG_TYPEN[$ext] ?? 'application/octet-stream', 'inline' => true]);
    }

    /** Beleg prüfen und ablegen; gibt Fehlertext oder '' zurück */
    private function belegSpeichern(Buchung $b, ?UploadedFile $datei): string
    {
        if ($datei === null || $datei->error === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ($datei->error !== UPLOAD_ERR_OK || $datei->size > $this->module->belegMax) {
            return 'Beleg nicht gespeichert (zu groß oder Übertragungsfehler, höchstens 10 MB).';
        }
        $ext = strtolower($datei->extension);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($datei->tempName);
        if (!isset(self::BELEG_TYPEN[$ext]) || !in_array($mime, array_unique(self::BELEG_TYPEN), true) || self::BELEG_TYPEN[$ext] !== $mime) {
            return 'Beleg nicht gespeichert: nur PDF, JPG oder PNG.';
        }
        $rel = $b->space_id . '/' . substr($b->datum, 0, 4) . '/' . $b->beleg_nr . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
        $ziel = $this->module->belegVerzeichnis . '/' . $rel;
        if (!is_dir(dirname($ziel)) && !mkdir(dirname($ziel), 0770, true) && !is_dir(dirname($ziel))) {
            return 'Beleg nicht gespeichert (Ablage nicht beschreibbar).';
        }
        if (!$datei->saveAs($ziel)) {
            return 'Beleg nicht gespeichert.';
        }
        $b->beleg_datei = $rel;
        $b->beleg_name = mb_substr(preg_replace('/[^\w.\- äöüÄÖÜß]/u', '_', $datei->name), 0, 200);
        $b->save(false);
        $this->verein->log('beleg', $b->beleg_nr);
        return '';
    }

    public function actionBericht($jahr = null)
    {
        $this->pruefe('kasse.lesen');
        $jahr = (int)($jahr ?: date('Y'));
        return $this->druck('/kasse/bericht', [
            'b' => $this->kasse->bericht($jahr),
            'pruefungen' => Pruefung::find()->where(['space_id' => $this->contentContainer->id, 'jahr' => $jahr])->orderBy('geprueft_am')->all(),
            'abgeschlossen' => $this->verein->istAbgeschlossen($jahr),
        ], "Kassenbericht $jahr");
    }

    public function actionExport($jahr = null)
    {
        $this->pruefe('kasse.lesen');
        $jahr = (int)($jahr ?: date('Y'));
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Beleg', 'Datum', 'Konto', 'Einnahme', 'Ausgabe', 'Text', 'Partner', 'Bereich', 'Kategorie', 'Storno von', 'Storniert durch', 'Beleg-Datei', 'Erfasst am'], ';', '"', '');
        $alle = Buchung::find()->where(['space_id' => $this->contentContainer->id])->andWhere(['between', 'datum', "$jahr-01-01", "$jahr-12-31"])->orderBy(['beleg_nr' => SORT_ASC])->all();
        $nr = Buchung::find()->select(['beleg_nr', 'id'])->where(['space_id' => $this->contentContainer->id])->indexBy('id')->column();
        foreach ($alle as $b) {
            $z = [$b->beleg_nr, date('d.m.Y', strtotime($b->datum)), Buchung::KONTEN[$b->konto], $b->betrag > 0 ? Geld::feld($b->betrag) : '', $b->betrag < 0 ? Geld::feld(-$b->betrag) : '',
                $b->text, $b->partner, Buchung::SPHAEREN[$b->sphaere] ?? $b->sphaere, $b->kategorieText(), $nr[$b->storno_von] ?? '', $nr[$b->storniert_durch] ?? '',
                $b->beleg_datei ? 'ja' : 'nein', date('d.m.Y H:i', strtotime($b->created_at))];
            fputcsv($fh, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : (string)$v, $z), ';', '"', '');
        }
        rewind($fh);
        $this->verein->log('kasse-export', (string)$jahr);
        return Yii::$app->response->sendContentAsFile(stream_get_contents($fh), "Kassenbuch_$jahr.csv", ['mimeType' => 'text/csv']);
    }

    public function actionAbschliessen()
    {
        $this->forcePostRequest();
        $this->pruefe('kasse.schreiben');
        $jahr = (int)Yii::$app->request->post('jahr');
        if ($jahr >= (int)date('Y')) {
            return $this->zurueck('kasse/index', ['jahr' => $jahr], null, 'Abschließen geht erst nach Ende des Geschäftsjahres.');
        }
        $this->verein->abschliessen($jahr);
        $this->verein->log('jahresabschluss', (string)$jahr);
        return $this->zurueck('kasse/index', ['jahr' => $jahr], "Geschäftsjahr $jahr abgeschlossen – keine Buchungen mehr in diesem Jahr möglich.");
    }

    public function actionPruefung()
    {
        $this->forcePostRequest();
        $this->pruefe('kasse.pruefen');
        $p = Yii::$app->request->post();
        $jahr = (int)($p['jahr'] ?? 0);
        if (!isset(Pruefung::ERGEBNIS[$p['ergebnis'] ?? '']) || $jahr < 2000) {
            return $this->zurueck('kasse/index', ['jahr' => $jahr], null, 'Bitte Ergebnis wählen.');
        }
        $pr = new Pruefung([
            'space_id' => $this->contentContainer->id, 'jahr' => $jahr, 'geprueft_am' => $this->datum($p['geprueft_am'] ?? '', date('Y-m-d')),
            'pruefer' => mb_substr(trim((string)($p['pruefer'] ?? '')) ?: Yii::$app->user->getIdentity()->displayName, 0, 255),
            'ergebnis' => $p['ergebnis'], 'bericht' => mb_substr(trim((string)($p['bericht'] ?? '')), 0, 10000) ?: null,
            'created_at' => date('Y-m-d H:i:s'), 'created_by' => Yii::$app->user->id,
        ]);
        $pr->save(false);
        $this->verein->log('kassenpruefung', "$jahr: " . Pruefung::ERGEBNIS[$pr->ergebnis]);
        return $this->zurueck('kasse/index', ['jahr' => $jahr], 'Prüfvermerk gespeichert.');
    }

    private function finde($id): Buchung
    {
        $b = Buchung::findOne(['id' => (int)$id, 'space_id' => $this->contentContainer->id]);
        if ($b === null) {
            throw new NotFoundHttpException();
        }
        return $b;
    }
}
