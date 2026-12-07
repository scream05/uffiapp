<?php
/**
 * @var int $jahr
 * @var string $konto
 * @var int[] $jahre
 * @var \humhub\modules\vereinsverwaltung\models\Buchung[] $buchungen
 * @var array $anfang
 * @var array $ende
 * @var bool $abgeschlossen
 * @var \humhub\modules\vereinsverwaltung\models\Pruefung[] $pruefungen
 * @var bool $leer
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\models\Buchung;
use humhub\modules\vereinsverwaltung\models\Pruefung;

$c = $this->context;
$schreiben = $c->rechte->darf('kasse.schreiben') && !$abgeschlossen;
$alt = Yii::$app->session->getFlash('vv-formular', []);
$nr = [];
foreach ($buchungen as $b) {
    $nr[$b->id] = $b->beleg_nr;
}
$kats = ['ein' => [], 'aus' => []];
foreach (Buchung::KATEGORIEN as $k => [$n, $s, $r]) {
    if ($k === 'transit') {
        continue;
    }
    if ($r >= 0) $kats['ein'][$k] = $n;
    if ($r <= 0) $kats['aus'][$k] = $n;
}
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Kasse</span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'kasse']) ?>
        <div class="d-flex flex-wrap gap-1 mb-2 align-items-center">
            <?php foreach ($jahre as $j): ?>
                <a class="btn btn-sm <?= $j === $jahr ? 'btn-primary' : 'btn-light' ?>" href="<?= $c->url('kasse/index', ['jahr' => $j]) ?>"><?= $j ?></a>
            <?php endforeach ?>
            <span class="ms-2"></span>
            <?php foreach (['' => 'alle Konten'] + Buchung::KONTEN as $k => $n): ?>
                <a class="btn btn-sm <?= $konto === $k ? 'btn-secondary' : 'btn-light' ?>" href="<?= $c->url('kasse/index', ['jahr' => $jahr, 'konto' => $k]) ?>"><?= $n ?></a>
            <?php endforeach ?>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach (Buchung::KONTEN as $k => $n): ?>
                <div class="vv-kachel"><div class="vv-hinweis"><?= $n ?></div>
                    <div class="gross"><?= Geld::format($ende[$k]) ?></div>
                    <div class="vv-hinweis">1.1.: <?= Geld::format($anfang[$k]) ?> · 31.12.: <?= Geld::format($ende[$k]) ?></div></div>
            <?php endforeach ?>
            <div class="vv-kachel"><div class="vv-hinweis">Auswertung</div>
                <a href="<?= $c->url('kasse/bericht', ['jahr' => $jahr]) ?>" target="_blank" data-pjax-prevent>Kassenbericht <?= $jahr ?></a><br>
                <a href="<?= $c->url('kasse/export', ['jahr' => $jahr]) ?>" data-pjax-prevent download>Kassenbuch als CSV</a></div>
        </div>

        <?php if ($abgeschlossen): ?>
            <div class="alert alert-secondary">Das Geschäftsjahr <?= $jahr ?> ist abgeschlossen.</div>
        <?php endif ?>

        <?php if ($schreiben): ?>
            <details class="mb-3" <?= $alt || $leer ? 'open' : '' ?>>
                <summary class="btn btn-sm btn-primary"><i class="fa fa-plus"></i> Buchung erfassen</summary>
                <?= Html::beginForm($c->url('kasse/buchen'), 'post', ['enctype' => 'multipart/form-data', 'class' => 'vv-form mt-2', 'data-pjax-prevent' => true]) ?>
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label">Art</label>
                        <select name="richtung" class="form-select" id="vv-richtung">
                            <option value="ein" <?= ($alt['richtung'] ?? '') !== 'aus' ? 'selected' : '' ?>>Einnahme</option>
                            <option value="aus" <?= ($alt['richtung'] ?? '') === 'aus' ? 'selected' : '' ?>>Ausgabe</option>
                        </select></div>
                    <div class="col-md-3"><label class="form-label">Datum (laut Kontoauszug/Beleg)</label><input type="date" name="datum" value="<?= Html::encode($alt['datum'] ?? date('Y-m-d')) ?>" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Konto</label><?= Html::dropDownList('konto', $alt['konto'] ?? 'bank', Buchung::KONTEN, ['class' => 'form-select']) ?></div>
                    <div class="col-md-3"><label class="form-label">Betrag (€)</label><input name="betrag" value="<?= Html::encode($alt['betrag'] ?? '') ?>" class="form-control" inputmode="decimal" placeholder="0,00" required></div>
                    <div class="col-md-6"><label class="form-label">Buchungstext</label><input name="text" value="<?= Html::encode($alt['text'] ?? '') ?>" class="form-control" maxlength="255" required placeholder="z. B. Serverkosten Januar"></div>
                    <div class="col-md-6"><label class="form-label">Zahlungspartner (freiwillig)</label><input name="partner" value="<?= Html::encode($alt['partner'] ?? '') ?>" class="form-control" maxlength="150"></div>
                    <div class="col-md-6"><label class="form-label">Kategorie</label>
                        <select name="kategorie" class="form-select" id="vv-kategorie">
                            <optgroup label="Einnahmen"><?php foreach ($kats['ein'] as $k => $n): ?><option value="<?= $k ?>" data-sph="<?= Buchung::KATEGORIEN[$k][1] ?>" <?= ($alt['kategorie'] ?? '') === $k ? 'selected' : '' ?>><?= Html::encode($n) ?></option><?php endforeach ?></optgroup>
                            <optgroup label="Ausgaben"><?php foreach ($kats['aus'] as $k => $n): ?><option value="<?= $k ?>" data-sph="<?= Buchung::KATEGORIEN[$k][1] ?>" <?= ($alt['kategorie'] ?? '') === $k ? 'selected' : '' ?>><?= Html::encode($n) ?></option><?php endforeach ?></optgroup>
                        </select></div>
                    <div class="col-md-6"><label class="form-label">Bereich (Sphäre)</label><?= Html::dropDownList('sphaere', $alt['sphaere'] ?? 'ideell', Buchung::SPHAEREN, ['class' => 'form-select', 'id' => 'vv-sphaere']) ?></div>
                    <div class="col-md-12"><label class="form-label">Beleg (PDF, JPG oder PNG, höchstens 10 MB)</label><input type="file" name="beleg" accept=".pdf,.jpg,.jpeg,.png" class="form-control"></div>
                </div>
                <p class="vv-hinweis mt-2">Keine Buchung ohne Beleg. Buchungen lassen sich nicht ändern oder löschen; Fehler per „Storno“ korrigieren. Anfangsbestand: Kategorie „Anfangsbestand (Eröffnung)“, Bereich „Geldtransit“.</p>
                <button class="btn btn-primary">Buchen</button>
                <?= Html::endForm() ?>
            </details>
            <script>
                (function () {
                    var k = document.getElementById('vv-kategorie'), s = document.getElementById('vv-sphaere');
                    if (k && s) k.addEventListener('change', function () { var o = k.options[k.selectedIndex]; if (o && o.dataset.sph) s.value = o.dataset.sph; });
                })();
            </script>
            <details class="mb-3">
                <summary class="btn btn-sm btn-light"><i class="fa fa-exchange"></i> Geld zwischen Bank und Barkasse</summary>
                <?= Html::beginForm($c->url('kasse/umbuchen'), 'post', ['class' => 'd-flex flex-wrap gap-2 mt-2 align-items-end']) ?>
                <div><label class="form-label">Richtung</label><select name="von" class="form-select"><option value="bank">Bank → Barkasse (Abhebung)</option><option value="bar">Barkasse → Bank (Einzahlung)</option></select></div>
                <div><label class="form-label">Datum</label><input type="date" name="datum" value="<?= date('Y-m-d') ?>" class="form-control"></div>
                <div><label class="form-label">Betrag (€)</label><input name="betrag" class="form-control" inputmode="decimal" style="width:8rem"></div>
                <button class="btn btn-light">Umbuchen</button>
                <?= Html::endForm() ?>
            </details>
        <?php endif ?>

        <?php if (!$buchungen): ?>
            <p class="text-muted">Keine Buchungen in <?= $jahr ?>.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm vv-tabelle">
                    <thead><tr><th>Beleg</th><th>Datum</th><th>Konto</th><th>Text</th><th>Kategorie</th><th class="vv-zahl">Betrag</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($buchungen as $b): ?>
                        <tr style="<?= $b->storniert_durch || $b->storno_von ? 'opacity:.6' : '' ?>">
                            <td class="small"><?= Html::encode($b->beleg_nr) ?></td>
                            <td><?= date('d.m.Y', strtotime($b->datum)) ?></td>
                            <td><?= $b->konto === 'bar' ? 'bar' : 'Bank' ?></td>
                            <td><?= Html::encode($b->text) ?><?= $b->partner ? '<br><span class="vv-hinweis">' . Html::encode($b->partner) . '</span>' : '' ?>
                                <?= $b->storniert_durch ? '<br><span class="vv-hinweis">storniert durch ' . Html::encode($nr[$b->storniert_durch] ?? '') . '</span>' : '' ?></td>
                            <td class="small"><?= Html::encode($b->kategorieText()) ?><br><span class="vv-hinweis"><?= Html::encode(Buchung::SPHAEREN[$b->sphaere] ?? '') ?></span></td>
                            <td class="vv-zahl <?= $b->betrag < 0 ? 'vv-minus' : '' ?>"><?= Geld::format($b->betrag, true) ?></td>
                            <td class="small">
                                <?php if ($b->beleg_datei): ?>
                                    <a href="<?= $c->url('kasse/beleg', ['id' => $b->id]) ?>" target="_blank" data-pjax-prevent title="<?= Html::encode($b->beleg_name) ?>"><i class="fa fa-paperclip"></i> Beleg</a>
                                <?php elseif ($schreiben && !$b->storno_von && $b->kategorie !== 'transit'): ?>
                                    <details><summary class="text-warning">Beleg fehlt</summary>
                                        <?= Html::beginForm($c->url('kasse/beleg-hochladen'), 'post', ['enctype' => 'multipart/form-data', 'class' => 'd-flex gap-1 mt-1', 'data-pjax-prevent' => true]) ?>
                                        <input type="hidden" name="id" value="<?= $b->id ?>"><input type="file" name="beleg" accept=".pdf,.jpg,.jpeg,.png" class="form-control form-control-sm" style="max-width:12rem" required>
                                        <button class="btn btn-sm btn-light" title="Beleg hochladen"><i class="fa fa-upload"></i></button>
                                        <?= Html::endForm() ?>
                                    </details>
                                <?php elseif ($b->storno_von || $b->kategorie === 'transit'): ?>
                                <?php else: ?>
                                    <span class="text-warning">kein Beleg</span>
                                <?php endif ?>
                                <?php if ($schreiben && !$b->storniert_durch && !$b->storno_von): ?>
                                    <details><summary>Storno</summary>
                                        <?= Html::beginForm($c->url('kasse/stornieren'), 'post', ['class' => 'd-flex gap-1 mt-1', 'onsubmit' => "return confirm('Buchung stornieren? Es entsteht eine Gegenbuchung mit heutigem Datum.')"]) ?>
                                        <input type="hidden" name="id" value="<?= $b->id ?>"><input name="grund" placeholder="Grund" class="form-control form-control-sm" required>
                                        <button class="btn btn-sm btn-warning">stornieren</button>
                                        <?= Html::endForm() ?>
                                    </details>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>

        <h4 class="mt-4">Kassenprüfung <?= $jahr ?></h4>
        <?php if (!$pruefungen): ?><p class="text-muted">Noch kein Prüfvermerk.</p><?php endif ?>
        <?php foreach ($pruefungen as $p): ?>
            <p><strong><?= date('d.m.Y', strtotime($p->geprueft_am)) ?></strong> – <?= Html::encode($p->pruefer) ?>: <?= Html::encode(Pruefung::ERGEBNIS[$p->ergebnis] ?? '') ?>
                <?= $p->bericht ? '<br><span class="vv-hinweis">' . nl2br(Html::encode($p->bericht)) . '</span>' : '' ?></p>
        <?php endforeach ?>
        <?php if ($c->rechte->darf('kasse.pruefen')): ?>
            <details><summary class="btn btn-sm btn-light">Prüfvermerk eintragen</summary>
                <?= Html::beginForm($c->url('kasse/pruefung'), 'post', ['class' => 'vv-form mt-2']) ?>
                <input type="hidden" name="jahr" value="<?= $jahr ?>">
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label">Geprüft am</label><input type="date" name="geprueft_am" value="<?= date('Y-m-d') ?>" class="form-control"></div>
                    <div class="col-md-5"><label class="form-label">Prüfer/innen</label><input name="pruefer" class="form-control" value="<?= Html::encode(Yii::$app->user->getIdentity()->displayName) ?>"></div>
                    <div class="col-md-4"><label class="form-label">Ergebnis</label><?= Html::dropDownList('ergebnis', 'ohne', Pruefung::ERGEBNIS, ['class' => 'form-select']) ?></div>
                    <div class="col-12"><label class="form-label">Bericht / Hinweise</label><textarea name="bericht" rows="3" class="form-control" placeholder="Geprüft: Kassenbuch, Kontoauszüge, Belege (Stichprobe), Barkasse gezählt …"></textarea></div>
                </div>
                <button class="btn btn-primary btn-sm mt-2">Speichern</button>
                <?= Html::endForm() ?>
            </details>
        <?php endif ?>

        <?php if ($c->rechte->darf('kasse.schreiben') && !$abgeschlossen && $jahr < (int)date('Y')): ?>
            <hr>
            <?= Html::beginForm($c->url('kasse/abschliessen'), 'post', ['onsubmit' => "return confirm('Geschäftsjahr $jahr endgültig abschließen? Danach sind keine Buchungen mit Datum $jahr mehr möglich.')"]) ?>
            <input type="hidden" name="jahr" value="<?= $jahr ?>">
            <button class="btn btn-sm btn-outline-secondary">Geschäftsjahr <?= $jahr ?> abschließen</button>
            <span class="vv-hinweis">Nach dem letzten Kontoauszug des Jahres, möglichst nach der Kassenprüfung.</span>
            <?= Html::endForm() ?>
        <?php endif ?>
    </div>
</div>
