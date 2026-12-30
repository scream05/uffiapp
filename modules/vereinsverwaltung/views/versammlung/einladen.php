<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var array $empf
 * @var string $frist
 * @var string $betreff
 * @var string $text
 * @var array|null $vorschau Name + HTML der Mail
 * @var string|null $fehler
 */

use humhub\helpers\Html;

$c = $this->context;
$zuSpaet = $v->istSatzungsMv() && date('Y-m-d') > $frist;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Einladung</span></div>
    <div class="panel-body vv-form">
        <?= $this->render('/_/tabs', ['aktiv' => 'versammlung']) ?>
        <?php if ($fehler): ?><div class="alert alert-danger"><?= Html::encode($fehler) ?></div><?php endif ?>
        <h4 class="mt-0"><?= Html::encode($v->titel) ?> – <?= Html::encode($v->zeitText()) ?></h4>
        <?php if ($zuSpaet): ?>
            <div class="alert alert-danger">Die Einladungsfrist (<?= (int)$c->verein->get('mv_frist_tage') ?> Tage, § 11 Abs. 2) ist nicht mehr einzuhalten. Beschlüsse einer nicht fristgerecht eingeladenen Versammlung können unwirksam sein. Besser den Termin verschieben.</div>
        <?php endif ?>
        <p class="vv-hinweis">Geht an <?= count($empf['mail']) ?> Empfänger einzeln (niemand sieht die Adressen der anderen), mit Kalendereintrag als Anhang. „{name}“ wird durch den Namen ersetzt. Antworten gehen an die Vereins-E-Mail aus den Einstellungen.
            <?= $v->form !== 'praesenz' ? 'Der Zugang zur Online-Teilnahme wird automatisch am Ende angehängt.' : '' ?></p>
        <?php if ($vorschau): ?>
            <div class="border rounded p-3 mb-3" id="vv-vorschau">
                <h5 class="mt-0">Vorschau</h5>
                <p class="vv-hinweis">So kommt die Mail bei <?= Html::encode($vorschau['name']) ?> an. Verschickt und gespeichert wurde nichts – zum Behalten unten auf „Speichern“ tippen.</p>
                <p class="mb-2"><strong>Von:</strong> <?= Html::encode($c->verein->get('name')) ?><br>
                    <strong>Betreff:</strong> <?= Html::encode($betreff) ?><br>
                    <strong>Anhang:</strong> termin.ics (Kalendereintrag)</p>
                <iframe title="Vorschau der Einladungsmail" sandbox="" srcdoc="<?= Html::encode($vorschau['html']) ?>" style="width:100%;height:650px;border:1px solid var(--bs-border-color, #ddd);border-radius:.4rem;background:#fff"></iframe>
            </div>
        <?php endif ?>
        <?= Html::beginForm() ?>
        <label class="form-label">Betreff</label>
        <input name="betreff" value="<?= Html::encode($betreff) ?>" class="form-control mb-2" maxlength="200">
        <label class="form-label">Text</label>
        <textarea name="text" rows="22" class="form-control"><?= Html::encode($text) ?></textarea>
        <p class="vv-hinweis mt-1 mb-0">Gespeicherter Text ändert sich nicht mit, wenn Termin oder Tagesordnung später geändert werden. Textfeld leeren und speichern holt die Vorlage zurück.</p>
        <?php if ($zuSpaet): ?>
            <div class="form-check mt-2"><input type="checkbox" class="form-check-input" name="frist_ok" value="1" id="vv-frist"><label class="form-check-label" for="vv-frist">Trotzdem senden (z. B. Nachtrag zu einer fristgerechten Einladung)</label></div>
        <?php endif ?>
        <div class="mt-3 d-flex flex-wrap gap-2">
            <?php /* „Speichern“ steht zuerst: Die Eingabetaste im Betreff löst den ersten Knopf aus und darf nicht senden */ ?>
            <button class="btn btn-primary" name="aktion" value="speichern"><i class="fa fa-save"></i> Speichern</button>
            <button class="btn btn-secondary" name="aktion" value="vorschau"><i class="fa fa-eye"></i> Vorschau</button>
            <button class="btn btn-danger" name="aktion" value="senden" onclick="return confirm('Einladung jetzt an <?= count($empf['mail']) ?> Empfänger senden?')"><i class="fa fa-paper-plane"></i> An <?= count($empf['mail']) ?> Empfänger senden</button>
            <a class="btn btn-light" href="<?= $c->url('versammlung/ansehen', ['id' => $v->id]) ?>">Zurück</a>
        </div>
        <?= Html::endForm() ?>
    </div>
</div>
