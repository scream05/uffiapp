<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var array $empf
 * @var string $frist
 * @var string $betreff
 * @var string $text
 */

use humhub\helpers\Html;

$c = $this->context;
$zuSpaet = $v->istSatzungsMv() && date('Y-m-d') > $frist;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Einladung</span></div>
    <div class="panel-body vv-form">
        <?= $this->render('/_/tabs', ['aktiv' => 'versammlung']) ?>
        <h4 class="mt-0"><?= Html::encode($v->titel) ?> – <?= Html::encode($v->zeitText()) ?></h4>
        <?php if ($zuSpaet): ?>
            <div class="alert alert-danger">Die Einladungsfrist (<?= (int)$c->verein->get('mv_frist_tage') ?> Tage, § 11 Abs. 2) ist nicht mehr einzuhalten. Beschlüsse einer nicht fristgerecht eingeladenen Versammlung können unwirksam sein. Besser den Termin verschieben.</div>
        <?php endif ?>
        <p class="vv-hinweis">Geht an <?= count($empf['mail']) ?> Empfänger einzeln (niemand sieht die Adressen der anderen), mit Kalendereintrag als Anhang. „{name}“ wird durch den Namen ersetzt. Antworten gehen an die Vereins-E-Mail aus den Einstellungen.
            <?= $v->form !== 'praesenz' ? 'Der Zugang zur Online-Teilnahme wird automatisch am Ende angehängt.' : '' ?></p>
        <?= Html::beginForm() ?>
        <label class="form-label">Betreff</label>
        <input name="betreff" value="<?= Html::encode($betreff) ?>" class="form-control mb-2" maxlength="200">
        <label class="form-label">Text</label>
        <textarea name="text" rows="22" class="form-control"><?= Html::encode($text) ?></textarea>
        <?php if ($zuSpaet): ?>
            <div class="form-check mt-2"><input type="checkbox" class="form-check-input" name="frist_ok" value="1" id="vv-frist"><label class="form-check-label" for="vv-frist">Trotzdem senden (z. B. Nachtrag zu einer fristgerechten Einladung)</label></div>
        <?php endif ?>
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary" onclick="return confirm('Einladung jetzt an <?= count($empf['mail']) ?> Empfänger senden?')"><i class="fa fa-paper-plane"></i> Senden</button>
            <a class="btn btn-light" href="<?= $c->url('versammlung/ansehen', ['id' => $v->id]) ?>">Abbrechen</a>
        </div>
        <?= Html::endForm() ?>
    </div>
</div>
