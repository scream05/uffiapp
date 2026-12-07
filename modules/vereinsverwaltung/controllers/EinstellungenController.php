<?php

namespace humhub\modules\vereinsverwaltung\controllers;

use humhub\modules\user\models\User;
use humhub\modules\vereinsverwaltung\components\BaseController;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Rechte;
use humhub\modules\vereinsverwaltung\components\Sepa;
use humhub\modules\vereinsverwaltung\components\Verein;
use humhub\modules\vereinsverwaltung\models\Log;
use humhub\modules\vereinsverwaltung\models\Rolle;
use Yii;
use yii\web\ForbiddenHttpException;

/** Vereinsdaten, Beitragssätze, Rollen, Änderungsprotokoll */
class EinstellungenController extends BaseController
{
    public function actionIndex()
    {
        if (!$this->rechte->darf('einstellungen') && !$this->rechte->rollenVergeben()) {
            throw new ForbiddenHttpException();
        }
        $sid = $this->contentContainer->id;
        $konten = User::find()->alias('u')->innerJoin('space_membership sm', 'sm.user_id = u.id AND sm.space_id = :s AND sm.status = 3', [':s' => $sid])
            ->where(['u.status' => User::STATUS_ENABLED])->orderBy('u.username')->all();
        $rollen = [];
        foreach (Rolle::find()->where(['space_id' => $sid])->all() as $r) {
            $rollen[$r->user_id][] = $r->rolle;
        }
        $felder = [];
        foreach (array_keys(Verein::FELDER) as $k) {
            $felder[$k] = $this->verein->get($k);
        }
        return $this->render('index', [
            'felder' => $felder, 'saetze' => $this->verein->saetze(), 'konten' => $konten, 'rollen' => $rollen,
            'log' => Log::find()->where(['space_id' => $sid])->orderBy(['id' => SORT_DESC])->limit(150)->all(),
            'namen' => User::find()->select(['username', 'id'])->where(['id' => Log::find()->select('user_id')->distinct()->where(['space_id' => $sid])])->indexBy('id')->column(),
        ]);
    }

    public function actionVerein()
    {
        $this->forcePostRequest();
        $this->pruefe('einstellungen');
        $p = (array)Yii::$app->request->post('verein', []);
        $fehler = [];
        if (($p['iban'] ?? '') !== '' && !Sepa::ibanGueltig($p['iban'])) {
            $fehler[] = 'IBAN des Vereins ist ungültig.';
        }
        if (($p['glaeubiger_id'] ?? '') !== '' && !Sepa::glaeubigerGueltig($p['glaeubiger_id'])) {
            $fehler[] = 'Gläubiger-ID ist ungültig (Prüfziffer).';
        }
        if (($p['email'] ?? '') !== '' && !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
            $fehler[] = 'E-Mail des Vereins ist ungültig.';
        }
        if ($fehler) {
            return $this->zurueck('einstellungen/index', [], null, implode("\n", $fehler));
        }
        foreach (array_keys(Verein::FELDER) as $k) {
            if (array_key_exists($k, $p)) {
                $w = trim((string)$p[$k]);
                if (in_array($k, ['iban', 'glaeubiger_id'], true)) {
                    $w = Sepa::ibanNormal($w);
                }
                $this->verein->set($k, $w);
            }
        }
        $this->verein->log('einstellungen', 'Vereinsdaten');
        return $this->zurueck('einstellungen/index', [], 'Vereinsdaten gespeichert.');
    }

    public function actionSaetze()
    {
        $this->forcePostRequest();
        $this->pruefe('einstellungen');
        $p = (array)Yii::$app->request->post('satz', []);
        $text = [];
        foreach ($this->verein->saetze() as $art => $s) {
            if (!isset($p[$art])) {
                continue;
            }
            $b = Geld::parse($p[$art]['betrag'] ?? '');
            if ($b === null || $b < 0) {
                return $this->zurueck('einstellungen/index', [], null, 'Ungültiger Betrag bei „' . $s->bezeichnung . '“.');
            }
            $bez = trim((string)($p[$art]['bezeichnung'] ?? '')) ?: $s->bezeichnung;
            if ($b !== (int)$s->betrag || $bez !== $s->bezeichnung) {
                $text[] = $art . ' ' . Geld::format((int)$s->betrag) . ' → ' . Geld::format($b);
            }
            $s->betrag = $b;
            $s->bezeichnung = mb_substr($bez, 0, 200);
            $s->save(false);
        }
        $this->verein->log('beitragssaetze', implode('; ', $text));
        return $this->zurueck('einstellungen/index', [], 'Beitragssätze gespeichert. Bereits angelegte Beiträge bleiben unverändert.');
    }

    public function actionRollen()
    {
        $this->forcePostRequest();
        if (!$this->rechte->rollenVergeben()) {
            throw new ForbiddenHttpException();
        }
        $sid = $this->contentContainer->id;
        $p = (array)Yii::$app->request->post('rolle', []);
        $mitglieder = array_map('intval', $this->contentContainer->getMemberships()->andWhere(['status' => 3])->select('user_id')->column());
        $neu = [];
        foreach ($p as $uid => $liste) {
            $uid = (int)$uid;
            if (!in_array($uid, $mitglieder, true)) {
                continue;
            }
            $liste = array_values(array_intersect(array_keys(Rechte::ROLLEN), (array)$liste));
            if (in_array('kassenpruefung', $liste, true) && count($liste) > 1) {
                $u = User::findOne($uid);
                return $this->zurueck('einstellungen/index', [], null, 'Kassenprüfer/innen dürfen nicht dem Vorstand angehören (§ 14 Abs. 1): ' . ($u?->displayName ?? $uid));
            }
            foreach ($liste as $r) {
                $neu[] = [$uid, $r];
            }
        }
        $alt = Rolle::find()->select(['user_id', 'rolle'])->where(['space_id' => $sid])->asArray()->all();
        $altSet = array_map(fn($a) => $a['user_id'] . ':' . $a['rolle'], $alt);
        $neuSet = array_map(fn($a) => $a[0] . ':' . $a[1], $neu);
        $tx = Yii::$app->db->beginTransaction();
        Rolle::deleteAll(['space_id' => $sid]);
        foreach ($neu as [$uid, $r]) {
            (new Rolle(['space_id' => $sid, 'user_id' => $uid, 'rolle' => $r, 'created_at' => date('Y-m-d H:i:s'), 'created_by' => Yii::$app->user->id]))->save(false);
        }
        $tx->commit();
        $plus = array_diff($neuSet, $altSet);
        $minus = array_diff($altSet, $neuSet);
        $name = fn($s) => (User::findOne((int)explode(':', $s)[0])?->username ?? '?') . ' ' . explode(':', $s)[1];
        $this->verein->log('rollen', trim(($plus ? '+ ' . implode(', ', array_map($name, $plus)) : '') . ' ' . ($minus ? '− ' . implode(', ', array_map($name, $minus)) : '')));
        return $this->zurueck('einstellungen/index', [], 'Rollen gespeichert.');
    }
}
