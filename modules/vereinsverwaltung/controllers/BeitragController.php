<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\modules\vereinsverwaltung\components\BaseController;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Sepa;
use humhub\modules\vereinsverwaltung\models\Buchung;
use humhub\modules\vereinsverwaltung\models\Forderung;
use humhub\modules\vereinsverwaltung\models\Lastschrift;
use Yii;
use yii\web\NotFoundHttpException;

/** Beiträge: Sollstellung, Zahlungseingang, Erinnerung, SEPA-Lastschrift (Vorabinformation + XML), Rücklastschrift */
class BeitragController extends BaseController
{
    public function actionIndex($jahr = null, $status = '')
    {
        $this->pruefe('beitraege.lesen');
        $jahr = (int)($jahr ?: date('Y'));
        $q = Forderung::find()->alias('f')->innerJoinWith('mitglied m')->where(['f.space_id' => $this->contentContainer->id]);
        if ($status === 'offen') {
            $q->andWhere(['f.status' => ['offen', 'lastschrift']]);
        } else {
            $q->andWhere(['f.jahr' => $jahr]);
        }
        $forderungen = $q->orderBy(['f.jahr' => SORT_DESC, 'm.nachname' => SORT_ASC, 'm.organisation' => SORT_ASC])->all();
        $jahre = Forderung::find()->select('jahr')->distinct()->where(['space_id' => $this->contentContainer->id])->orderBy(['jahr' => SORT_DESC])->column();
        return $this->render('index', [
            'jahr' => $jahr, 'status' => $status, 'forderungen' => $forderungen,
            'jahre' => array_unique(array_merge([(int)date('Y') + 1, (int)date('Y')], array_map('intval', $jahre))),
            'probe' => $this->rechte->darf('beitraege.schreiben') ? $this->kasse->beitraegeAnlegen($jahr, true) : [],
            'lastschriften' => Lastschrift::find()->where(['space_id' => $this->contentContainer->id])->orderBy(['id' => SORT_DESC])->limit(10)->all(),
            'sepaFehlt' => $this->verein->sepaFehlt(),
        ]);
    }

    public function actionAnlegen()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $jahr = (int)Yii::$app->request->post('jahr');
        if ($jahr < 2000 || $jahr > (int)date('Y') + 1) {
            return $this->zurueck('beitrag/index', [], null, 'Ungültiges Jahr.');
        }
        $neu = $this->kasse->beitraegeAnlegen($jahr);
        return $this->zurueck('beitrag/index', ['jahr' => $jahr], count($neu) . " Beiträge für $jahr angelegt.");
    }

    public function actionZahlung()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $this->pruefe('kasse.schreiben');
        $f = $this->finde(Yii::$app->request->post('id'));
        $datum = $this->datum(Yii::$app->request->post('datum'), date('Y-m-d'));
        $r = $this->kasse->zahlungErfassen($f, $datum, Yii::$app->request->post('konto') === 'bar' ? 'bar' : 'bank');
        return $r instanceof Buchung
            ? $this->zurueck('beitrag/index', ['jahr' => $f->jahr], "Zahlung gebucht (Beleg {$r->beleg_nr}).")
            : $this->zurueck('beitrag/index', ['jahr' => $f->jahr], null, $r);
    }

    public function actionErlassen()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $f = $this->finde(Yii::$app->request->post('id'));
        if ($f->status !== 'offen') {
            return $this->zurueck('beitrag/index', ['jahr' => $f->jahr], null, 'Nur offene Beiträge können erlassen werden.');
        }
        $grund = trim((string)Yii::$app->request->post('grund'));
        $f->status = 'erlassen';
        $f->notiz = mb_substr('Erlassen' . ($grund !== '' ? ': ' . $grund : ''), 0, 255);
        $f->updated_at = date('Y-m-d H:i:s');
        $f->save(false);
        $this->verein->log('beitrag-erlassen', "Nr. {$f->mitglied->nr}, {$f->jahr}, " . Geld::format($f->betrag) . ($grund !== '' ? ", $grund" : ''));
        return $this->zurueck('beitrag/index', ['jahr' => $f->jahr], 'Beitrag erlassen (Vorstandsbeschluss nach § 7 Abs. 2 der Satzung festhalten).');
    }

    public function actionBetrag()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $f = $this->finde(Yii::$app->request->post('id'));
        $b = Geld::parse(Yii::$app->request->post('betrag'));
        if ($f->status !== 'offen' || $b === null || $b <= 0) {
            return $this->zurueck('beitrag/index', ['jahr' => $f->jahr], null, 'Betrag kann nur bei offenen Beiträgen und mit gültigem Wert geändert werden.');
        }
        $this->verein->log('beitrag-betrag', "Nr. {$f->mitglied->nr}, {$f->jahr}: " . Geld::format($f->betrag) . ' → ' . Geld::format($b));
        $f->betrag = $b;
        $f->updated_at = date('Y-m-d H:i:s');
        $f->save(false);
        return $this->zurueck('beitrag/index', ['jahr' => $f->jahr], 'Betrag geändert.');
    }

    /** Zahlungserinnerung per Mail an alle markierten überfälligen Beiträge */
    public function actionMahnen()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $ids = array_map('intval', (array)Yii::$app->request->post('ids', []));
        $ok = $ohne = 0;
        $v = $this->verein;
        if (!Yii::$app->mutex->acquire('vv-mahnen-' . $this->contentContainer->id, 0)) {
            return $this->zurueck('beitrag/index', ['status' => 'offen'], null, 'Die Erinnerungen werden gerade schon verschickt.');
        }
        // Heute schon erinnert (Doppelklick, Seite neu geladen): nicht noch einmal
        foreach (Forderung::find()->where(['id' => $ids, 'space_id' => $this->contentContainer->id, 'status' => 'offen'])
                     ->andWhere(['or', ['gemahnt_am' => null], ['<', 'gemahnt_am', date('Y-m-d')]])->with('mitglied')->all() as $f) {
            $m = $f->mitglied;
            if (!$m->email) {
                $ohne++;
                continue;
            }
            $stufe = $f->mahnstufe + 1;
            $text = "Guten Tag " . $m->anredeName() . ",\n\n"
                . "unser Mitgliedsbeitrag für {$f->jahr} über " . Geld::format($f->betrag) . " war am " . date('d.m.Y', strtotime($f->faellig)) . " fällig. "
                . "Bei uns ist er noch nicht eingegangen – vielleicht ist er im Alltag untergegangen.\n\n"
                . ($v->get('iban') !== '' ? "Bitte überweisen Sie ihn an:\n" . $v->get('name') . "\nIBAN " . Sepa::lesbar($v->get('iban')) . ($v->get('bank') !== '' ? ' (' . $v->get('bank') . ')' : '') . "\nVerwendungszweck: Mitgliedsbeitrag {$f->jahr} Nr. {$m->nr}\n\n" : '')
                . "Falls Sie inzwischen bezahlt haben, betrachten Sie diese Nachricht bitte als gegenstandslos. Bei Fragen antworten Sie einfach auf diese Mail.\n\n"
                . $v->gruss();
            if ($v->mail($m->email, ($stufe > 1 ? "$stufe. Erinnerung" : 'Erinnerung') . ": Mitgliedsbeitrag {$f->jahr}", $text, 'mahnung', $f->id, $m->id)) {
                $f->mahnstufe = $stufe;
                $f->gemahnt_am = date('Y-m-d');
                $f->updated_at = date('Y-m-d H:i:s');
                $f->save(false);
                $ok++;
            }
        }
        Yii::$app->mutex->release('vv-mahnen-' . $this->contentContainer->id);
        $v->log('mahnung', "$ok Erinnerungen versandt" . ($ohne ? ", $ohne ohne E-Mail" : ''));
        return $this->zurueck('beitrag/index', ['status' => 'offen'], "$ok Erinnerungen versandt." . ($ohne ? " $ohne Mitglieder haben keine E-Mail – bitte per Post." : ''));
    }

    /** Lastschrift vorbereiten: Auswahl, Einzugsdatum, Vorabinformation */
    public function actionLastschrift()
    {
        $this->pruefe('beitraege.schreiben');
        $offen = Forderung::find()->where(['space_id' => $this->contentContainer->id, 'status' => 'offen'])->with('mitglied')->orderBy(['jahr' => SORT_ASC])->all();
        $kandidaten = array_values(array_filter($offen, fn($f) => $f->mitglied->lastschriftFaehig() && $f->mitglied->status !== 'geloescht'));
        // Lastschrift gewählt, aber Bankdaten/Mandat unvollständig → werden übersprungen
        $ohneMandat = count(array_filter($offen, fn($f) => $f->mitglied->zahlweise === 'lastschrift' && !$f->mitglied->lastschriftFaehig() && $f->mitglied->status !== 'geloescht'));
        $vorab = max(1, (int)$this->verein->get('vorab_tage'));
        $vorschlag = date('Y-m-d', strtotime("+$vorab days"));
        if (Yii::$app->request->isPost) {
            $fehlt = $this->verein->sepaFehlt();
            if ($fehlt) {
                return $this->zurueck('beitrag/lastschrift', [], null, 'Erst in den Einstellungen ergänzen: ' . implode(', ', $fehlt));
            }
            $ids = array_map('intval', (array)Yii::$app->request->post('ids', []));
            $auswahl = array_values(array_filter($kandidaten, fn($f) => in_array((int)$f->id, $ids, true)));
            $einzug = $this->datum(Yii::$app->request->post('einzug_am'));
            $senden = (bool)Yii::$app->request->post('vorab');
            $min = date('Y-m-d', strtotime($senden ? "+$vorab days" : '+2 days'));
            if (!$auswahl) {
                return $this->zurueck('beitrag/lastschrift', [], null, 'Bitte mindestens einen Beitrag auswählen.');
            }
            if (!$einzug || $einzug < $min || (int)date('N', strtotime($einzug)) > 5) {
                return $this->zurueck('beitrag/lastschrift', [], null, 'Das Einzugsdatum muss ein Werktag sein, frühestens am ' . date('d.m.Y', strtotime($min))
                    . ($senden ? " ($vorab Tage Vorabinformation)." : '.'));
            }
            // Zweimal abgeschickt? Nur Beiträge übernehmen, die jetzt noch offen sind; Einzug und Beiträge gemeinsam speichern
            $sperre = 'vv-lastschrift-' . $this->contentContainer->id;
            if (!Yii::$app->mutex->acquire($sperre, 10)
                || (int)Forderung::find()->where(['id' => array_map(fn($f) => $f->id, $auswahl), 'status' => 'offen'])->count() !== count($auswahl)) {
                return $this->zurueck('beitrag/index', ['status' => 'offen'], null, 'Für diese Beiträge wurde gerade schon ein Einzug vorbereitet.');
            }
            $tx = Yii::$app->db->beginTransaction();
            $l = new Lastschrift([
                'space_id' => $this->contentContainer->id,
                'msg_id' => 'VV' . $this->contentContainer->id . '-' . date('YmdHis'),
                'einzug_am' => $einzug, 'anzahl' => count($auswahl), 'summe' => array_sum(array_map(fn($f) => (int)$f->betrag, $auswahl)),
                'status' => 'vorbereitet', 'created_at' => date('Y-m-d H:i:s'), 'created_by' => Yii::$app->user->id,
            ]);
            $l->save(false);
            $gesendet = 0;
            foreach ($auswahl as $f) {
                $f->status = 'lastschrift';
                $f->lastschrift_id = $l->id;
                $f->updated_at = date('Y-m-d H:i:s');
                $f->save(false);
            }
            $tx->commit();
            Yii::$app->mutex->release($sperre);
            foreach ($senden ? $auswahl : [] as $f) {
                if ($f->mitglied->email) {
                    $gesendet += (int)$this->vorabinfo($f, $l);
                }
            }
            $l->vorab_gesendet = $gesendet;
            $l->save(false);
            $this->verein->log('lastschrift', "{$l->msg_id}: {$l->anzahl} Beiträge, " . Geld::format($l->summe) . ', Einzug ' . date('d.m.Y', strtotime($einzug)) . ", $gesendet Vorabinformationen");
            $ohneMail = count($auswahl) - $gesendet;
            return $this->zurueck('beitrag/index', ['status' => 'offen'], "Lastschrift vorbereitet: {$l->anzahl} Beiträge, " . Geld::format($l->summe) . ". "
                . ($senden ? "$gesendet Vorabinformationen versandt" . ($ohneMail ? ", $ohneMail ohne E-Mail (bitte selbst informieren)" : '') . '. ' : '')
                . 'Jetzt die XML-Datei herunterladen und im Online-Banking hochladen.');
        }
        return $this->render('lastschrift', ['kandidaten' => $kandidaten, 'vorschlag' => $vorschlag, 'vorab' => $vorab, 'sepaFehlt' => $this->verein->sepaFehlt(), 'ohneMandat' => $ohneMandat]);
    }

    private function vorabinfo(Forderung $f, Lastschrift $l): bool
    {
        $m = $f->mitglied;
        $v = $this->verein;
        $text = "Guten Tag " . $m->anredeName() . ",\n\n"
            . "wir ziehen Ihren Mitgliedsbeitrag {$f->jahr} per SEPA-Lastschrift ein:\n\n"
            . "Betrag: " . Geld::format($f->betrag) . "\n"
            . "Fälligkeitstag (Einzug): " . date('d.m.Y', strtotime($l->einzug_am)) . "\n"
            . "Konto: " . Sepa::maskiert($m->iban) . "\n"
            . "Mandatsreferenz: {$m->mandat_ref}\n"
            . "Gläubiger-Identifikationsnummer: " . Sepa::ibanNormal($v->get('glaeubiger_id')) . "\n\n"
            . "Sie müssen nichts tun. Bitte sorgen Sie für ausreichende Deckung, damit keine Rücklastschrift-Gebühren entstehen. "
            . "Hat sich Ihre Bankverbindung geändert, antworten Sie bitte kurz auf diese Mail.\n\n"
            . $v->gruss();
        return $v->mail($m->email, "Vorabinformation: Lastschrift Mitgliedsbeitrag {$f->jahr}", $text, 'vorabinfo', $l->id, $m->id);
    }

    public function actionDatei($id)
    {
        $this->pruefe('beitraege.schreiben');
        $l = $this->findeLastschrift($id);
        $forderungen = Forderung::find()->where(['lastschrift_id' => $l->id, 'status' => ['lastschrift', 'bezahlt']])->with('mitglied')->all();
        if ($l->status === 'verworfen' || !$forderungen || $this->verein->sepaFehlt()) {
            return $this->zurueck('beitrag/index', [], null, 'Für diesen Einzug gibt es keine Datei.');
        }
        $xml = Sepa::pain008($l, $forderungen, $this->verein->sepaDaten());
        $this->verein->log('lastschrift-datei', $l->msg_id);
        return Yii::$app->response->sendContentAsFile($xml, 'Lastschrift_' . $l->msg_id . '.xml', ['mimeType' => 'application/xml']);
    }

    public function actionGebucht()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $this->pruefe('kasse.schreiben');
        $l = $this->findeLastschrift(Yii::$app->request->post('id'));
        $r = $this->kasse->lastschriftGebucht($l, $this->datum(Yii::$app->request->post('datum'), $l->einzug_am));
        return $r instanceof Buchung
            ? $this->zurueck('beitrag/index', ['status' => 'offen'], "Einzug gebucht (Beleg {$r->beleg_nr}). Rücklastschriften später einzeln beim Beitrag erfassen.")
            : $this->zurueck('beitrag/index', ['status' => 'offen'], null, $r);
    }

    public function actionVerwerfen()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $l = $this->findeLastschrift(Yii::$app->request->post('id'));
        if ($l->status !== 'vorbereitet') {
            return $this->zurueck('beitrag/index', [], null, 'Nur vorbereitete Einzüge können verworfen werden.');
        }
        Forderung::updateAll(['status' => 'offen', 'lastschrift_id' => null, 'updated_at' => date('Y-m-d H:i:s')], ['lastschrift_id' => $l->id, 'status' => 'lastschrift']);
        $l->status = 'verworfen';
        $l->save(false);
        $this->verein->log('lastschrift-verworfen', $l->msg_id);
        return $this->zurueck('beitrag/index', ['status' => 'offen'], 'Einzug verworfen, die Beiträge sind wieder offen. Wurde schon eine Vorabinformation verschickt, die Mitglieder bitte informieren.');
    }

    public function actionRuecklastschrift()
    {
        $this->forcePostRequest();
        $this->pruefe('beitraege.schreiben');
        $this->pruefe('kasse.schreiben');
        $f = $this->finde(Yii::$app->request->post('id'));
        $fehler = $this->kasse->ruecklastschrift($f, $this->datum(Yii::$app->request->post('datum'), date('Y-m-d')), (int)Geld::parse(Yii::$app->request->post('gebuehr')));
        return $fehler === null
            ? $this->zurueck('beitrag/index', ['jahr' => $f->jahr], 'Rücklastschrift gebucht, der Beitrag ist wieder offen. Mandat und Bankdaten mit dem Mitglied klären.')
            : $this->zurueck('beitrag/index', ['jahr' => $f->jahr], null, $fehler);
    }

    private function finde($id): Forderung
    {
        $f = Forderung::findOne(['id' => (int)$id, 'space_id' => $this->contentContainer->id]);
        if ($f === null) {
            throw new NotFoundHttpException();
        }
        return $f;
    }

    private function findeLastschrift($id): Lastschrift
    {
        $l = Lastschrift::findOne(['id' => (int)$id, 'space_id' => $this->contentContainer->id]);
        if ($l === null) {
            throw new NotFoundHttpException();
        }
        return $l;
    }
}
