<?php
/**
 * @var \humhub\modules\vereine\models\Verein $verein
 * @var \humhub\modules\vereine\models\VereinVerwalter[] $rows
 */

use humhub\helpers\Html;
use humhub\modules\user\widgets\Image;
use humhub\modules\user\widgets\UserPickerField;
use humhub\modules\vereine\Module;
use humhub\modules\vereine\models\VereinVerwalter;

$space = $this->context->contentContainer;
$button = fn($row, $aktion, $label, $class, $confirm = null) => Html::beginForm($space->createUrl('/vereine/verein/verwalter', ['id' => $verein->id]), 'post', ['style' => 'display:inline'])
    . Html::hiddenInput('user_id', $row->user_id) . Html::hiddenInput('aktion', $aktion)
    . Html::submitButton($label, ['class' => "btn btn-sm $class"] + ($confirm ? ['data-confirm' => $confirm] : []))
    . Html::endForm();
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= Yii::t('VereineModule.base', 'Verwalter') ?>: <?= Html::encode($verein->name) ?></strong></div>
    <div class="panel-body">
        <p><?= Html::a('<i class="fa fa-arrow-left"></i> ' . Yii::t('VereineModule.base', 'Zur Vereinsseite'), $verein->getUrl()) ?></p>
        <p class="help-block"><?= Yii::t('VereineModule.base', 'Verwalter pflegen die Vorstellungsseite und tragen Termine in den gemeinsamen Kalender ein. Bestätige nur Personen, die tatsächlich für den Verein sprechen dürfen.') ?></p>
        <?php if (!$rows): ?>
            <p class="text-muted"><?= Yii::t('VereineModule.base', 'Noch keine Verwalter.') ?></p>
        <?php endif ?>
        <?php foreach ($rows as $row): ?>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid rgba(0,0,0,.06)">
                <?= Image::widget(['user' => $row->user, 'width' => 32]) ?>
                <div style="flex:1;min-width:160px">
                    <?= Html::a(Html::encode($row->user->displayName), $row->user->getUrl()) ?>
                    <?php if ($row->status === VereinVerwalter::STATUS_ANGEFRAGT): ?>
                        <span class="label label-warning"><?= Yii::t('VereineModule.base', 'angefragt') ?></span>
                    <?php endif ?>
                    <?php if ($row->nachricht): ?>
                        <br><small class="text-muted">„<?= Html::encode($row->nachricht) ?>“</small>
                    <?php endif ?>
                </div>
                <?php if ($row->status === VereinVerwalter::STATUS_ANGEFRAGT): ?>
                    <?= $button($row, 'bestaetigen', Yii::t('VereineModule.base', 'Bestätigen'), 'btn-primary') ?>
                    <?= $button($row, 'ablehnen', Yii::t('VereineModule.base', 'Ablehnen'), 'btn-light') ?>
                <?php else: ?>
                    <?= $button($row, 'entfernen', $row->user_id === Yii::$app->user->id ? Yii::t('VereineModule.base', 'Mich entfernen') : Yii::t('VereineModule.base', 'Entfernen'), 'btn-light',
                        Yii::t('VereineModule.base', 'Wirklich als Verwalter entfernen?')) ?>
                <?php endif ?>
            </div>
        <?php endforeach ?>
        <?php if (Module::canManageAll()): ?>
            <?= Html::beginForm($space->createUrl('/vereine/verein/verwalter', ['id' => $verein->id]), 'post', ['style' => 'margin-top:16px']) ?>
                <?= Html::hiddenInput('aktion', 'hinzufuegen') ?>
                <label for="verwalter-neu"><strong><?= Yii::t('VereineModule.base', 'Verwalter direkt eintragen') ?></strong></label>
                <p class="help-block"><?= Yii::t('VereineModule.base', 'Nur für Admins: Die Person muss nicht selbst anfragen und bekommt eine Benachrichtigung.') ?></p>
                <div class="form-group">
                    <?= UserPickerField::widget([
                        'id' => 'verwalter-neu',
                        'name' => 'guids',
                        'maxSelection' => 1,
                        'disabledItems' => array_values(array_filter(array_map(fn($r) => $r->status === VereinVerwalter::STATUS_BESTAETIGT ? $r->user?->guid : null, $rows))),
                        'placeholder' => Yii::t('VereineModule.base', 'Person suchen …'),
                    ]) ?>
                </div>
                <div class="form-group">
                    <?= Html::textInput('nachricht', '', ['class' => 'form-control', 'maxlength' => 1000,
                        'placeholder' => Yii::t('VereineModule.base', 'Funktion im Verein (freiwillig), z. B. Kassier')]) ?>
                </div>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-user-plus"></i> <?= Yii::t('VereineModule.base', 'Als Verwalter eintragen') ?></button>
            <?= Html::endForm() ?>
        <?php endif ?>
        <p class="help-block" style="margin-top:12px"><?= Yii::t('VereineModule.base', 'Weitere Vorstandsmitglieder fragen auf der Vereinsseite als Verwalter an; du kannst sie dann hier bestätigen.') ?></p>
    </div>
</div>
