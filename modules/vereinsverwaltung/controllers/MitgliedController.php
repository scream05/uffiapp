<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\modules\user\models\User;
use humhub\modules\vereinsverwaltung\components\BaseController;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Sepa;
use humhub\modules\vereinsverwaltung\models\Mitglied;
use humhub\modules\vereinsverwaltung\models\Versand;
use Yii;
use yii\web\NotFoundHttpException;

class MitgliedController extends BaseController
{
    public function actionIndex($status = 'aktiv', $art = '', $q = '')
    {
        $this->pruefe('mitglieder.lesen');
        $query = Mitglied::find()->where(['space_id' => $this->contentContainer->id]);
        if ($status !== 'alle') {
            $query->andWhere(['status' => $status === 'ausgetreten' ? ['ausgetreten', 'abgelehnt', 'geloescht'] : $status]);
        }
        if ($art !== '') {
            $query->andWhere(['art' => $art]);
        }
        if (trim($q) !== '') {
            $query->andWhere(['or', ['like', 'vorname', $q], ['like', 'nachname', $q], ['like', 'organisation', $q], ['like', 'email', $q], ['nr' => (int)$q]]);
        }
        $anzahl = Mitglied::find()->where(['space_id' => $this->contentContainer->id])->select(['status', 'n' => 'COUNT(*)'])->groupBy('status')->asArray()->all();
        return $this->render('index', [
            'mitglieder' => $query->orderBy(['nachname' => SORT_ASC, 'organisation' => SORT_ASC, 'vorname' => SORT_ASC])->limit(2000)->all(),
            'status' => $status, 'art' => $art, 'q' => $q,
            'anzahl' => array_column($anzahl, 'n', 'status'),
            'saetze' => $this->verein->saetze(),
        ]);
    }

    public function actionAnsehen($id, $iban = 0)
    {
        $this->pruefe('mitglieder.lesen');
        $m = $this->finde($id);
        $ibanZeigen = $iban && $this->rechte->darf('bank');
        if ($ibanZeigen) {
            $this->verein->log('iban-angesehen', "Nr. {$m->nr}");
        }
        return $this->render('ansehen', [
            'm' => $m, 'saetze' => $this->verein->saetze(), 'ibanZeigen' => $ibanZeigen,
            'versand' => Versand::find()->where(['mitglied_id' => $m->id])->orderBy(['gesendet_am' => SORT_DESC])->limit(20)->all(),
        ]);
    }

    public function actionBearbeiten($id = null)
    {
        $this->pruefe('mitglieder.schreiben');
        $neu = $id === null;
        $m = $neu ? new Mitglied(['space_id' => $this->contentContainer->id, 'status' => 'aktiv', 'art' => 'ordentlich', 'zahlweise' => 'lastschrift',
            'eintritt' => date('Y-m-d'), 'antrag_am' => date('Y-m-d')]) : $this->finde($id);
        if ($m->status === 'geloescht') {
            return $this->zurueck('mitglied/ansehen', ['id' => $m->id], null, 'Die Daten dieses Mitglieds sind gelöscht.');
        }
        $bank = $this->rechte->darf('bank');
        $alt = $m->getAttributes();
        if (Yii::$app->request->isPost) {
            $post = Yii::$app->request->post('Mitglied', []);
            if (!$bank) {
                // Ohne Bank-Recht bleiben Bankdaten und Zahlweise unverändert
                foreach (['zahlweise', 'kontoinhaber', 'iban', 'bic', 'mandat_ref', 'mandat_datum'] as $f) {
                    unset($post[$f]);
                }
            } elseif (($post['iban'] ?? '') === '' && !$neu && $m->iban) {
                unset($post['iban']); // Feld bleibt leer, wenn nicht neu eingegeben – IBAN wird nicht angezeigt
            }
            foreach (['geburtsdatum', 'antrag_am', 'eintritt', 'austritt', 'mandat_datum'] as $f) {
                if (isset($post[$f])) {
                    $post[$f] = $this->datum($post[$f], trim($post[$f]) === '' ? '' : $post[$f]);
                }
            }
            $m->setAttributes($post);
            $m->beitragEuro = $post['beitragEuro'] ?? $m->beitragEuro;
            if ($m->user_id && !$this->contentContainer->isMember((int)$m->user_id)) {
                $m->user_id = null;
            }
            if (!isset(($this->verein->saetze())[$m->art])) {
                $m->addError('art', 'Bitte eine Mitgliedsart wählen.');
            } elseif ($m->validate(null, false) && $m->save(false)) {
                $geaendert = [];
                foreach ($m->getAttributes() as $k => $w) {
                    if (!in_array($k, ['updated_at', 'updated_by', 'created_at', 'created_by'], true) && (string)($alt[$k] ?? '') !== (string)$w) {
                        $geaendert[] = $k;
                    }
                }
                $this->verein->log($neu ? 'mitglied-neu' : 'mitglied-geaendert', "Nr. {$m->nr}" . ($neu ? '' : ': ' . implode(', ', $geaendert)));
                return $this->zurueck('mitglied/ansehen', ['id' => $m->id], $neu ? "Mitglied Nr. {$m->nr} angelegt." : 'Gespeichert.');
            }
        }
        $konten = User::find()->alias('u')->innerJoin('space_membership sm', 'sm.user_id = u.id AND sm.space_id = :s', [':s' => $this->contentContainer->id])
            ->where(['u.status' => User::STATUS_ENABLED])->all();
        return $this->render('bearbeiten', ['m' => $m, 'neu' => $neu, 'bank' => $bank, 'saetze' => $this->verein->saetze(), 'konten' => $konten]);
    }

    /** Daten eines ehemaligen Mitglieds löschen (Nummer und Beitragsbuchungen bleiben für die Kasse) */
    public function actionLoeschen($id)
    {
        $this->forcePostRequest();
        $this->pruefe('mitglieder.schreiben');
        $m = $this->finde($id);
        if (!in_array($m->status, ['ausgetreten', 'abgelehnt'], true)) {
            return $this->zurueck('mitglied/ansehen', ['id' => $m->id], null, 'Löschen geht nur bei ausgeschiedenen oder abgelehnten Mitgliedern.');
        }
        if ($m->getForderungen()->andWhere(['status' => ['offen', 'lastschrift']])->exists()) {
            return $this->zurueck('mitglied/ansehen', ['id' => $m->id], null, 'Es sind noch Beiträge offen. Erst bezahlen oder erlassen.');
        }
        $m->anonymisieren();
        $this->verein->log('mitglied-geloescht', "Nr. {$m->nr}");
        return $this->zurueck('mitglied/index', ['status' => 'ausgetreten'], "Die Daten von Mitglied Nr. {$m->nr} sind gelöscht.");
    }

    /** CSV (Excel, Semikolon): ohne Bankdaten; mit Bankdaten nur mit Bank-Recht */
    public function actionExport($bank = 0)
    {
        $this->pruefe('mitglieder.lesen');
        $mitBank = $bank && $this->rechte->darf('bank');
        $saetze = $this->verein->saetze();
        $kopf = ['Nr', 'Status', 'Art', 'Vorname', 'Nachname', 'Organisation', 'vertreten durch', 'Straße', 'PLZ', 'Ort', 'E-Mail', 'Telefon', 'Geburtsdatum',
            'Eintritt', 'Ausgeschieden', 'Jahresbeitrag', 'Zahlweise'];
        if ($mitBank) {
            array_push($kopf, 'Kontoinhaber', 'IBAN', 'BIC', 'Mandatsreferenz', 'Mandat vom');
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $kopf, ';', '"', '');
        $alle = Mitglied::find()->where(['space_id' => $this->contentContainer->id])->andWhere(['!=', 'status', 'geloescht'])->orderBy('nr')->all();
        foreach ($alle as $m) {
            $z = [$m->nr, Mitglied::STATUS[$m->status] ?? $m->status, $saetze[$m->art]->bezeichnung ?? $m->art, $m->vorname, $m->nachname, $m->organisation,
                $m->vertreten_durch, $m->strasse, $m->plz, $m->ort, $m->email, $m->telefon, $this->de($m->geburtsdatum), $this->de($m->eintritt), $this->de($m->austritt),
                Geld::feld($m->jahresbeitrag($saetze)), Mitglied::ZAHLWEISE[$m->zahlweise] ?? ''];
            if ($mitBank) {
                array_push($z, $m->kontoinhaber, Sepa::lesbar($m->iban), $m->bic, $m->mandat_ref, $this->de($m->mandat_datum));
            }
            fputcsv($fh, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : (string)$v, $z), ';', '"', '');
        }
        rewind($fh);
        $this->verein->log('mitglieder-export', count($alle) . ' Mitglieder' . ($mitBank ? ' mit Bankdaten' : ''));
        return Yii::$app->response->sendContentAsFile(stream_get_contents($fh), 'Mitglieder_' . date('Y-m-d') . '.csv', ['mimeType' => 'text/csv']);
    }

    private function de(?string $d): string
    {
        return $d ? date('d.m.Y', strtotime($d)) : '';
    }

    private function finde($id): Mitglied
    {
        $m = Mitglied::findOne(['id' => (int)$id, 'space_id' => $this->contentContainer->id]);
        if ($m === null) {
            throw new NotFoundHttpException();
        }
        return $m;
    }
}
