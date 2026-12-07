<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Mitglied[] $mitglieder
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 */

use humhub\helpers\Html;

$c = $this->context;
$da = $v->anwesendIds();
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Protokoll</span></div>
    <div class="panel-body vv-form">
        <?= $this->render('/_/tabs', ['aktiv' => 'versammlung']) ?>
        <h4 class="mt-0"><?= Html::encode($v->titel) ?> – <?= Html::encode($v->zeitText()) ?></h4>
        <?= Html::beginForm() ?>
        <div class="row">
            <div class="col-md-5"><label class="form-label">Versammlungsleitung</label><input name="leitung" value="<?= Html::encode($v->leitung) ?>" class="form-control"></div>
            <div class="col-md-5"><label class="form-label">Protokollführung</label><input name="protokollfuehrung" value="<?= Html::encode($v->protokollfuehrung) ?>" class="form-control"></div>
            <div class="col-md-2"><label class="form-label">Gäste</label><input type="number" min="0" name="gaeste" value="<?= Html::encode($v->gaeste) ?>" class="form-control"></div>
        </div>
        <details <?= $da ? '' : 'open' ?> class="mb-2"><summary><strong>Anwesende Mitglieder</strong> (<span id="vv-anz"><?= count($da) ?></span>)</summary>
            <div class="d-flex flex-wrap gap-3 mt-2">
                <?php foreach ($mitglieder as $m): $stimme = isset($saetze[$m->art]) && $saetze[$m->art]->stimmrecht; ?>
                    <label class="form-check"><input type="checkbox" class="form-check-input vv-anw" name="anwesend[]" value="<?= $m->id ?>" <?= in_array((int)$m->id, $da, true) ? 'checked' : '' ?>>
                        <?= Html::encode($m->getListenName()) ?><?= $stimme ? '' : ' <span class="vv-hinweis">(ohne Stimme)</span>' ?></label>
                <?php endforeach ?>
            </div>
        </details>
        <label class="form-label">Verlauf und Beschlüsse (je TOP; Beschlüsse mit Wortlaut und Abstimmungsergebnis)</label>
        <textarea name="protokoll" rows="24" class="form-control" style="font-family:inherit"><?= Html::encode($v->protokoll) ?></textarea>
        <p class="vv-hinweis">Kopfdaten (Datum, Ort, Leitung, Anwesenheit, Einladung) ergänzt die Druckfassung automatisch. Nur Beschlüsse und Wesentliches festhalten, keine wörtlichen Redebeiträge.</p>
        <button class="btn btn-primary">Entwurf speichern</button>
        <a class="btn btn-light" href="<?= $c->url('versammlung/ansehen', ['id' => $v->id]) ?>">Abbrechen</a>
        <?= Html::endForm() ?>
    </div>
</div>
<script>
    document.querySelectorAll('.vv-anw').forEach(e => e.addEventListener('change', () => document.getElementById('vv-anz').textContent = document.querySelectorAll('.vv-anw:checked').length));
</script>
