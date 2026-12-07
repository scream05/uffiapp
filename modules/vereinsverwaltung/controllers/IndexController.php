<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\modules\vereinsverwaltung\components\BaseController;
use humhub\modules\vereinsverwaltung\models\Forderung;
use humhub\modules\vereinsverwaltung\models\Mitglied;
use humhub\modules\vereinsverwaltung\models\Rolle;
use humhub\modules\vereinsverwaltung\models\Versammlung;

/** Übersicht: Kennzahlen, Fristen, nächste Termine */
class IndexController extends BaseController
{
    public function actionIndex()
    {
        $sid = $this->contentContainer->id;
        $r = $this->rechte;
        $daten = ['rollen' => $r->rollenText(), 'ohneRolle' => $r->rollen === []];
        if ($r->darf('mitglieder.lesen') || $r->darf('beitraege.lesen')) {
            $daten['mitglieder'] = Mitglied::find()->where(['space_id' => $sid, 'status' => 'aktiv'])->select(['art', 'n' => 'COUNT(*)'])->groupBy('art')->asArray()->all();
            $daten['antraege'] = (int)Mitglied::find()->where(['space_id' => $sid, 'status' => 'antrag'])->count();
            $grenze = date('Y-m-d', strtotime('-' . (int)$this->verein->get('loeschen_nach_jahren') . ' years'));
            $daten['zuLoeschen'] = (int)Mitglied::find()->where(['space_id' => $sid, 'status' => ['ausgetreten', 'abgelehnt']])
                ->andWhere(['or', ['<', 'austritt', $grenze], ['and', ['austritt' => null], ['<', 'created_at', $grenze]]])->count();
        }
        if ($r->darf('beitraege.lesen')) {
            $jahr = (int)date('Y');
            $daten['jahr'] = $jahr;
            $daten['beitraegeAngelegt'] = Forderung::find()->where(['space_id' => $sid, 'jahr' => $jahr])->exists();
            $q = Forderung::find()->where(['space_id' => $sid, 'status' => 'offen']);
            $daten['offenSumme'] = (int)(clone $q)->sum('betrag');
            $daten['ueberfaellig'] = (int)(clone $q)->andWhere(['<', 'faellig', date('Y-m-d')])->count();
        }
        if ($r->darf('kasse.lesen')) {
            $daten['saldo'] = $this->kasse->saldo();
            $daten['sepaFehlt'] = $this->verein->sepaFehlt();
        }
        if ($r->darf('versammlung.lesen')) {
            $daten['termine'] = Versammlung::find()->where(['space_id' => $sid])->andWhere(['>=', 'beginn', date('Y-m-d 00:00:00')])->orderBy('beginn')->limit(5)->all();
            $daten['protokolleOffen'] = Versammlung::find()->where(['space_id' => $sid, 'protokoll_status' => 'entwurf'])->andWhere(['<', 'beginn', date('Y-m-d H:i:s')])->count();
            $daten['letzteMv'] = Versammlung::find()->where(['space_id' => $sid, 'art' => 'mv'])->andWhere(['<', 'beginn', date('Y-m-d H:i:s')])->max('beginn');
        }
        $daten['keineRollen'] = !Rolle::find()->where(['space_id' => $sid])->exists();
        return $this->render('index', $daten);
    }
}
