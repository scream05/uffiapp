<?php
/**
 * @var int $jahr
 * @var string $status
 * @var \humhub\modules\vereinsverwaltung\models\Forderung[] $forderungen
 * @var int[] $jahre
 * @var array $probe
 * @var \humhub\modules\vereinsverwaltung\models\Lastschrift[] $lastschriften
 * @var string[] $sepaFehlt
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\models\Forderung;

$c = $this->context;
$schreiben = $c->rechte->darf('beitraege.schreiben');
$kasse = $c->rechte->darf('kasse.schreiben');
$d = fn($x) => $x ? date('d.m.Y', strtotime($x)) : '';
$summe = fn($st) => array_sum(array_map(fn($f) => (int)$f->betrag, array_filter($forderungen, fn($f) => in_array($f->status, (array)$st, true))));
$farbe = ['offen' => 'warning', 'lastschrift' => 'info', 'bezahlt' => 'success', 'erlassen' => 'secondary'];
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Beiträge</span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'beitrag']) ?>
        <div class="d-flex flex-wrap gap-1 mb-2">
            <a class="btn btn-sm <?= $status === 'offen' ? 'btn-primary' : 'btn-light' ?>" href="<?= $c->url('beitrag/index', ['status' => 'offen']) ?>">Alle offenen</a>
            <?php foreach ($jahre as $j): ?>
                <a class="btn btn-sm <?= $status !== 'offen' && $j === $jahr ? 'btn-primary' : 'btn-light' ?>" href="<?= $c->url('beitrag/index', ['jahr' => $j]) ?>"><?= $j ?></a>
            <?php endforeach ?>
        </div>

        <?php if ($schreiben && $status !== 'offen' && $probe): ?>
            <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><?= count($probe) ?> Mitglieder haben für <?= $jahr ?> noch keinen Beitrag (zusammen <?= Geld::format(array_sum(array_column($probe, 'betrag'))) ?>).</span>
                <?= Html::beginForm($c->url('beitrag/anlegen'), 'post', ['class' => 'm-0']) ?>
                <input type="hidden" name="jahr" value="<?= $jahr ?>"><button class="btn btn-sm btn-primary">Beiträge <?= $jahr ?> anlegen</button>
                <?= Html::endForm() ?>
            </div>
        <?php endif ?>

        <?php if ($forderungen): ?>
            <p>
                Offen: <strong><?= Geld::format($summe('offen')) ?></strong> ·
                im Einzug: <?= Geld::format($summe('lastschrift')) ?> ·
                bezahlt: <?= Geld::format($summe('bezahlt')) ?> ·
                erlassen: <?= Geld::format($summe('erlassen')) ?>
            </p>
        <?php endif ?>

        <?php if ($schreiben): ?>
            <div class="d-flex gap-2 mb-2 flex-wrap">
                <a class="btn btn-sm btn-primary" href="<?= $c->url('beitrag/lastschrift') ?>"><i class="fa fa-university"></i> Lastschrift vorbereiten</a>
                <?php if ($sepaFehlt): ?><span class="vv-hinweis align-self-center">Für Lastschriften fehlt noch: <?= Html::encode(implode(', ', $sepaFehlt)) ?></span><?php endif ?>
            </div>
        <?php endif ?>

        <?php if (!$forderungen): ?>
            <p class="text-muted">Keine Beiträge in dieser Ansicht.</p>
        <?php else: ?>
            <?= $schreiben ? Html::beginForm($c->url('beitrag/mahnen'), 'post', ['id' => 'vv-mahnen']) . Html::endForm() : '' ?>
            <div class="table-responsive">
                <table class="table table-sm vv-tabelle">
                    <thead><tr><?= $schreiben ? '<th></th>' : '' ?><th>Jahr</th><th>Nr.</th><th>Mitglied</th><th class="vv-zahl">Betrag</th><th>fällig</th><th>Stand</th><?= $schreiben ? '<th>Aktion</th>' : '' ?></tr></thead>
                    <tbody>
                    <?php foreach ($forderungen as $f):
                        $m = $f->mitglied; ?>
                        <tr>
                            <?php if ($schreiben): ?><td><?php if ($f->status === 'offen' && $f->istUeberfaellig() && $m->email): ?><input type="checkbox" name="ids[]" value="<?= $f->id ?>" form="vv-mahnen" title="für Erinnerung auswählen"><?php endif ?></td><?php endif ?>
                            <td><?= $f->jahr ?></td>
                            <td><?= $m->nr ?></td>
                            <td><a href="<?= $c->url('mitglied/ansehen', ['id' => $m->id]) ?>"><?= Html::encode($m->getListenName()) ?></a>
                                <span class="vv-hinweis"><?= $m->zahlweise === 'lastschrift' ? '· Lastschrift' : '· Überweisung' ?></span></td>
                            <td class="vv-zahl"><?= Geld::format($f->betrag) ?></td>
                            <td class="<?= $f->istUeberfaellig() ? 'vv-minus' : '' ?>"><?= $d($f->faellig) ?></td>
                            <td><span class="badge text-bg-<?= $farbe[$f->status] ?? 'light' ?>"><?= Html::encode(Forderung::STATUS[$f->status] ?? $f->status) ?></span>
                                <span class="vv-hinweis"><?= $f->bezahlt_am ? $d($f->bezahlt_am) : '' ?><?= $f->mahnstufe ? ' · ' . $f->mahnstufe . '. Erinnerung' : '' ?><?= $f->notiz ? ' · ' . Html::encode($f->notiz) : '' ?></span></td>
                            <?php if ($schreiben): ?>
                                <td>
                                    <?php if ($f->status === 'offen'): ?>
                                        <details><summary class="small">bearbeiten</summary>
                                            <?php if ($kasse): ?>
                                                <?= Html::beginForm($c->url('beitrag/zahlung'), 'post', ['class' => 'd-flex gap-1 my-1']) ?>
                                                <input type="hidden" name="id" value="<?= $f->id ?>">
                                                <input type="date" name="datum" value="<?= date('Y-m-d') ?>" class="form-control form-control-sm" style="width:9.5rem">
                                                <select name="konto" class="form-select form-select-sm" style="width:auto"><option value="bank">Bank</option><option value="bar">bar</option></select>
                                                <button class="btn btn-sm btn-success">bezahlt</button>
                                                <?= Html::endForm() ?>
                                            <?php endif ?>
                                            <?= Html::beginForm($c->url('beitrag/betrag'), 'post', ['class' => 'd-flex gap-1 my-1']) ?>
                                            <input type="hidden" name="id" value="<?= $f->id ?>">
                                            <input name="betrag" value="<?= Geld::feld($f->betrag) ?>" class="form-control form-control-sm" style="width:6rem" inputmode="decimal">
                                            <button class="btn btn-sm btn-light">Betrag ändern</button>
                                            <?= Html::endForm() ?>
                                            <?= Html::beginForm($c->url('beitrag/erlassen'), 'post', ['class' => 'd-flex gap-1 my-1', 'onsubmit' => "return confirm('Beitrag erlassen?')"]) ?>
                                            <input type="hidden" name="id" value="<?= $f->id ?>">
                                            <input name="grund" placeholder="Grund / Beschluss" class="form-control form-control-sm">
                                            <button class="btn btn-sm btn-light">erlassen</button>
                                            <?= Html::endForm() ?>
                                        </details>
                                    <?php elseif ($f->status === 'bezahlt' && $f->lastschrift_id && $kasse): ?>
                                        <details><summary class="small">Rücklastschrift</summary>
                                            <?= Html::beginForm($c->url('beitrag/ruecklastschrift'), 'post', ['class' => 'd-flex gap-1 my-1 flex-wrap', 'onsubmit' => "return confirm('Rücklastschrift buchen? Der Beitrag wird wieder offen.')"]) ?>
                                            <input type="hidden" name="id" value="<?= $f->id ?>">
                                            <input type="date" name="datum" value="<?= date('Y-m-d') ?>" class="form-control form-control-sm" style="width:9.5rem">
                                            <input name="gebuehr" placeholder="Gebühr €" class="form-control form-control-sm" style="width:6rem" inputmode="decimal">
                                            <button class="btn btn-sm btn-warning">buchen</button>
                                            <?= Html::endForm() ?>
                                        </details>
                                    <?php endif ?>
                                </td>
                            <?php endif ?>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php if ($schreiben): ?>
                <button class="btn btn-sm btn-light" form="vv-mahnen" onclick="return confirm('Erinnerung per Mail an alle ausgewählten Mitglieder senden?')"><i class="fa fa-envelope-o"></i> Erinnerung an Ausgewählte senden</button>
                <span class="vv-hinweis">Auswählbar sind überfällige Beiträge mit E-Mail. Ausschluss wegen Rückstand erst nach zwei Mahnungen und 12 Monaten (§ 6 Abs. 3).</span>
            <?php endif ?>
        <?php endif ?>

        <?php if ($lastschriften): ?>
            <h4 class="mt-4">Lastschrift-Einzüge</h4>
            <table class="table table-sm vv-tabelle">
                <thead><tr><th>Einzug am</th><th>Kennung</th><th class="vv-zahl">Anzahl</th><th class="vv-zahl">Summe</th><th>Stand</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($lastschriften as $l): ?>
                    <tr>
                        <td><?= $d($l->einzug_am) ?></td><td class="small"><?= Html::encode($l->msg_id) ?></td>
                        <td class="vv-zahl"><?= $l->anzahl ?></td><td class="vv-zahl"><?= Geld::format($l->summe) ?></td>
                        <td><?= ['vorbereitet' => 'vorbereitet', 'eingezogen' => 'gebucht', 'verworfen' => 'verworfen'][$l->status] ?? $l->status ?>
                            <span class="vv-hinweis"><?= $l->vorab_gesendet ?> Vorabinfos</span></td>
                        <td>
                            <?php if ($schreiben && $l->status !== 'verworfen'): ?>
                                <a class="btn btn-sm btn-light" href="<?= $c->url('beitrag/datei', ['id' => $l->id]) ?>" data-pjax-prevent download><i class="fa fa-download"></i> XML für die Bank</a>
                            <?php endif ?>
                            <?php if ($schreiben && $kasse && $l->status === 'vorbereitet'): ?>
                                <?= Html::beginForm($c->url('beitrag/gebucht'), 'post', ['class' => 'd-inline-flex gap-1 align-items-center']) ?>
                                <input type="hidden" name="id" value="<?= $l->id ?>">
                                <input type="date" name="datum" value="<?= Html::encode($l->einzug_am) ?>" class="form-control form-control-sm" style="width:9.5rem">
                                <button class="btn btn-sm btn-success" title="Nach der Gutschrift auf dem Konto">gutgeschrieben – buchen</button>
                                <?= Html::endForm() ?>
                                <?= Html::beginForm($c->url('beitrag/verwerfen'), 'post', ['class' => 'd-inline', 'onsubmit' => "return confirm('Einzug verwerfen? Nur, wenn die Datei NICHT bei der Bank eingereicht wurde.')"]) ?>
                                <input type="hidden" name="id" value="<?= $l->id ?>"><button class="btn btn-sm btn-link text-danger">verwerfen</button>
                                <?= Html::endForm() ?>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </div>
</div>
