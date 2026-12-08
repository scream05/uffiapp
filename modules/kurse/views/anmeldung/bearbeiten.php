<?php
/**
 * Anmeldung durch Kursverwalter bearbeiten; Mail an die Eltern nur, wenn unten eine Mailvariante gewählt ist
 *
 * @var \humhub\modules\kurse\models\Anmeldung $a
 * @var \humhub\modules\kurse\models\Kurs $kurs
 * @var array<string,string> $varianten Mails, die zum aktuellen Stand passen (erste = Vorschlag)
 */

use humhub\helpers\Html;
use humhub\modules\kurse\models\Kurs;
use humhub\widgets\form\ActiveForm;

$zahlarten = $kurs->hatPreis() ? $kurs->zahlarten() : [];
$zurueck = $kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $kurs->id, 'liste' => $a->status]) . '#a' . $a->id;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= Yii::t('KurseModule.base', 'Anmeldung bearbeiten: {kind}', ['kind' => Html::encode($a->getKindName())]) ?></strong>
        <span class="text-muted small"> · <?= Html::encode($kurs->titel) ?> · <?= $a->getNummer() ?> · <?= Html::encode($a->getStatusText()) ?></span></div>
    <div class="panel-body">
        <?php if ($a->unzustellbar_am): ?>
            <div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i>
                <?= Yii::t('KurseModule.base', 'Eine Mail an {email} kam am {datum} zurück: {grund}', ['email' => Html::encode($a->email),
                    'datum' => Kurs::datum($a->unzustellbar_am), 'grund' => Html::encode(Yii::t('KurseModule.base', (string)$a->unzustellbar_grund))]) ?>
                <?= Yii::t('KurseModule.base', 'Korrigiere die Adresse und schicke die Mail unten erneut.') ?></div>
        <?php endif ?>
        <p class="help-block"><?= Yii::t('KurseModule.base', 'Hier änderst du die Angaben dieser Anmeldung. Platz bzw. Wartelisten-Position bleiben unverändert. Die Eltern bekommen nur dann eine Mail, wenn du unten eine auswählst.') ?></p>
        <?php $f = ActiveForm::begin(['id' => 'kurs-bearbeiten']) ?>
        <div class="row">
            <div class="col-md-4"><?= $f->field($a, 'kind_vorname') ?></div>
            <div class="col-md-4"><?= $f->field($a, 'kind_nachname') ?></div>
            <div class="col-md-4"><?= $f->field($a, 'kind_geburtsdatum')->input('date') ?></div>
        </div>
        <?= $f->field($a, 'schwimmstand')->textarea(['rows' => 2]) ?>
        <?= $f->field($a, 'mitglied')->checkbox() ?>
        <?= $f->field($a, 'eltern_name') ?>
        <div class="row">
            <div class="col-md-4"><?= $f->field($a, 'email')->input('email') ?></div>
            <div class="col-md-4"><?= $f->field($a, 'telefon')->input('tel') ?></div>
            <div class="col-md-4"><?= $f->field($a, 'notfall_telefon')->input('tel') ?></div>
        </div>
        <?php if ($zahlarten): ?>
            <?= $f->field($a, 'zahlart')->radioList($zahlarten) ?>
            <div class="row">
                <div class="col-md-4"><?= $f->field($a, 'betrag')->input('number', ['step' => '0.01', 'min' => 0])
                        ->hint(Yii::t('KurseModule.base', 'Laut Kurs: Mitglieder {mitglied}, Nichtmitglieder {nicht}', [
                            'mitglied' => Kurs::euro($kurs->preisFuer(true)), 'nicht' => Kurs::euro($kurs->preisFuer(false))])) ?></div>
                <div class="col-md-4"><?= $f->field($a, 'bezahlt_am')->input('date') ?></div>
            </div>
        <?php endif ?>
        <?= $f->field($a, 'notiz')->textInput(['maxlength' => 1000]) ?>
        <?php if ($varianten): ?>
            <div class="mb-3">
                <label class="form-label" for="kurs-mail-variante"><?= Yii::t('KurseModule.base', 'Mail an die Eltern') ?></label>
                <?= Html::dropDownList('mail_variante', '', ['' => Yii::t('KurseModule.base', 'Keine Mail schicken')] + $varianten,
                    ['id' => 'kurs-mail-variante', 'class' => 'form-select', 'data-vorschlag' => array_key_first($varianten)]) ?>
                <div class="form-text"><?= Yii::t('KurseModule.base', 'Geht an die Adresse im Feld E-Mail, nach dem Speichern. Änderst du die Adresse, ist die Mail zum aktuellen Stand schon ausgewählt.') ?></div>
            </div>
        <?php endif ?>
        <button type="submit" class="btn btn-primary"><?= Yii::t('KurseModule.base', 'Speichern') ?></button>
        <?= Html::a(Html::encode(Yii::t('KurseModule.base', 'Abbrechen')), $zurueck, ['class' => 'btn btn-link']) ?>
        <?php ActiveForm::end() ?>
    </div>
</div>
<?php if ($varianten): ?>
<script <?= Html::nonce() ?>>
(function () {
    // Adresse geändert → Mail zum aktuellen Stand vorschlagen; zurück auf die alte Adresse → wieder „Keine Mail“, solange nichts von Hand gewählt wurde
    var feld = document.querySelector('#kurs-bearbeiten [name="Anmeldung[email]"]');
    var wahl = document.getElementById('kurs-mail-variante');
    if (!feld || !wahl) return;
    var alt = feld.value.trim().toLowerCase(), vonHand = false;
    wahl.addEventListener('change', function () { vonHand = true; });
    feld.addEventListener('input', function () {
        if (vonHand) return;
        wahl.value = feld.value.trim().toLowerCase() !== alt && feld.value.indexOf('@') > 0 ? wahl.dataset.vorschlag : '';
    });
})();
</script>
<?php endif ?>
