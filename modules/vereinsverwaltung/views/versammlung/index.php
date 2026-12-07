<?php
/** @var \humhub\modules\vereinsverwaltung\models\Versammlung[] $alle */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\models\Versammlung;

$c = $this->context;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Versammlungen und Sitzungen</span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'versammlung']) ?>
        <?php if ($c->rechte->darf('versammlung.schreiben')): ?>
            <div class="d-flex gap-2 mb-3 flex-wrap">
                <a class="btn btn-sm btn-primary" href="<?= $c->url('versammlung/bearbeiten', ['art' => 'mv']) ?>"><i class="fa fa-plus"></i> Mitgliederversammlung</a>
                <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/bearbeiten', ['art' => 'amv']) ?>"><i class="fa fa-plus"></i> Außerordentliche MV</a>
                <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/bearbeiten', ['art' => 'vorstand']) ?>"><i class="fa fa-plus"></i> Vorstandssitzung</a>
                <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/bearbeiten', ['art' => 'sonstige']) ?>"><i class="fa fa-plus"></i> Eigene Sitzung (z. B. Gründungsversammlung)</a>
            </div>
        <?php endif ?>
        <?php if (!$alle): ?><p class="text-muted">Noch keine Versammlungen.</p><?php else: ?>
            <table class="table table-sm table-hover vv-tabelle">
                <thead><tr><th>Datum</th><th>Titel</th><th>Art</th><th>Einladung</th><th>Protokoll</th></tr></thead>
                <tbody>
                <?php foreach ($alle as $v): ?>
                    <tr>
                        <td><?= date('d.m.Y H:i', strtotime($v->beginn)) ?></td>
                        <td><a href="<?= $c->url('versammlung/ansehen', ['id' => $v->id]) ?>"><?= Html::encode($v->titel) ?></a></td>
                        <td class="small"><?= Html::encode($v->artText()) ?></td>
                        <td><?= $v->eingeladen_am ? '<span class="badge text-bg-success">' . date('d.m.', strtotime($v->eingeladen_am)) . '</span>' : '<span class="badge text-bg-warning">offen</span>' ?></td>
                        <td><?= $v->protokoll_status === 'freigegeben' ? '<span class="badge text-bg-success">freigegeben</span>' : ($v->protokoll ? '<span class="badge text-bg-info">Entwurf</span>' : '–') ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </div>
</div>
