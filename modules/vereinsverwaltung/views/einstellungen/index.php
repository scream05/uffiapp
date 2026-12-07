<?php
/**
 * @var array $felder
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 * @var \humhub\modules\user\models\User[] $konten
 * @var array $rollen
 * @var \humhub\modules\vereinsverwaltung\models\Log[] $log
 * @var array $namen
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Rechte;
use humhub\modules\vereinsverwaltung\components\Verein;

$c = $this->context;
$darf = $c->rechte->darf('einstellungen');
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Einstellungen</span></div>
    <div class="panel-body vv-form">
        <?= $this->render('/_/tabs', ['aktiv' => 'einstellungen']) ?>

        <?php if ($c->rechte->rollenVergeben()): ?>
            <h4 class="mt-0">Rollen im Verein</h4>
            <p class="vv-hinweis">Wer hier eine Rolle hat, sieht die Vereinsverwaltung. Zur Auswahl stehen die Mitglieder dieses Spaces (neue Personen über „Einladen“ im Space-Kopf).
                Vorsitz und Schatzmeister/in sehen Bankdaten; Schriftführung und Beisitz die Mitgliederliste ohne Bankdaten; Kassenprüfung nur Kasse und Beiträge (lesend) und den Prüfvermerk.</p>
            <?= Html::beginForm($c->url('einstellungen/rollen')) ?>
            <div class="table-responsive">
                <table class="table table-sm vv-tabelle">
                    <thead><tr><th>Konto</th><?php foreach (Rechte::ROLLEN as $r => $n): ?><th class="small text-center"><?= Html::encode($n) ?></th><?php endforeach ?></tr></thead>
                    <tbody>
                    <?php foreach ($konten as $u): ?>
                        <tr><td><?= Html::encode($u->displayName) ?> <span class="vv-hinweis">@<?= Html::encode($u->username) ?></span><input type="hidden" name="rolle[<?= $u->id ?>][]" value=""></td>
                            <?php foreach (Rechte::ROLLEN as $r => $n): ?>
                                <td class="text-center"><input type="checkbox" class="form-check-input" name="rolle[<?= $u->id ?>][]" value="<?= $r ?>" <?= in_array($r, $rollen[$u->id] ?? [], true) ? 'checked' : '' ?>></td>
                            <?php endforeach ?></tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <button class="btn btn-primary btn-sm">Rollen speichern</button>
            <?= Html::endForm() ?>
            <hr>
        <?php endif ?>

        <?php if ($darf): ?>
            <h4>Vereinsdaten</h4>
            <?= Html::beginForm($c->url('einstellungen/verein')) ?>
            <div class="row">
                <?php foreach (Verein::FELDER as $k => $label): ?>
                    <div class="<?= in_array($k, ['name', 'anschrift'], true) ? 'col-md-6' : 'col-md-4' ?>">
                        <label class="form-label small" for="vv-e-<?= $k ?>"><?= Html::encode($label) ?></label>
                        <input id="vv-e-<?= $k ?>" name="verein[<?= $k ?>]" value="<?= Html::encode(in_array($k, ['iban', 'glaeubiger_id'], true) && $felder[$k] !== '' ? \humhub\modules\vereinsverwaltung\components\Sepa::lesbar($felder[$k]) : $felder[$k]) ?>" class="form-control form-control-sm">
                    </div>
                <?php endforeach ?>
            </div>
            <button class="btn btn-primary btn-sm">Vereinsdaten speichern</button>
            <?= Html::endForm() ?>
            <hr>
            <h4>Beitragssätze (Beitragsordnung)</h4>
            <p class="vv-hinweis">Vorbelegt mit den Vorschlägen aus den Gründungsunterlagen. Nach dem Beschluss der Gründungsversammlung anpassen. Bei Fördermitgliedern ist der Betrag der Mindestbeitrag; einen höheren Beitrag beim Mitglied als „abweichend“ eintragen.</p>
            <?= Html::beginForm($c->url('einstellungen/saetze')) ?>
            <table class="table table-sm vv-tabelle" style="max-width:42rem">
                <thead><tr><th>Mitgliedsart</th><th class="vv-zahl">Jahresbeitrag (€)</th><th>Stimmrecht</th></tr></thead>
                <tbody>
                <?php foreach ($saetze as $s): ?>
                    <tr><td><input name="satz[<?= Html::encode($s->art) ?>][bezeichnung]" value="<?= Html::encode($s->bezeichnung) ?>" class="form-control form-control-sm"></td>
                        <td><input name="satz[<?= Html::encode($s->art) ?>][betrag]" value="<?= Geld::feld($s->betrag) ?>" class="form-control form-control-sm text-end" style="width:7rem" inputmode="decimal"></td>
                        <td><?= $s->stimmrecht ? 'ja' : 'nein' ?><?= $s->mindestbetrag ? ' · Mindestbetrag' : '' ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
            <button class="btn btn-primary btn-sm">Beitragssätze speichern</button>
            <?= Html::endForm() ?>
            <hr>
        <?php endif ?>

        <details>
            <summary><strong>Änderungsprotokoll</strong> (letzte 150 Einträge)</summary>
            <table class="table table-sm small mt-2">
                <thead><tr><th>Zeit</th><th>Konto</th><th>Aktion</th><th>Details</th></tr></thead>
                <tbody>
                <?php foreach ($log as $l): ?>
                    <tr><td><?= date('d.m.Y H:i', strtotime($l->zeit)) ?></td><td><?= Html::encode($namen[$l->user_id] ?? 'System') ?></td><td><?= Html::encode($l->aktion) ?></td><td><?= Html::encode($l->text) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </details>
    </div>
</div>
