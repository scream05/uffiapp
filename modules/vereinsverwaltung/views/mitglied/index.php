<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Mitglied[] $mitglieder
 * @var array $anzahl
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\models\Mitglied;

$c = $this->context;
$filter = ['aktiv' => 'Mitglieder', 'antrag' => 'Anträge', 'ausgetreten' => 'Ehemalige', 'alle' => 'Alle'];
$zahl = fn($s) => $s === 'alle' ? array_sum($anzahl) : ($s === 'ausgetreten' ? ($anzahl['ausgetreten'] ?? 0) + ($anzahl['abgelehnt'] ?? 0) + ($anzahl['geloescht'] ?? 0) : ($anzahl[$s] ?? 0));
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Mitglieder</span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'mitglied']) ?>
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
            <div class="btn-group">
                <?php foreach ($filter as $k => $n): ?>
                    <a class="btn btn-sm <?= $status === $k ? 'btn-primary' : 'btn-light' ?>" href="<?= $c->url('mitglied/index', ['status' => $k]) ?>"><?= $n ?> (<?= $zahl($k) ?>)</a>
                <?php endforeach ?>
            </div>
            <form method="post" action="<?= $c->url('mitglied/index', ['status' => $status]) ?>" class="d-flex gap-1">
                <input type="hidden" name="<?= Html::encode(Yii::$app->request->csrfParam) ?>" value="<?= Html::encode(Yii::$app->request->csrfToken) ?>">
                <select name="art" class="form-select form-select-sm" style="width:auto">
                    <option value="">alle Arten</option>
                    <?php foreach ($saetze as $s): ?><option value="<?= Html::encode($s->art) ?>" <?= $art === $s->art ? 'selected' : '' ?>><?= Html::encode($s->bezeichnung) ?></option><?php endforeach ?>
                </select>
                <input type="search" name="q" value="<?= Html::encode($q) ?>" class="form-control form-control-sm" placeholder="Name, E-Mail, Nr.">
                <button class="btn btn-sm btn-light">Suchen</button>
            </form>
        </div>
        <div class="d-flex gap-2 mb-2 flex-wrap">
            <?php if ($c->rechte->darf('mitglieder.schreiben')): ?>
                <a class="btn btn-primary btn-sm" href="<?= $c->url('mitglied/bearbeiten') ?>"><i class="fa fa-plus"></i> Mitglied aufnehmen</a>
            <?php endif ?>
            <a class="btn btn-light btn-sm" href="<?= $c->url('mitglied/export') ?>" data-pjax-prevent download><i class="fa fa-download"></i> Liste (CSV)</a>
            <?php if ($c->rechte->darf('bank')): ?>
                <a class="btn btn-light btn-sm" href="<?= $c->url('mitglied/export', ['bank' => 1]) ?>" data-pjax-prevent download><i class="fa fa-download"></i> mit Bankdaten</a>
            <?php endif ?>
        </div>
        <?php if (!$mitglieder): ?>
            <p class="text-muted">Keine Einträge.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover vv-tabelle">
                    <thead><tr><th>Nr.</th><th>Name</th><th>Art</th><th>Ort</th><th>E-Mail</th><th>Eintritt</th><th class="vv-zahl">Beitrag</th><th>Zahlweise</th><?= $status !== 'aktiv' ? '<th>Status</th>' : '' ?></tr></thead>
                    <tbody>
                    <?php foreach ($mitglieder as $m): ?>
                        <tr>
                            <td><?= $m->nr ?></td>
                            <td><a href="<?= $c->url('mitglied/ansehen', ['id' => $m->id]) ?>"><?= Html::encode($m->getListenName()) ?></a></td>
                            <td><?= Html::encode($saetze[$m->art]->bezeichnung ?? $m->art) ?></td>
                            <td><?= Html::encode($m->ort) ?></td>
                            <td><?= $m->email ? Html::encode($m->email) : '<span class="text-warning">keine – Post</span>' ?></td>
                            <td><?= $m->eintritt ? date('d.m.Y', strtotime($m->eintritt)) : '' ?></td>
                            <td class="vv-zahl"><?= Geld::format($m->jahresbeitrag($saetze)) ?></td>
                            <td><?= $m->zahlweise === 'lastschrift' ? ($m->lastschriftFaehig() ? 'Lastschrift' : '<span class="text-danger">Lastschrift (Daten fehlen)</span>') : 'Überweisung' ?></td>
                            <?= $status !== 'aktiv' ? '<td>' . Html::encode(Mitglied::STATUS[$m->status] ?? $m->status) . '</td>' : '' ?>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
        <p class="vv-hinweis">Nur für Personen mit Rolle im Verein sichtbar. Jeder Export und jede Ansicht der IBAN wird protokolliert. Exportierte Listen nach Gebrauch löschen.</p>
    </div>
</div>
