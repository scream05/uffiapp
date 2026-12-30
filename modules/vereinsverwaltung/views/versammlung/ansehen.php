<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var array $empfaenger
 * @var \humhub\modules\vereinsverwaltung\models\Versand[] $versand
 * @var string $frist
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung[] $anmeldungen
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung $neu
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\models\Versammlung;

$c = $this->context;
$schreiben = $c->rechte->darf('versammlung.schreiben');
$tops = $v->tops();
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· <?= Html::encode($v->artText()) ?></span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'versammlung']) ?>
        <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
                <h3 class="mt-0"><?= Html::encode($v->titel) ?></h3>
                <p><?= Html::encode($v->zeitText()) ?> · <?= Html::encode(Versammlung::FORMEN[$v->form] ?? '') ?><?= $v->ort ? ' · ' . Html::encode($v->ort) : '' ?></p>
            </div>
            <?php if ($schreiben): ?>
                <div><a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/bearbeiten', ['id' => $v->id]) ?>"><i class="fa fa-pencil"></i> Bearbeiten</a></div>
            <?php endif ?>
        </div>
        <h4>Tagesordnung</h4>
        <ol><?php foreach ($tops as $t): ?><li><?= Html::encode($t) ?></li><?php endforeach ?></ol>

        <h4>Einladung</h4>
        <?php if ($v->eingeladen_am): ?>
            <p><span class="badge text-bg-success">verschickt</span> am <?= date('d.m.Y H:i', strtotime($v->eingeladen_am)) ?></p>
        <?php else: ?>
            <p><span class="badge text-bg-warning">noch nicht verschickt</span>
                <?php if ($v->istSatzungsMv()): ?>
                    – spätestens am <strong><?= date('d.m.Y', strtotime($frist)) ?></strong> (<?= (int)$c->verein->get('mv_frist_tage') ?> Tage Frist, § 11 Abs. 2)
                    <?= date('Y-m-d') > $frist ? '<span class="vv-minus">– Frist nicht mehr einzuhalten!</span>' : '' ?>
                <?php endif ?></p>
        <?php endif ?>
        <p class="vv-hinweis"><?= count($empfaenger['mail']) ?> Empfänger per E-Mail<?= $empfaenger['post'] ? ', ' . count($empfaenger['post']) . ' ohne E-Mail (Post)' : '' ?>.</p>
        <?php if ($schreiben): ?>
            <a class="btn btn-sm btn-primary" href="<?= $c->url('versammlung/einladen', ['id' => $v->id]) ?>"><i class="fa fa-envelope-o"></i> <?= $v->eingeladen_am ? 'Erneut einladen / Nachtrag' : 'Einladung bearbeiten und Vorschau' ?></a>
        <?php endif ?>
        <?php if ($empfaenger['post']): ?>
            <details class="mt-2"><summary>Per Post einzuladen (<?= count($empfaenger['post']) ?>)</summary>
                <ul><?php foreach ($empfaenger['post'] as $m): ?><li><?= Html::encode($m->getName() . ', ' . trim($m->strasse . ', ' . $m->plz . ' ' . $m->ort, ', ')) ?></li><?php endforeach ?></ul>
            </details>
        <?php endif ?>

        <?= $this->render('_anmeldungen', ['v' => $v, 'anmeldungen' => $anmeldungen, 'neu' => $neu, 'schreiben' => $schreiben]) ?>

        <h4 class="mt-4">Protokoll</h4>
        <?php if ($v->protokoll_status === 'freigegeben'): ?>
            <p><span class="badge text-bg-success">freigegeben</span> am <?= date('d.m.Y', strtotime($v->protokoll_freigegeben_am)) ?>
                <?= $v->protokoll_versandt_am ? ' · versandt am ' . date('d.m.Y', strtotime($v->protokoll_versandt_am)) : '' ?></p>
        <?php elseif ($v->protokoll): ?>
            <p><span class="badge text-bg-info">Entwurf</span></p>
        <?php endif ?>
        <?php if ($v->protokoll): ?>
            <pre style="white-space:pre-wrap;font-family:inherit;background:var(--bs-tertiary-bg,#f6f6f6);padding:.75rem;border-radius:.4rem"><?= Html::encode($v->protokoll) ?></pre>
        <?php endif ?>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/druck', ['id' => $v->id, 'was' => 'anwesenheit']) ?>" target="_blank" data-pjax-prevent><i class="fa fa-print"></i> Anwesenheitsliste</a>
            <?php if ($v->protokoll): ?>
                <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/druck', ['id' => $v->id]) ?>" target="_blank" data-pjax-prevent><i class="fa fa-print"></i> Protokoll drucken / PDF</a>
            <?php endif ?>
            <?php if ($schreiben && $v->protokoll_status !== 'freigegeben'): ?>
                <a class="btn btn-sm btn-primary" href="<?= $c->url('versammlung/protokoll', ['id' => $v->id]) ?>"><i class="fa fa-pencil"></i> Protokoll schreiben</a>
                <?php if ($v->protokoll): ?>
                    <?= Html::beginForm($c->url('versammlung/freigeben', ['id' => $v->id]), 'post', ['class' => 'd-inline', 'onsubmit' => "return confirm('Protokoll freigeben? Danach ist es nicht mehr änderbar.')"]) ?>
                    <button class="btn btn-sm btn-success"><i class="fa fa-check"></i> Freigeben</button>
                    <?= Html::endForm() ?>
                <?php endif ?>
            <?php endif ?>
            <?php if ($schreiben && $v->protokoll_status === 'freigegeben'): ?>
                <?= Html::beginForm($c->url('versammlung/protokoll-senden', ['id' => $v->id]), 'post', ['class' => 'd-inline', 'onsubmit' => "return confirm('Protokoll per Mail an alle " . count($empfaenger['mail']) . " Empfänger senden?')"]) ?>
                <button class="btn btn-sm btn-primary"><i class="fa fa-envelope-o"></i> An <?= $v->istMv() ? 'Mitglieder' : 'Vorstand' ?> senden</button>
                <?= Html::endForm() ?>
                <?php if (in_array('vorsitz', $c->rechte->rollen, true)): ?>
                    <?= Html::beginForm($c->url('versammlung/freigeben', ['id' => $v->id]), 'post', ['class' => 'd-inline']) ?>
                    <input type="hidden" name="zurueck" value="1"><button class="btn btn-sm btn-link">Freigabe zurücknehmen</button>
                    <?= Html::endForm() ?>
                <?php endif ?>
            <?php endif ?>
        </div>

        <?php if ($versand): ?>
            <details class="mt-4"><summary>Versandnachweis (<?= count($versand) ?>)</summary>
                <table class="table table-sm small"><thead><tr><th>Zeit</th><th>Anlass</th><th>E-Mail</th><th>Ergebnis</th></tr></thead><tbody>
                    <?php foreach ($versand as $s): ?>
                        <tr><td><?= date('d.m.Y H:i', strtotime($s->gesendet_am)) ?></td><td><?= Html::encode($s->anlass) ?></td><td><?= Html::encode((string)$s->email) ?></td><td><?= $s->ok ? 'versandt' : '<span class="vv-minus">Fehler</span>' ?></td></tr>
                    <?php endforeach ?>
                </tbody></table>
            </details>
        <?php endif ?>
    </div>
</div>
