<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung $a
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 * @var string|null $gesperrt
 * @var string|null $hinweis
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\models\Anmeldung;
use humhub\widgets\form\ActiveForm;
use humhub\widgets\form\CaptchaField;

// Knopf nach dem ersten Absenden sperren (Doppeltipp); beim Zurückblättern wieder freigeben
$this->registerJs(<<<'JS'
;(function () {
    var knopf = function () { return $('#vv-anmeldung button[type=submit]'); };
    $(document).off('submit.vvAnmeldung').on('submit.vvAnmeldung', '#vv-anmeldung', function (e) {
        if (knopf().prop('disabled')) {
            e.preventDefault();
            return;
        }
        if (!e.isDefaultPrevented()) {
            knopf().prop('disabled', true).text('Wird gesendet …');
        }
    });
    $(window).off('pageshow.vvAnmeldung').on('pageshow.vvAnmeldung', function () {
        knopf().prop('disabled', false).text('Anmelden');
    });
})();
JS, \yii\web\View::POS_READY, 'vv-anmeldung-einmal');

?>
<div class="container" style="max-width:44rem">
<div class="panel panel-default">
    <div class="panel-heading"><strong>Anmeldung</strong></div>
    <div class="panel-body">
        <?= $this->render('_kopf', ['v' => $v, 'verein' => $verein]) ?>
        <?php if ($gesperrt !== null): ?>
            <div class="alert alert-warning"><?= Html::encode($gesperrt) ?></div>
        <?php else: ?>
            <?php if ($hinweis): ?><div class="alert alert-danger"><?= Html::encode($hinweis) ?></div><?php endif ?>
            <p>Bitte melden Sie sich hier an, damit wir planen können, wie viele Personen kommen. Ein Konto in der App brauchen Sie dafür nicht.</p>
            <?php $f = ActiveForm::begin(['id' => 'vv-anmeldung', 'enableClientValidation' => false]) ?>
            <?= Html::hiddenInput('absendung', Yii::$app->security->generateRandomString(32), ['id' => null]) ?>
            <div class="row">
                <div class="col-sm-6"><?= $f->field($a, 'vorname')->textInput(['maxlength' => 100, 'autocomplete' => 'given-name']) ?></div>
                <div class="col-sm-6"><?= $f->field($a, 'nachname')->textInput(['maxlength' => 100, 'autocomplete' => 'family-name']) ?></div>
            </div>
            <?= $f->field($a, 'begleitung')->input('number', ['min' => 0, 'max' => Anmeldung::MAX_BEGLEITUNG, 'style' => 'max-width:8rem', 'inputmode' => 'numeric'])
                ->hint('Wie viele Personen bringen Sie mit? 0, wenn Sie allein kommen.') ?>
            <?= $f->field($a, 'email')->input('email', ['maxlength' => 255, 'autocomplete' => 'email'])
                ->hint('Wenn Sie eine Adresse angeben, bekommen Sie eine Bestätigung mit einem Link, über den Sie Ihre Anmeldung ändern oder absagen können.') ?>
            <div style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden" aria-hidden="true">
                <label for="vv-webseite">Webseite (bitte leer lassen)</label>
                <?= Html::activeTextInput($a, 'webseite', ['id' => 'vv-webseite', 'tabindex' => -1, 'autocomplete' => 'off']) ?>
            </div>
            <?php if (Yii::$app->user->isGuest): ?>
                <?= $f->field($a, 'captcha')->widget(CaptchaField::class) ?>
            <?php endif ?>
            <p class="small text-muted">Datenschutz: Ihre Angaben sieht nur der Vorstand des Vereins „<?= Html::encode($verein->get('name')) ?>“. Sie dienen allein der Planung dieser Sitzung
                und werden <?= Anmeldung::LOESCHEN_NACH_TAGEN ?> Tage nach der Sitzung automatisch gelöscht.</p>
            <button type="submit" class="btn btn-primary">Anmelden</button>
            <?php ActiveForm::end() ?>
        <?php endif ?>
    </div>
</div>
</div>
