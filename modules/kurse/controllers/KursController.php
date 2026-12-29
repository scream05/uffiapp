<?php

namespace humhub\modules\kurse\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\kurse\components\Anhang;
use humhub\modules\kurse\components\Dienst;
use humhub\modules\kurse\models\Anmeldung;
use humhub\modules\kurse\models\Kurs;
use humhub\modules\kurse\models\KursVerein;
use humhub\modules\kurse\Module;
use humhub\modules\vereine\models\Verein;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

/**
 * Kursliste, Kursseite und Verwaltung (anlegen, bearbeiten, Teilnehmerliste, Export, Rundmail, Absage).
 *
 * @property Module $module
 */
class KursController extends ContentContainerController
{
    protected function getAccessRules()
    {
        return [['login' => ['create', 'edit', 'kopieren', 'loeschen', 'veroeffentlichen', 'absagen', 'teilnehmer', 'export', 'rundmail', 'verschieben', 'freigabe', 'einstellungen']]];
    }

    public function beforeAction($action)
    {
        Yii::$app->response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        return parent::beforeAction($action);
    }

    public function actionIndex()
    {
        if (!$this->module->kannSehen()) {
            throw new NotFoundHttpException();
        }
        $eigene = Module::eigeneVereine();
        $verwaltung = [];
        foreach ($eigene as $verein) {
            $verwaltung[] = [
                'verein' => $verein,
                'kurse' => Kurs::find()->where(['verein_id' => $verein->id])->orderBy(['beginn' => SORT_DESC])->limit(500)->all(),
            ];
        }
        return $this->render('index', [
            'kurse' => Module::sichtbareKurse(),
            'verwaltung' => $verwaltung,
            'oeffentlich' => $this->module->isOeffentlich(),
        ]);
    }

    public function actionView($id)
    {
        $kurs = $this->findKurs($id);
        $verwalten = Module::kannVerwalten($kurs->verein_id);
        if (!$verwalten && (!$this->module->kannSehen() || $kurs->status === Kurs::STATUS_ENTWURF || !Module::istFreigeschaltet($kurs->verein_id))) {
            throw new NotFoundHttpException();
        }
        return $this->render('view', ['kurs' => $kurs, 'verwalten' => $verwalten]);
    }

    public function actionDatenschutz($id)
    {
        return $this->render('datenschutz', ['kurs' => $this->findKurs($id)]);
    }

    public function actionCreate($verein)
    {
        $verein = Verein::findOne((int)$verein);
        if (!$verein || !Module::kannVerwalten($verein->id)) {
            throw new ForbiddenHttpException(Yii::t('KurseModule.base', 'Kurse dieses Vereins darfst du nicht verwalten.'));
        }
        // Vorschläge aus dem letzten Kurs des Vereins übernehmen
        $letzter = Kurs::find()->where(['verein_id' => $verein->id])->orderBy(['id' => SORT_DESC])->one();
        $kurs = new Kurs([
            'verein_id' => $verein->id,
            'kontakt_email' => $letzter->kontakt_email ?? ($verein->email ?: Yii::$app->user->identity->email),
            'zahlart_bar' => $letzter->zahlart_bar ?? true,
            'zahlart_ueberweisung' => $letzter->zahlart_ueberweisung ?? true,
            'kontoinhaber' => $letzter->kontoinhaber ?? $verein->name,
            'iban' => $letzter->iban ?? null,
            'ort' => $letzter->ort ?? null,
            'bedingungen' => $letzter->bedingungen ?? null,
            'zahlungsfrist_tage' => $letzter->zahlungsfrist_tage ?? 14,
            'erinnerung_tage' => $letzter->erinnerung_tage ?? 3,
            'plaetze' => $letzter->plaetze ?? 10,
        ]);
        return $this->bearbeiten($kurs);
    }

    public function actionEdit($id)
    {
        return $this->bearbeiten($this->kursZumVerwalten($id));
    }

    private function bearbeiten(Kurs $kurs)
    {
        $neu = $kurs->isNewRecord;
        $plaetzeVorher = $kurs->plaetze;
        $beginnVorher = $kurs->beginn;
        if ($kurs->load(Yii::$app->request->post())) {
            $kurs->verein_id = $kurs->getOldAttribute('verein_id') ?? $kurs->verein_id;
            if ($kurs->save()) {
                if (!$neu && $kurs->beginn > $beginnVorher) {
                    // Kurs verschoben: zum neuen Termin wieder erinnern
                    Anmeldung::updateAll(['erinnerung_am' => null], ['kurs_id' => $kurs->id, 'status' => Anmeldung::STATUS_PLATZ]);
                }
                if (!$neu && $kurs->plaetze > $plaetzeVorher) {
                    $nach = Dienst::nachruecken($kurs);
                    if ($nach) {
                        $this->view->info(Yii::t('KurseModule.base', 'Von der Warteliste nachgerückt und per Mail informiert: {n}', ['n' => count($nach)]));
                    }
                }
                $this->view->saved();
                return $this->redirect($kurs->getUrl());
            }
        }
        return $this->render('edit', ['kurs' => $kurs]);
    }

    public function actionVeroeffentlichen($id)
    {
        $this->forcePostRequest();
        $kurs = $this->kursZumVerwalten($id);
        if ($kurs->status === Kurs::STATUS_ENTWURF) {
            $kurs->status = Kurs::STATUS_OFFEN;
            $kurs->save(false);
            Dienst::nachruecken($kurs); // im Entwurf von Hand auf die Warteliste Gesetzte
            $this->view->success($kurs->anmeldung_ab
                ? Yii::t('KurseModule.base', 'Der Kurs ist jetzt sichtbar, die Anmeldung startet zur eingestellten Zeit.')
                : Yii::t('KurseModule.base', 'Der Kurs ist jetzt sichtbar und die Anmeldung ist offen.'));
        }
        return $this->redirect($kurs->getUrl());
    }

    public function actionKopieren($id)
    {
        $this->forcePostRequest();
        $alt = $this->kursZumVerwalten($id);
        $kurs = new Kurs();
        $kurs->setAttributes($alt->getAttributes(null, ['id', 'status', 'absage_grund', 'erinnerung_am', 'created_at', 'created_by', 'updated_at', 'updated_by']), false);
        $kurs->status = Kurs::STATUS_ENTWURF;
        $kurs->titel = mb_substr(Yii::t('KurseModule.base', '{titel} (Kopie)', ['titel' => $alt->titel]), 0, 150);
        $kurs->save(false);
        $this->view->info(Yii::t('KurseModule.base', 'Kopie angelegt. Bitte Termine und Anmeldezeitraum anpassen.'));
        return $this->redirect($kurs->createUrl('/kurse/kurs/edit', ['id' => $kurs->id]));
    }

    public function actionLoeschen($id)
    {
        $this->forcePostRequest();
        $kurs = $this->kursZumVerwalten($id);
        if (Anmeldung::find()->where(['kurs_id' => $kurs->id])->andWhere(['!=', 'status', Anmeldung::STATUS_UNBESTAETIGT])->exists()) {
            $this->view->error(Yii::t('KurseModule.base', 'Für diesen Kurs gibt es schon Anmeldungen. Bitte stattdessen absagen.'));
            return $this->redirect($kurs->getUrl());
        }
        $kurs->delete();
        $this->view->success(Yii::t('KurseModule.base', 'Kurs gelöscht.'));
        return $this->redirect($this->contentContainer->createUrl('/kurse/kurs/index'));
    }

    public function actionAbsagen($id)
    {
        $kurs = $this->kursZumVerwalten($id);
        if (Yii::$app->request->isPost) {
            $ohneMail = [];
            $n = Dienst::absagen($kurs, trim((string)Yii::$app->request->post('grund', '')), $ohneMail);
            if ($ohneMail) {
                $this->view->error(Yii::t('KurseModule.base', 'Nicht per Mail erreicht, bitte anrufen: {namen}', ['namen' => implode(', ', $ohneMail)]));
            }
            $this->view->success(Yii::t('KurseModule.base', 'Kurs abgesagt. Verschickte Mails: {n}', ['n' => $n]));
            return $this->redirect($kurs->getUrl());
        }
        return $this->render('absagen', ['kurs' => $kurs,
            'betroffen' => Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE]])->count()]);
    }

    public function actionTeilnehmer($id, $liste = 'platz')
    {
        $kurs = $this->kursZumVerwalten($id);
        $listen = ['platz' => Yii::t('KurseModule.base', 'Teilnehmer'), 'warteliste' => Yii::t('KurseModule.base', 'Warteliste'),
            'unbestaetigt' => Yii::t('KurseModule.base', 'Unbestätigt'), 'storniert' => Yii::t('KurseModule.base', 'Abgemeldet')];
        if (!isset($listen[$liste])) {
            $liste = 'platz';
        }
        $order = $liste === Anmeldung::STATUS_PLATZ ? ['kind_nachname' => SORT_ASC, 'kind_vorname' => SORT_ASC]
            : ($liste === Anmeldung::STATUS_WARTELISTE ? Anmeldung::wartelisteOrdnung() : ['created_at' => SORT_DESC]);
        $zahlen = [];
        foreach (array_keys($listen) as $s) {
            $zahlen[$s] = $kurs->zaehle($s);
        }
        $herkunft = Anmeldung::find()->select('verschoben_aus')->distinct()->where(['kurs_id' => $kurs->id])->andWhere(['not', ['verschoben_aus' => null]])->column();
        return $this->render('teilnehmer', [
            'herkunft' => $herkunft ? Kurs::find()->select(['titel', 'id'])->where(['id' => $herkunft])->indexBy('id')->column() : [],
            'kurs' => $kurs,
            'liste' => $liste,
            'listen' => $listen,
            'zahlen' => $zahlen,
            'anmeldungen' => Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => $liste])->orderBy($order)->all(),
            'offenBetrag' => (float)Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => Anmeldung::STATUS_PLATZ, 'bezahlt_am' => null])->sum('betrag'),
        ]);
    }

    /** CSV für Excel (Semikolon, UTF-8 mit BOM): Teilnehmer und Warteliste. Spalten und Werte bewusst deutsch (Vereinsarbeit, Weiterverarbeitung) */
    public function actionExport($id)
    {
        $kurs = $this->kursZumVerwalten($id);
        $zeilen = [['Status', 'Nr.', 'Vorname', 'Nachname', 'Geburtsdatum', 'Alter bei Beginn', 'Schwimmstand', 'Erziehungsberechtigte/r',
            'E-Mail', 'Telefon', 'Notfall-Telefon', 'Mitglied', 'Zahlart', 'Betrag', 'Bezahlt am', 'Notiz', 'Bestätigt am']];
        $q = Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE]])
            ->orderBy([new \yii\db\Expression("status = 'warteliste'"), 'kind_nachname' => SORT_ASC]);
        foreach ($q->all() as $a) {
            $zeilen[] = [
                $a->status === Anmeldung::STATUS_PLATZ ? 'Teilnehmer' : 'Warteliste ' . $a->getWartelistenPosition(),
                $a->getNummer(), $a->kind_vorname, $a->kind_nachname,
                $a->kind_geburtsdatum ? date('d.m.Y', strtotime($a->kind_geburtsdatum)) : '', $a->getAlterText(),
                $a->schwimmstand, $a->eltern_name, $a->email, $a->telefon, $a->notfall_telefon, $a->mitglied ? 'ja' : 'nein',
                $a->zahlart === Anmeldung::ZAHLART_BAR ? 'bar' : ($a->zahlart ? 'Überweisung' : ''),
                $a->betrag !== null ? number_format((float)$a->betrag, 2, ',', '') : '',
                $a->bezahlt_am ? date('d.m.Y', strtotime($a->bezahlt_am)) : '', $a->notiz,
                $a->bestaetigt_am ? date('d.m.Y H:i', strtotime($a->bestaetigt_am)) : '',
            ];
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach ($zeilen as $z) {
            // Formel-Injektion in Excel verhindern
            fputcsv($fh, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : (string)$v, $z), ';', '"', '');
        }
        rewind($fh);
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', $kurs->titel) . '_' . $kurs->beginn . '.csv';
        return Yii::$app->response->sendContentAsFile(stream_get_contents($fh), $name, ['mimeType' => 'text/csv']);
    }

    public function actionRundmail($id)
    {
        $kurs = $this->kursZumVerwalten($id);
        $betreff = trim((string)Yii::$app->request->post('betreff', $kurs->titel . ': '));
        $nachricht = trim((string)Yii::$app->request->post('nachricht', ''));
        $an = Yii::$app->request->post('an', 'platz');
        if (Yii::$app->request->isPost) {
            [$anhaenge, $fehler] = Anhang::pruefen(UploadedFile::getInstancesByName('anhang'));
            if ($betreff === '' || $nachricht === '') {
                $fehler = Yii::t('KurseModule.base', 'Bitte Betreff und Nachricht ausfüllen.');
            }
            // Mit Anhang sendet das Formular per fetch (siehe views/kurs/rundmail.php) und erwartet JSON
            $fetch = Yii::$app->request->isAjax && !Yii::$app->request->isPjax;
            if ($fehler !== null) {
                if ($fetch) {
                    return $this->asJson(['fehler' => $fehler]);
                }
                $this->view->error($fehler);
            } else {
                // Mit Anhang dauert der Versand länger: auch zu Ende bringen, wenn der Browser nicht mehr wartet
                ignore_user_abort(true);
                $status = self::rundmailStatus($an);
                $n = 0;
                foreach (Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => $status])->andWhere(['not', ['email' => null]])->all() as $a) {
                    $n += Dienst::mailRundmail($a, $betreff, $nachricht, $anhaenge) ? 1 : 0;
                }
                $this->view->success(Yii::t('KurseModule.base', 'Verschickte Mails: {n}', ['n' => $n]));
                $ziel = $kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $kurs->id]);
                return $fetch ? $this->asJson(['url' => $ziel]) : $this->redirect($ziel);
            }
        }
        $anzahl = [];
        foreach (['platz', 'warteliste', 'alle'] as $wer) {
            $anzahl[$wer] = (int)Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => self::rundmailStatus($wer)])
                ->andWhere(['not', ['email' => null]])->count();
        }
        return $this->render('rundmail', ['kurs' => $kurs, 'betreff' => $betreff, 'nachricht' => $nachricht, 'an' => $an, 'anzahl' => $anzahl]);
    }

    /** Teilnehmer (und Wartende) in andere Kurse des Vereins verschieben: Kurse wählen → Platz/Warteliste festlegen → ausführen */
    public function actionVerschieben($id)
    {
        $kurs = $this->kursZumVerwalten($id);
        $request = Yii::$app->request;
        $ziele = $kurs->istVorbei() ? [] : Dienst::verschiebeZiele($kurs);
        // Teilnehmer zuerst, Wartende in ihrer Reihenfolge – so werden auch die Plätze vorgeschlagen
        $anmeldungen = array_merge(...array_map(fn($s) => Anmeldung::find()->where(['kurs_id' => $kurs->id, 'status' => $s, 'anonymisiert_am' => null])
            ->orderBy($s === Anmeldung::STATUS_PLATZ ? ['kind_nachname' => SORT_ASC, 'kind_vorname' => SORT_ASC] : Anmeldung::wartelisteOrdnung())->all(),
            [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE]));
        $ziel = (array)$request->post('ziel', []);
        $alsPost = (array)$request->post('als', []);
        $nachricht = mb_substr(trim((string)$request->post('nachricht', '')), 0, 2000);
        $wahl = $als = $namen = [];
        foreach ($anmeldungen as $a) {
            $z = is_scalar($ziel[$a->id] ?? null) ? (int)$ziel[$a->id] : 0;
            if (isset($ziele[$z])) {
                $wahl[$a->id] = $z;
                $namen[$a->id] = $a->getKindName();
            }
            if (in_array($alsPost[$a->id] ?? null, [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE], true)) {
                $als[$a->id] = $alsPost[$a->id];
            }
        }
        $schritt = 1;
        if ($request->isPost && $request->post('zurueck') === null) {
            $doppelt = array_filter($anmeldungen, fn($a) => isset($wahl[$a->id]) && Dienst::schonImKurs($a, $ziele[$wahl[$a->id]]));
            if (!$wahl) {
                $this->view->error(Yii::t('KurseModule.base', 'Bitte bei mindestens einem Kind einen neuen Kurs wählen.'));
            } elseif ($doppelt) {
                $a = reset($doppelt);
                $this->view->error(Yii::t('KurseModule.base', '{kind} ist im Kurs „{kurs}“ schon angemeldet.', ['kind' => $a->getKindName(), 'kurs' => $ziele[$wahl[$a->id]]->titel]));
            } else {
                $schritt = 2;
                // Ausführen nur, wenn die Seite denselben Stand zeigte: jedes gewählte Kind noch da und eingeteilt
                if ($request->post('schritt') === 'ausfuehren') {
                    if (array_diff_key(array_filter($ziel), $wahl) || array_diff_key($wahl, $als)) {
                        $this->view->error(Yii::t('KurseModule.base', 'Die Teilnehmerliste hat sich inzwischen geändert. Bitte noch einmal auswählen.'));
                        $schritt = 1;
                    } else {
                        $plan = [];
                        foreach ($wahl as $aid => $z) {
                            $plan[$aid] = [$z, $als[$aid]];
                        }
                        try {
                            return $this->verschoben($kurs, Dienst::verschieben($kurs, $plan, array_map('intval', array_filter((array)$request->post('frei', []), 'is_scalar')), $nachricht));
                        } catch (\DomainException $e) {
                            $this->view->error($e->getMessage());
                        }
                    }
                }
            }
        }
        // Vorschlag: freie Plätze der Reihe nach, der Rest auf die Warteliste
        $vergeben = [];
        foreach ($wahl as $aid => $z) {
            if (($als[$aid] ?? null) === Anmeldung::STATUS_PLATZ) {
                $vergeben[$z] = ($vergeben[$z] ?? 0) + 1;
            }
        }
        foreach (array_diff_key($wahl, $als) as $aid => $z) {
            $passt = ($vergeben[$z] ?? 0) < $ziele[$z]->freiePlaetze();
            $als[$aid] = $passt ? Anmeldung::STATUS_PLATZ : Anmeldung::STATUS_WARTELISTE;
            $vergeben[$z] = ($vergeben[$z] ?? 0) + ($passt ? 1 : 0);
        }
        return $this->render('verschieben', ['kurs' => $kurs, 'ziele' => $ziele, 'anmeldungen' => $anmeldungen, 'wahl' => $wahl, 'als' => $als,
            'nachricht' => $nachricht, 'schritt' => $schritt]);
    }

    private function verschoben(Kurs $kurs, array $e)
    {
        $probleme = [];
        if ($e['ohneMail']) {
            $probleme[] = Yii::t('KurseModule.base', 'Nicht per Mail erreicht, bitte anrufen: {namen}', ['namen' => implode(', ', $e['ohneMail'])]);
        }
        if ($e['klaeren']) {
            $probleme[] = Yii::t('KurseModule.base', 'Kursgebühr bitte klären: {namen}', ['namen' => implode(', ', $e['klaeren'])]);
        }
        $text = Yii::t('KurseModule.base', 'Verschoben: {n}. Verschickte Mails: {mails}.', ['n' => $e['verschoben'], 'mails' => $e['mails']]);
        if ($e['nachgerueckt']) {
            $text .= ' ' . Yii::t('KurseModule.base', 'Von der Warteliste nachgerückt und per Mail informiert: {n}', ['n' => $e['nachgerueckt']]);
        }
        // Nur eine Meldung je Seite wird angezeigt: Probleme gehen vor, das Ergebnis steht dann mit dabei
        $probleme ? $this->view->error($text . ' ' . implode(' ', $probleme)) : $this->view->success($text);
        return $this->redirect($kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $kurs->id]));
    }

    /** Empfänger der Rundmail: platz = Teilnehmer, warteliste = nur Warteliste, alle = beides */
    private static function rundmailStatus($an): array
    {
        return match ($an) {
            'warteliste' => [Anmeldung::STATUS_WARTELISTE],
            'alle' => [Anmeldung::STATUS_PLATZ, Anmeldung::STATUS_WARTELISTE],
            default => [Anmeldung::STATUS_PLATZ],
        };
    }

    /** Verwalter: Einstellungen des Vereins (Link zum Aufnahmeantrag, Impressum) */
    public function actionEinstellungen($verein)
    {
        $verein = Verein::findOne((int)$verein);
        if (!$verein || !Module::kannVerwalten($verein->id)) {
            throw new ForbiddenHttpException(Yii::t('KurseModule.base', 'Kurse dieses Vereins darfst du nicht verwalten.'));
        }
        $kv = KursVerein::findOne($verein->id);
        if (!$kv) {
            throw new NotFoundHttpException();
        }
        if ($kv->load(Yii::$app->request->post()) && $kv->save(true, ['mitglied_url', 'impressum_url'])) {
            KursVerein::cacheLeeren();
            $this->view->saved();
            return $this->redirect($this->contentContainer->createUrl('/kurse/kurs/index'));
        }
        return $this->render('einstellungen', ['kv' => $kv, 'verein' => $verein]);
    }

    /** Admin: Verein für das Kursmodul freischalten oder sperren */
    public function actionFreigabe($verein)
    {
        $this->forcePostRequest();
        if (!Module::isAdmin()) {
            throw new ForbiddenHttpException();
        }
        $verein = Verein::findOne((int)$verein);
        if (!$verein) {
            throw new NotFoundHttpException();
        }
        $row = KursVerein::findOne($verein->id);
        $merken = 'freigabe-' . $verein->id;
        if ($row) {
            // Adresse, Farbe und Links der Kursseite für ein späteres Entsperren aufheben
            $this->module->settings->set($merken, json_encode($row->getAttributes(null, ['verein_id', 'created_at', 'created_by'])));
            $row->delete();
            $this->view->info(Yii::t('KurseModule.base', 'Kursmodul für {verein} gesperrt. Bestehende Kurse bleiben gespeichert, sind aber nicht mehr sichtbar.', ['verein' => $verein->name]));
        } else {
            $row = new KursVerein(['verein_id' => $verein->id, 'created_at' => date('Y-m-d H:i:s'), 'created_by' => Yii::$app->user->id]);
            $row->setAttributes((array)json_decode((string)$this->module->settings->get($merken), true), false);
            $row->save(false);
            $this->view->success(Yii::t('KurseModule.base', 'Kursmodul für {verein} freigeschaltet. Die bestätigten Verwalter des Vereins können jetzt Kurse anlegen.', ['verein' => $verein->name]));
        }
        return $this->redirect($verein->getUrl());
    }

    private function findKurs($id): Kurs
    {
        $kurs = Kurs::findOne((int)$id);
        if (!$kurs) {
            throw new NotFoundHttpException(Yii::t('KurseModule.base', 'Kurs nicht gefunden.'));
        }
        return $kurs;
    }

    private function kursZumVerwalten($id): Kurs
    {
        $kurs = $this->findKurs($id);
        if (!Module::kannVerwalten($kurs->verein_id)) {
            throw new ForbiddenHttpException(Yii::t('KurseModule.base', 'Diesen Kurs darfst du nicht verwalten.'));
        }
        return $kurs;
    }
}
