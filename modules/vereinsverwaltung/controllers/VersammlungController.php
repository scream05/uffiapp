<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\modules\user\models\User;
use humhub\modules\vereinsverwaltung\components\BaseController;
use humhub\modules\vereinsverwaltung\models\Anmeldung;
use humhub\modules\vereinsverwaltung\models\Mitglied;
use humhub\modules\vereinsverwaltung\models\Rolle;
use humhub\modules\vereinsverwaltung\models\Versammlung;
use humhub\modules\vereinsverwaltung\models\Versand;
use Yii;
use yii\web\NotFoundHttpException;

/**
 * Mitgliederversammlungen und Vorstandssitzungen: Einladung in Textform (§ 11 Abs. 2, Frist), Versandnachweis,
 * Anwesenheit, Protokoll (§ 11 Abs. 7) mit Freigabe und Versand an die Mitglieder.
 */
class VersammlungController extends BaseController
{
    public function actionIndex()
    {
        $this->pruefe('versammlung.lesen');
        $alle = Versammlung::find()->where(['space_id' => $this->contentContainer->id])->orderBy(['beginn' => SORT_DESC])->all();
        return $this->render('index', ['alle' => $alle]);
    }

    public function actionAnsehen($id)
    {
        $this->pruefe('versammlung.lesen');
        $v = $this->finde($id);
        return $this->render('ansehen', [
            'v' => $v,
            'empfaenger' => $this->empfaenger($v),
            'versand' => Versand::find()->where(['space_id' => $this->contentContainer->id, 'bezug_id' => $v->id, 'anlass' => ['einladung', 'protokoll']])->orderBy(['gesendet_am' => SORT_DESC])->all(),
            'frist' => $this->fristEnde($v),
            'anmeldungen' => $v->anmeldungen,
            'neu' => new Anmeldung(['begleitung' => 0]),
        ]);
    }

    public function actionBearbeiten($id = null, $art = 'mv')
    {
        $this->pruefe('versammlung.schreiben');
        $neu = $id === null;
        $v = $neu ? new Versammlung([
            'space_id' => $this->contentContainer->id, 'art' => isset(Versammlung::ARTEN[$art]) ? $art : 'mv', 'form' => 'praesenz',
            'beginn' => date('Y-m-d', strtotime('+4 weeks')) . ' 19:00',
        ]) : $this->finde($id);
        if ($neu && $v->art === 'sonstige') {
            $v->kreis = 'mitglieder';
            $v->tagesordnung = "Begrüßung\nWahl der Versammlungsleitung und Protokollführung\nGenehmigung der Tagesordnung\nVerschiedenes";
        } elseif ($neu) {
            $v->titel = $v->art === 'vorstand' ? 'Vorstandssitzung' : 'Ordentliche Mitgliederversammlung ' . date('Y', strtotime($v->beginn));
            $v->tagesordnung = $v->art === 'vorstand'
                ? "Begrüßung und Feststellung der Beschlussfähigkeit\nProtokoll der letzten Sitzung\nBericht Finanzen\nBetrieb der Plattform\nVerschiedenes"
                : "Begrüßung, Feststellung der ordnungsgemäßen Einladung und Beschlussfähigkeit\nWahl der Protokollführung\nGenehmigung der Tagesordnung\nBericht des Vorstands\nKassenbericht\nBericht der Kassenprüfung\nEntlastung des Vorstands\nWahlen\nAnträge\nVerschiedenes";
        } else {
            $v->beginn = date('Y-m-d H:i', strtotime($v->beginn));
            $v->anmeldung_bis = $v->anmeldung_bis ? date('Y-m-d H:i', strtotime($v->anmeldung_bis)) : null;
        }
        if (Yii::$app->request->isPost) {
            $daten = array_intersect_key((array)Yii::$app->request->post('Versammlung', []), array_flip(['art', 'art_name', 'kreis', 'titel', 'beginn', 'ort', 'form', 'zugang', 'tagesordnung', 'anmeldung_aktiv', 'anmeldung_bis', 'anmeldung_max']));
            $v->setAttributes($daten);
            $v->beginn = str_replace('T', ' ', (string)$v->beginn);
            $v->anmeldung_bis = trim(str_replace('T', ' ', (string)$v->anmeldung_bis)) ?: null;
            if ($v->art === 'sonstige' && trim((string)$v->titel) === '') {
                $v->titel = trim((string)$v->art_name);
            }
            if ($v->anmeldung_bis && $v->anmeldung_bis > $v->beginn) {
                $v->addError('anmeldung_bis', 'Der Anmeldeschluss liegt nach dem Beginn der Sitzung.');
            }
            if ($v->validate(null, false)) {
                $v->beginn .= ':00';
                $v->anmeldung_bis = $v->anmeldung_bis ? $v->anmeldung_bis . ':00' : null;
                $v->save(false);
                $this->verein->log($neu ? 'versammlung-neu' : 'versammlung-geaendert', $v->titel . ' ' . $v->beginn);
                $hinweis = !$neu && $v->eingeladen_am ? ' Achtung: Die Einladung ist schon verschickt – wesentliche Änderungen (Termin, Tagesordnung) den Eingeladenen erneut mitteilen.' : '';
                return $this->zurueck('versammlung/ansehen', ['id' => $v->id], 'Gespeichert.' . $hinweis);
            }
        }
        return $this->render('bearbeiten', ['v' => $v, 'neu' => $neu]);
    }

    /** Einladung: bearbeiten (GET); POST „aktion“: speichern (auch wenn nichts angegeben ist), vorschau oder senden */
    public function actionEinladen($id)
    {
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        $empf = $this->empfaenger($v);
        $vorgabe = 'Einladung: ' . $v->titel . ' am ' . date('d.m.Y', strtotime($v->beginn));
        $betreff = $v->einladung_betreff ?: $vorgabe;
        $text = $v->einladung_text ?: $this->einladungsVorlage($v);
        $vorschau = $fehlerText = null;
        if (Yii::$app->request->isPost) {
            $aktion = Yii::$app->request->post('aktion', 'speichern');
            $betreff = trim((string)Yii::$app->request->post('betreff'));
            $text = trim(str_replace(["\r\n", "\r"], "\n", (string)Yii::$app->request->post('text')));
            $v->einladung_betreff = $betreff === '' || $betreff === $vorgabe ? null : $betreff;
            $v->einladung_text = $text === '' ? null : $text;
            // Bei Fehlern bleibt der eingegebene Text im Formular stehen
            if (!$v->validate(['einladung_betreff', 'einladung_text'])) {
                $fehlerText = implode(' ', $v->getFirstErrors());
            } elseif ($aktion === 'vorschau' || $aktion === 'senden') {
                if ($text === '' || $betreff === '') {
                    $fehlerText = 'Betreff und Text dürfen nicht leer sein.';
                } elseif ($aktion === 'senden') {
                    if (!$v->istSatzungsMv() || date('Y-m-d') <= $this->fristEnde($v) || Yii::$app->request->post('frist_ok')) {
                        return $this->einladungSenden($v, $empf, $betreff, $text);
                    }
                    $fehlerText = 'Die Einladungsfrist ist nicht mehr einzuhalten. Termin verschieben oder bewusst bestätigen.';
                } else {
                    $name = $empf['mail'][0]['name'] ?? 'Vorname Nachname';
                    $vorschau = ['name' => $name, 'html' => $this->verein->mailHtml($this->einladungsText($v, $text, $name))];
                }
            } else {
                $v->save(false);
                $this->verein->log('einladung-gespeichert', $v->titel);
                return $this->zurueck('versammlung/einladen', ['id' => $v->id], $text === ''
                    ? 'Gespeichert. Das Textfeld war leer, deshalb steht hier wieder die Vorlage.'
                    : 'Einladung gespeichert. Verschickt wurde nichts.');
            }
        }
        return $this->render('einladen', [
            'v' => $v, 'empf' => $empf, 'frist' => $this->fristEnde($v),
            'betreff' => $betreff, 'text' => $text, 'vorschau' => $vorschau, 'fehler' => $fehlerText,
        ]);
    }

    /** Text, wie er beim Empfänger ankommt – für Versand und Vorschau gleich */
    private function einladungsText(Versammlung $v, string $text, string $name): string
    {
        $t = str_replace('{name}', $name, $text);
        if ($v->form !== 'praesenz' && $v->zugang) {
            $t .= "\n\nZugang zur Online-Teilnahme (bitte nicht weitergeben):\n" . $v->zugang;
        }
        return $t;
    }

    /** Betreff und Text stehen schon geprüft in $v und werden mit dem Versand gespeichert */
    private function einladungSenden(Versammlung $v, array $empf, string $betreff, string $text)
    {
        $ok = $fehler = 0;
        $schon = $this->ebenVerschickt('einladung', $v);
        if ($schon === null) {
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, 'Die Einladung wird gerade schon verschickt.');
        }
        $ics = [[$v->ics($this->verein->get('name')), 'termin.ics', 'text/calendar']];
        foreach ($empf['mail'] as $e) {
            if (isset($schon[mb_strtolower($e['email'])])) {
                $ok++;
                continue;
            }
            $this->verein->mail($e['email'], $betreff, $this->einladungsText($v, $text, $e['name']), 'einladung', $v->id, $e['mitglied_id'] ?? null, $e['user_id'] ?? null, $ics) ? $ok++ : $fehler++;
        }
        if ($ok || count($empf['post'])) { // ging gar nichts raus, gilt die Sitzung nicht als eingeladen
            $v->eingeladen_am = date('Y-m-d H:i:s');
            $v->eingeladen_von = Yii::$app->user->id;
        }
        $v->save(false);
        $this->verein->log('einladung', "{$v->titel}: $ok versandt, $fehler Fehler, " . count($empf['post']) . ' per Post');
        return $this->zurueck('versammlung/ansehen', ['id' => $v->id], "Einladung an $ok Empfänger versandt."
            . ($fehler ? " $fehler Mails gingen nicht raus (siehe Versandnachweis)." : '')
            . (count($empf['post']) ? ' ' . count($empf['post']) . ' Mitglieder ohne E-Mail bitte per Post einladen (Liste unten).' : ''));
    }

    public function actionProtokoll($id)
    {
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        if ($v->protokoll_status === 'freigegeben') {
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, 'Das Protokoll ist freigegeben und kann nicht mehr geändert werden.');
        }
        // Wer damals anwesend war und inzwischen ausgetreten ist, bleibt in der Liste
        $mitglieder = Mitglied::find()->where(['space_id' => $this->contentContainer->id])
            ->andWhere(['or', ['status' => 'aktiv'], ['id' => $v->anwesendIds()]])->orderBy(['nachname' => SORT_ASC, 'organisation' => SORT_ASC])->all();
        if (Yii::$app->request->isPost) {
            $p = Yii::$app->request->post();
            $ids = array_map('intval', (array)($p['anwesend'] ?? []));
            $gueltig = array_map(fn($m) => (int)$m->id, $mitglieder);
            $v->anwesend = implode(',', array_intersect($ids, $gueltig)) ?: null;
            $v->leitung = trim((string)($p['leitung'] ?? '')) ?: null;
            $v->protokollfuehrung = trim((string)($p['protokollfuehrung'] ?? '')) ?: null;
            $v->gaeste = ($p['gaeste'] ?? '') === '' ? null : max(0, (int)$p['gaeste']);
            $v->protokoll = (string)($p['protokoll'] ?? '');
            if ($v->validate(['leitung', 'protokollfuehrung', 'protokoll'])) {
                $v->save(false);
                $this->verein->log('protokoll', $v->titel);
                return $this->zurueck('versammlung/ansehen', ['id' => $v->id], 'Protokoll gespeichert (Entwurf).');
            }
        }
        if (trim((string)$v->protokoll) === '') {
            $v->protokoll = $this->protokollVorlage($v);
        }
        return $this->render('protokoll', ['v' => $v, 'mitglieder' => $mitglieder, 'saetze' => $this->verein->saetze()]);
    }

    public function actionFreigeben($id)
    {
        $this->forcePostRequest();
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        if (Yii::$app->request->post('zurueck')) {
            if (!in_array('vorsitz', $this->rechte->rollen, true)) {
                return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, 'Freigabe zurücknehmen darf nur der Vorsitz.');
            }
            $v->protokoll_status = 'entwurf';
            $v->save(false);
            $this->verein->log('protokoll-zurueck', $v->titel);
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], 'Freigabe zurückgenommen.');
        }
        if (!$v->leitung || !$v->protokollfuehrung || trim((string)$v->protokoll) === '') {
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, 'Für die Freigabe fehlen Versammlungsleitung, Protokollführung oder der Text.');
        }
        $v->protokoll_status = 'freigegeben';
        $v->protokoll_freigegeben_am = date('Y-m-d H:i:s');
        $v->protokoll_freigegeben_von = Yii::$app->user->id;
        $v->save(false);
        $this->verein->log('protokoll-freigegeben', $v->titel);
        return $this->zurueck('versammlung/ansehen', ['id' => $v->id], 'Protokoll freigegeben. Druckfassung von Versammlungsleitung und Protokollführung unterschreiben lassen (§ 11 Abs. 7).');
    }

    public function actionProtokollSenden($id)
    {
        $this->forcePostRequest();
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        if ($v->protokoll_status !== 'freigegeben') {
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, 'Erst freigeben.');
        }
        $text = "Guten Tag {name},\n\nanbei das Protokoll: {$v->titel} vom " . date('d.m.Y', strtotime($v->beginn)) . ".\n\n"
            . "----------------------------------------\n" . $this->protokollText($v) . "\n----------------------------------------\n\n" . $this->verein->gruss();
        $ok = 0;
        $schon = $this->ebenVerschickt('protokoll', $v);
        if ($schon === null) {
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, 'Das Protokoll wird gerade schon verschickt.');
        }
        foreach ($this->empfaenger($v)['mail'] as $e) {
            if (isset($schon[mb_strtolower($e['email'])])) {
                $ok++;
                continue;
            }
            $ok += (int)$this->verein->mail($e['email'], 'Protokoll: ' . $v->titel . ' vom ' . date('d.m.Y', strtotime($v->beginn)), str_replace('{name}', $e['name'], $text), 'protokoll', $v->id, $e['mitglied_id'] ?? null, $e['user_id'] ?? null);
        }
        if ($ok) {
            $v->protokoll_versandt_am = date('Y-m-d H:i:s');
            $v->save(false);
        }
        $this->verein->log('protokoll-versandt', "{$v->titel}: $ok");
        return $this->zurueck('versammlung/ansehen', ['id' => $v->id], "Protokoll an $ok Empfänger versandt.");
    }

    /**
     * Gegen doppelten Versand (Doppelklick, Seite neu geladen, Abbruch mittendrin): Adressen, an die in den letzten
     * 10 Minuten schon etwas zu dieser Sitzung ging. null = ein Versand läuft gerade.
     * @return array<string, int>|null
     */
    private function ebenVerschickt(string $anlass, Versammlung $v): ?array
    {
        if (!Yii::$app->mutex->acquire("vv-$anlass-{$v->id}", 0)) { // endet mit dem Seitenaufruf
            return null;
        }
        ignore_user_abort(true);
        set_time_limit(300);
        $adressen = \humhub\modules\vereinsverwaltung\models\Versand::find()->select('email')
            ->where(['anlass' => $anlass, 'bezug_id' => $v->id, 'space_id' => $v->space_id, 'ok' => 1])
            ->andWhere(['>=', 'gesendet_am', date('Y-m-d H:i:s', time() - 600)])->column();
        return array_flip(array_map('mb_strtolower', $adressen));
    }

    /** Anmeldung von Hand nachtragen (Telefon, Zuruf) */
    public function actionAnmeldungHand($id)
    {
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        $a = new Anmeldung(['versammlung_id' => $v->id, 'space_id' => $v->space_id, 'quelle' => 'hand']);
        $a->load(Yii::$app->request->post());
        if (!$a->validate()) {
            return $this->zurueck('versammlung/ansehen', ['id' => $v->id], null, implode(' ', $a->getFirstErrors()));
        }
        $gleich = $a->istDoppelt() ? ' Hinweis: Unter diesem Namen gibt es schon eine Anmeldung. Falls es dieselbe Person ist, bitte eine davon löschen.' : '';
        $a->save(false);
        $this->verein->log('anmeldung', "{$v->titel}: von Hand nachgetragen (" . $a->personen() . ' Pers.)');
        $voll = $v->anmeldung_max && $v->angemeldetePersonen() > (int)$v->anmeldung_max ? ' Hinweis: Damit ist die Höchstzahl überschritten.' : '';
        return $this->zurueck('versammlung/ansehen', ['id' => $v->id, '#' => 'anmeldungen'], $a->getName() . ' eingetragen.' . $gleich . $voll);
    }

    public function actionAnmeldungLoeschen($id, $anmeldung)
    {
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        $a = Anmeldung::findOne(['id' => (int)$anmeldung, 'versammlung_id' => $v->id]);
        if ($a !== null && Yii::$app->request->isPost) {
            $a->delete();
            $this->verein->log('anmeldung-geloescht', "{$v->titel}: Anmeldung gelöscht");
        }
        return $this->zurueck('versammlung/ansehen', ['id' => $v->id, '#' => 'anmeldungen'], 'Anmeldung gelöscht.');
    }

    /** Neuen Anmeldelink erzeugen – der alte funktioniert danach nicht mehr */
    public function actionAnmeldelinkNeu($id)
    {
        $this->pruefe('versammlung.schreiben');
        $v = $this->finde($id);
        if (Yii::$app->request->isPost) {
            $v->anmeldung_token = Yii::$app->security->generateRandomString(32);
            $v->save(false);
            $this->verein->log('anmeldelink-neu', $v->titel);
        }
        return $this->zurueck('versammlung/ansehen', ['id' => $v->id, '#' => 'anmeldungen'], 'Neuer Anmeldelink erzeugt. Der bisherige Link funktioniert nicht mehr.');
    }

    public function actionDruck($id, $was = 'protokoll')
    {
        $this->pruefe('versammlung.lesen');
        $v = $this->finde($id);
        if ($was === 'anwesenheit') {
            $mitglieder = Mitglied::find()->where(['space_id' => $this->contentContainer->id, 'status' => 'aktiv'])->orderBy(['nachname' => SORT_ASC, 'organisation' => SORT_ASC])->all();
            // Angemeldete, die schon als Mitglied in der Liste stehen, nicht doppelt aufführen
            $schonDa = array_map(fn($m) => mb_strtolower(trim($m->vorname . ' ' . $m->nachname)), $mitglieder);
            $angemeldet = array_values(array_filter($v->anmeldungen, fn($a) => !in_array(mb_strtolower($a->getName()), $schonDa, true)));
            $begleitungMitglieder = array_sum(array_map(fn($a) => in_array(mb_strtolower($a->getName()), $schonDa, true) ? (int)$a->begleitung : 0, $v->anmeldungen));
            return $this->druck('/versammlung/anwesenheit', ['v' => $v, 'mitglieder' => $mitglieder, 'saetze' => $this->verein->saetze(),
                'angemeldet' => $angemeldet, 'begleitungMitglieder' => $begleitungMitglieder], 'Anwesenheitsliste');
        }
        if ($was === 'anmeldungen') {
            return $this->druck('/versammlung/anmeldungen', ['v' => $v, 'anmeldungen' => $v->anmeldungen], 'Anmeldungen ' . $v->titel);
        }
        if ($was === 'csv') {
            $z = [['Name', 'Vorname', 'Begleitpersonen', 'Personen', 'E-Mail', 'Angemeldet am', 'Quelle']];
            foreach ($v->anmeldungen as $a) {
                $z[] = [$a->nachname, $a->vorname, (int)$a->begleitung, $a->personen(), (string)$a->email, date('d.m.Y H:i', strtotime($a->created_at)), $a->quelle === 'hand' ? 'Vorstand' : 'Link'];
            }
            $csv = "\xEF\xBB\xBF";
            foreach ($z as $zeile) {
                // Formel-Einschleusung in Tabellenprogrammen verhindern
                $csv .= implode(';', array_map(fn($w) => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', (string)$w) ? "'" . $w : (string)$w) . '"', $zeile)) . "\r\n";
            }
            $this->verein->log('anmeldungen-export', $v->titel);
            return Yii::$app->response->sendContentAsFile($csv, 'anmeldungen-' . date('Y-m-d', strtotime($v->beginn)) . '.csv', ['mimeType' => 'text/csv']);
        }
        return $this->druck('/versammlung/druck', ['v' => $v, 'text' => $this->protokollText($v)], 'Protokoll ' . $v->titel);
    }

    /** Wer eingeladen wird: MV = alle Mitglieder (auch Förder-/Ehrenmitglieder, Rederecht); Vorstand = Rolleninhaber außer Kassenprüfung; eigene Sitzung je nach gewähltem Kreis */
    private function empfaenger(Versammlung $v): array
    {
        $mail = $post = [];
        if ($v->istMv()) {
            foreach (Mitglied::find()->where(['space_id' => $this->contentContainer->id, 'status' => 'aktiv'])->orderBy('nachname')->all() as $m) {
                if ($m->email) {
                    $mail[] = ['email' => $m->email, 'name' => $m->anredeName(), 'mitglied_id' => $m->id];
                } else {
                    $post[] = $m;
                }
            }
        } else {
            $ids = Rolle::find()->select('user_id')->distinct()->where(['space_id' => $this->contentContainer->id])->andWhere(['!=', 'rolle', 'kassenpruefung'])->column();
            foreach (User::find()->where(['id' => $ids, 'status' => User::STATUS_ENABLED])->all() as $u) {
                $mail[] = ['email' => $u->email, 'name' => $u->displayName, 'user_id' => $u->id];
            }
        }
        return ['mail' => $mail, 'post' => $post];
    }

    /** Letzter Tag, an dem die Einladung noch rechtzeitig rausgeht (Frist in Tagen vor der Versammlung) */
    private function fristEnde(Versammlung $v): string
    {
        $tage = $v->istSatzungsMv() ? max(0, (int)$this->verein->get('mv_frist_tage')) : 0;
        // +1 Tag Puffer: Zugang am Folgetag des Versands
        return date('Y-m-d', strtotime(substr($v->beginn, 0, 10) . ' -' . ($tage + 1) . ' days'));
    }

    private function einladungsVorlage(Versammlung $v): string
    {
        $tops = '';
        foreach ($v->tops() as $i => $t) {
            $tops .= ($i + 1) . '. ' . $t . "\n";
        }
        $wo = match ($v->form) {
            'virtuell' => 'online (den Zugang finden Sie am Ende dieser Mail)',
            'hybrid' => 'in ' . $v->ort . ' oder online (den Zugang finden Sie am Ende dieser Mail)',
            default => 'in ' . $v->ort,
        };
        // Steht sichtbar im Text und lässt sich dort entfernen; beim Versand wird nichts zur Anmeldung ergänzt
        $anmeldung = $v->anmeldung_aktiv && $v->anmeldeUrl()
            ? 'Bitte melden Sie sich bis ' . date('d.m.Y, H:i', strtotime($v->anmeldeschluss())) . " Uhr an (gerne auch mit Begleitpersonen):\n" . $v->anmeldeUrl() . "\n\n"
            : '';
        if (!$v->istMv()) {
            return "Hallo {name},\n\nwir treffen uns zur {$v->titel} am {$v->zeitText()} $wo.\n\nTagesordnung:\n$tops\nBitte gib kurz Bescheid, falls du nicht kannst.\n\n" . $anmeldung . $this->verein->gruss();
        }
        if (!$v->istSatzungsMv()) {
            return "Guten Tag {name},\n\nhiermit laden wir Sie herzlich ein zur\n\n{$v->titel}\nam {$v->zeitText()}\n$wo.\n\n"
                . "Tagesordnung:\n$tops\n"
                . "Den Termin können Sie über den Anhang in Ihren Kalender übernehmen.\n\n" . $anmeldung . $this->verein->gruss();
        }
        return "Guten Tag {name},\n\nhiermit lädt der Vorstand Sie herzlich ein zur\n\n{$v->titel}\nam {$v->zeitText()}\n$wo.\n\n"
            . "Tagesordnung:\n$tops\n"
            . "Anträge zur Tagesordnung senden Sie bitte bis eine Woche vor der Versammlung an den Vorstand (Antwort auf diese Mail genügt).\n\n"
            . "Stimmberechtigt sind die ordentlichen Mitglieder; Fördermitglieder haben Rederecht (§ 5 der Satzung). "
            . "Juristische Personen üben ihr Stimmrecht durch eine bevollmächtigte Person aus.\n\n"
            . "Den Termin können Sie über den Anhang in Ihren Kalender übernehmen.\n\n" . $anmeldung . $this->verein->gruss();
    }

    private function protokollVorlage(Versammlung $v): string
    {
        $s = '';
        foreach ($v->tops() as $i => $t) {
            $s .= 'TOP ' . ($i + 1) . ': ' . $t . "\n";
            $s .= "- \n";
            if (preg_match('/entlast|wahl|beschluss|antr[äa]g|genehmig|satzung|beitrag/i', $t)) {
                $s .= "- Beschluss: …\n- Abstimmung: … ja, … nein, … Enthaltungen\n";
            }
            $s .= "\n";
        }
        $s .= "Ende der Versammlung: … Uhr\n";
        return $s;
    }

    /** Protokoll mit Kopfdaten (für Druck und Mail) */
    private function protokollText(Versammlung $v): string
    {
        $anwesend = Mitglied::find()->where(['id' => $v->anwesendIds(), 'space_id' => $this->contentContainer->id])->all();
        $saetze = $this->verein->saetze();
        $stimm = count(array_filter($anwesend, fn($m) => isset($saetze[$m->art]) && $saetze[$m->art]->stimmrecht));
        $wo = $v->form === 'virtuell' ? 'online' : $v->ort . ($v->form === 'hybrid' ? ' und online' : '');
        $s = "Protokoll: {$v->titel}\n"
            . "Datum: {$v->zeitText()}\nOrt: $wo\n"
            . 'Versammlungsleitung: ' . ($v->leitung ?: '…') . "\nProtokoll: " . ($v->protokollfuehrung ?: '…') . "\n";
        if ($v->istMv()) {
            $s .= 'Anwesend: ' . count($anwesend) . " Mitglieder, davon $stimm stimmberechtigt" . ($v->gaeste ? ", {$v->gaeste} Gäste" : '') . "\n";
            $s .= $v->eingeladen_am ? 'Einladung in Textform am ' . date('d.m.Y', strtotime($v->eingeladen_am)) . "\n" : '';
        } else {
            $s .= 'Anwesend: ' . implode(', ', array_map(fn($m) => $m->getName(), $anwesend)) . "\n";
        }
        return $s . "\n" . trim((string)$v->protokoll) . "\n";
    }

    private function finde($id): Versammlung
    {
        $v = Versammlung::findOne(['id' => (int)$id, 'space_id' => $this->contentContainer->id]);
        if ($v === null) {
            throw new NotFoundHttpException();
        }
        return $v;
    }
}
