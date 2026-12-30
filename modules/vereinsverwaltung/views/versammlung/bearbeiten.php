<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var bool $neu
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\models\Versammlung;

$c = $this->context;
$fehler = fn($a) => $v->hasErrors($a) ? '<div class="invalid-feedback d-block">' . Html::encode($v->getFirstError($a)) . '</div>' : '';
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· <?= $neu ? 'Neue Versammlung' : 'Versammlung bearbeiten' ?></span></div>
    <div class="panel-body vv-form">
        <?= $this->render('/_/tabs', ['aktiv' => 'versammlung']) ?>
        <?= Html::beginForm() ?>
        <div class="row">
            <div class="col-md-4"><label class="form-label">Art</label><?= Html::dropDownList('Versammlung[art]', $v->art, Versammlung::ARTEN, ['class' => 'form-select', 'id' => 'vv-art']) ?></div>
            <div class="col-md-8"><label class="form-label">Titel</label><?= Html::textInput('Versammlung[titel]', $v->titel, ['class' => 'form-control', 'maxlength' => 200, 'placeholder' => $v->art === 'sonstige' ? 'leer = Name der Sitzungsart' : '']) ?><?= $fehler('titel') ?></div>
            <div class="col-md-8 vv-eigene"><label class="form-label"><?= Html::encode($v->getAttributeLabel('art_name')) ?></label><?= Html::textInput('Versammlung[art_name]', $v->art_name, ['class' => 'form-control', 'maxlength' => 100, 'placeholder' => 'z. B. Gründungsversammlung, Klausurtagung, Mitgliedertreffen']) ?><?= $fehler('art_name') ?></div>
            <div class="col-md-4 vv-eigene"><label class="form-label"><?= Html::encode($v->getAttributeLabel('kreis')) ?></label><?= Html::dropDownList('Versammlung[kreis]', $v->kreis ?: 'mitglieder', Versammlung::KREISE, ['class' => 'form-select']) ?><?= $fehler('kreis') ?></div>
            <div class="col-md-4"><label class="form-label">Beginn</label><input type="datetime-local" name="Versammlung[beginn]" value="<?= Html::encode(str_replace(' ', 'T', substr((string)$v->beginn, 0, 16))) ?>" class="form-control"><?= $fehler('beginn') ?></div>
            <div class="col-md-4"><label class="form-label">Form</label><?= Html::dropDownList('Versammlung[form]', $v->form, Versammlung::FORMEN, ['class' => 'form-select']) ?></div>
            <div class="col-md-4"><label class="form-label">Ort</label><?= Html::textInput('Versammlung[ort]', $v->ort, ['class' => 'form-control', 'placeholder' => 'z. B. Gasthaus …, Uffenheim']) ?><?= $fehler('ort') ?></div>
            <div class="col-12"><label class="form-label"><?= Html::encode($v->getAttributeLabel('zugang')) ?></label><?= Html::textInput('Versammlung[zugang]', $v->zugang, ['class' => 'form-control']) ?><?= $fehler('zugang') ?></div>
            <div class="col-12"><label class="form-label"><?= Html::encode($v->getAttributeLabel('tagesordnung')) ?></label><?= Html::textarea('Versammlung[tagesordnung]', $v->tagesordnung, ['class' => 'form-control', 'rows' => 10]) ?><?= $fehler('tagesordnung') ?></div>
        </div>
        <fieldset class="mt-3 mb-3 p-3" style="border:1px solid var(--bs-border-color,#ddd);border-radius:.4rem">
            <legend class="fs-6 fw-bold mb-2" style="float:none;width:auto">Anmeldung der Teilnehmer</legend>
            <input type="hidden" name="Versammlung[anmeldung_aktiv]" value="0">
            <div class="form-check mb-2"><input type="checkbox" class="form-check-input" id="vv-anm" name="Versammlung[anmeldung_aktiv]" value="1"<?= $v->anmeldung_aktiv ? ' checked' : '' ?>>
                <label class="form-check-label" for="vv-anm"><?= Html::encode($v->getAttributeLabel('anmeldung_aktiv')) ?></label></div>
            <div class="row vv-anm-felder">
                <div class="col-md-6"><label class="form-label"><?= Html::encode($v->getAttributeLabel('anmeldung_bis')) ?></label><input type="datetime-local" name="Versammlung[anmeldung_bis]" value="<?= Html::encode(str_replace(' ', 'T', substr((string)$v->anmeldung_bis, 0, 16))) ?>" class="form-control"><?= $fehler('anmeldung_bis') ?></div>
                <div class="col-md-6"><label class="form-label"><?= Html::encode($v->getAttributeLabel('anmeldung_max')) ?></label><input type="number" min="1" name="Versammlung[anmeldung_max]" value="<?= Html::encode((string)$v->anmeldung_max) ?>" class="form-control"><?= $fehler('anmeldung_max') ?></div>
            </div>
            <p class="vv-hinweis mb-0">Jeder mit dem Link kann sich ohne Konto mit Vorname, Name und Begleitpersonen anmelden. Den Link finden Sie nach dem Speichern in der Sitzungsansicht; in der Vorlage der Einladungsmail steht er schon und lässt sich dort entfernen. Anmeldungen werden 30 Tage nach der Sitzung gelöscht.</p>
        </fieldset>
        <p class="vv-hinweis vv-eigene">Eigene Sitzungen sind keine Mitgliederversammlung nach Satzung: keine Einladungsfrist-Prüfung, Einladungstext ohne Satzungsbezug. Beschlüsse nach Satzung (Wahlen, Satzungsänderung, Entlastung) gehören in eine ordentliche oder außerordentliche MV.</p>
        <p class="vv-hinweis">Satzungsänderungen: Wortlaut der beabsichtigten Änderung muss mit der Einladung bekannt gegeben werden (§ 15 Abs. 1) – in die Tagesordnung oder den Einladungstext aufnehmen.</p>
        <button class="btn btn-primary">Speichern</button>
        <a class="btn btn-light" href="<?= $neu ? $c->url('versammlung/index') : $c->url('versammlung/ansehen', ['id' => $v->id]) ?>">Abbrechen</a>
        <?= Html::endForm() ?>
    </div>
</div>
<script>
    (() => {
        const art = document.getElementById('vv-art');
        const zeige = () => document.querySelectorAll('.vv-eigene').forEach(e => e.style.display = art.value === 'sonstige' ? '' : 'none');
        art.addEventListener('change', zeige);
        zeige();
        const anm = document.getElementById('vv-anm');
        const zeigeAnm = () => document.querySelectorAll('.vv-anm-felder').forEach(e => e.style.display = anm.checked ? '' : 'none');
        anm.addEventListener('change', zeigeAnm);
        zeigeAnm();
    })();
</script>
