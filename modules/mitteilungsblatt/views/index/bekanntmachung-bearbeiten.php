<?php

use humhub\helpers\Html;
use humhub\modules\mitteilungsblatt\models\Bekanntmachung;
use humhub\widgets\form\ActiveForm;

/** @var Bekanntmachung $b */
/** @var string $zurueck */

$t = fn($s, $p = []) => Yii::t('MitteilungsblattModule.base', $s, $p);
?>
<div class="<?= $this->context->contentContainer ? '' : 'container' ?>">
    <div class="panel panel-default">
        <div class="panel-heading"><strong><?= $t('Bekanntmachung bearbeiten') ?></strong></div>
        <div class="panel-body">
            <p><?= $t('Amtsblatt {titel} vom {datum}, Seite {seite}', ['titel' => Html::encode($b->ausgabe->titelAnzeige),
                    'datum' => Html::encode($b->ausgabe->datumAnzeige), 'seite' => $b->seite]) ?> ·
                <?= Html::a($t('Original im Amtsblatt'), $this->context->url('/mitteilungsblatt/index/lesen', ['id' => $b->ausgabe_id, 'seite' => $b->seite]), ['target' => '_blank']) ?></p>
            <p class="help-block"><?= $t('Du korrigierst nur die Angaben in unserer Übersicht, nicht die Bekanntmachung selbst. Bitte halte dich an den Wortlaut im Amtsblatt.') ?></p>
            <?php $form = ActiveForm::begin(['id' => 'bm-form', 'acknowledge' => true]) ?>
            <?= $form->field($b, 'titel')->textarea(['rows' => 2, 'maxlength' => 300]) ?>
            <?php if ($b->ki_titel !== null): ?><p class="help-block"><?= $t('Automatisch erkannt: {titel}', ['titel' => Html::encode($b->ki_titel)]) ?></p><?php endif ?>
            <?= $form->field($b, 'art')->dropDownList(array_combine(Bekanntmachung::ARTEN, array_map([Bekanntmachung::class, 'artName'], Bekanntmachung::ARTEN))) ?>
            <?= $form->field($b, 'stelle')->textInput(['maxlength' => 150]) ?>
            <?= $form->field($b, 'frist_bis')->input('date')->hint($t('Leer lassen, wenn es keine Frist gibt.')) ?>
            <?= $form->field($b, 'frist_text')->textInput(['maxlength' => 200]) ?>
            <?= $form->field($b, 'personenbezug')->checkbox() ?>
            <?= $form->field($b, 'ausgeblendet')->checkbox() ?>
            <?= Html::submitButton($t('Speichern'), ['class' => 'btn btn-primary', 'data-ui-loader' => '']) ?>
            <?= Html::a($t('Abbrechen'), $zurueck, ['class' => 'btn btn-link']) ?>
            <?php ActiveForm::end() ?>
            <?php if ($b->bearbeitet_am): ?>
                <p class="help-block" style="margin-top:12px"><?= $t('Zuletzt bearbeitet am {datum}', ['datum' => date('d.m.Y H:i', strtotime($b->bearbeitet_am))]) ?></p>
            <?php endif ?>
        </div>
    </div>
</div>
