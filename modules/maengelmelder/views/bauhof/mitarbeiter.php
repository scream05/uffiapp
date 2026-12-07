<?php
/**
 * @var \humhub\modules\space\models\Space $space
 * @var \humhub\modules\maengelmelder\models\Mitarbeiter $model
 * @var \humhub\modules\maengelmelder\models\Mitarbeiter[] $liste
 * @var array $offen [mitarbeiter_id => Anzahl offener Aufträge]
 * @var array $ungelesen [mitarbeiter_id => Anzahl ungelesener Nachrichten]
 * @var \humhub\modules\maengelmelder\Module $module
 */

use humhub\helpers\Html;

$fmt = Yii::$app->formatter;
?>
<div class="panel panel-default">
    <div class="panel-body">
        <?= $this->render('_nav', ['space' => $space, 'aktiv' => 'mitarbeiter']) ?>

        <?php if ($liste): ?>
            <table class="table table-sm align-middle">
                <thead><tr><th>Name</th><?php if ($module->bauhofMessengerAktiv()): ?><th>Handynummer</th><?php endif ?><th>Offene Aufträge</th><th>Letzte Nachricht</th><?php if ($module->telegramAktiv() && $module->bauhofMessengerAktiv()): ?><th>Telegram</th><?php endif ?><th></th></tr></thead>
                <tbody>
                <?php foreach ($liste as $m): ?>
                    <tr class="<?= $m->aktiv ? '' : 'text-muted' ?>">
                        <td><?= Html::encode($m->name) ?><?= $m->aktiv ? '' : ' <small>(inaktiv)</small>' ?>
                            <?php if (!empty($ungelesen[$m->id])): ?><span class="bauhof-neu"><?= (int)$ungelesen[$m->id] ?></span><?php endif ?></td>
                        <?php if ($module->bauhofMessengerAktiv()): ?><td><?= Html::encode($m->getTelefonAnzeige()) ?></td><?php endif ?>
                        <td><?= (int)($offen[$m->id] ?? 0) ?></td>
                        <td><small><?= $m->letzte_eingang_at ? $fmt->asRelativeTime($m->letzte_eingang_at) : 'noch nie' ?>
                                <?= $m->isFensterOffen() ? ' <span class="text-success" title="Freie Nachrichten möglich">●</span>' : '' ?></small></td>
                        <?php if ($module->telegramAktiv() && $module->bauhofMessengerAktiv()): ?>
                            <td>
                                <?php if ($m->verbunden()): ?>
                                    <span class="text-success"><i class="fa fa-check"></i> verbunden</span>
                                    <?= Html::beginForm($space->createUrl('/maengelmelder/bauhof/telegram-trennen', ['id' => $m->id]), 'post', ['class' => 'd-inline bauhof-tg-trennen']) ?>
                                    <button class="btn btn-sm btn-link text-danger p-0" title="Verbindung trennen">trennen</button>
                                    <?= Html::endForm() ?>
                                <?php elseif ($botName): ?>
                                    <?php $link = 'https://t.me/' . $botName . '?start=' . $m->linkToken(); ?>
                                    <a href="<?= Html::encode($link) ?>" target="_blank" rel="noopener">Verbinden-Link</a>
                                    <button type="button" class="btn btn-sm btn-link p-0 bauhof-tg-copy" data-link="<?= Html::encode($link) ?>" title="Link kopieren"><i class="fa fa-copy"></i></button>
                                <?php else: ?>
                                    <span class="text-muted" title="Bot-Name nicht abrufbar">–</span>
                                <?php endif ?>
                            </td>
                        <?php endif ?>
                        <td class="text-end text-nowrap">
                            <?= Html::a('<i class="fa fa-comments"></i>', $space->createUrl('/maengelmelder/bauhof/chat', ['id' => $m->id]), ['class' => 'btn btn-sm btn-light', 'title' => 'Nachrichten']) ?>
                            <?= Html::a('<i class="fa fa-pencil"></i>', $space->createUrl('/maengelmelder/bauhof/mitarbeiter', ['id' => $m->id]), ['class' => 'btn btn-sm btn-light', 'title' => 'Bearbeiten']) ?>
                            <?= Html::beginForm($space->createUrl('/maengelmelder/bauhof/mitarbeiter-loeschen', ['id' => $m->id]), 'post', ['class' => 'd-inline bauhof-ma-loeschen']) ?>
                            <button class="btn btn-sm btn-light text-danger" title="Löschen"><i class="fa fa-trash"></i></button>
                            <?= Html::endForm() ?>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="text-muted">Noch keine Mitarbeiter eingetragen.</p>
        <?php endif ?>

        <h3 class="h6 mt-4"><?= $model->isNewRecord ? 'Mitarbeiter hinzufügen' : 'Mitarbeiter bearbeiten: ' . Html::encode($model->getOldAttribute('name')) ?></h3>
        <?= Html::beginForm($model->isNewRecord ? $space->createUrl('/maengelmelder/bauhof/mitarbeiter')
            : $space->createUrl('/maengelmelder/bauhof/mitarbeiter', ['id' => $model->id]), 'post', ['class' => 'card card-body', 'style' => 'max-width:560px']) ?>
        <?= Html::errorSummary($model, ['class' => 'alert alert-danger']) ?>
        <div class="mb-2">
            <?= Html::activeLabel($model, 'name', ['class' => 'form-label']) ?>
            <?= Html::activeTextInput($model, 'name', ['class' => 'form-control', 'maxlength' => 100, 'placeholder' => 'z. B. Max M.']) ?>
        </div>
        <?php if ($module->bauhofMessengerAktiv()): ?>
        <div class="mb-2">
            <?= Html::activeLabel($model, 'telefon', ['class' => 'form-label']) ?>
            <?= Html::activeTextInput($model, 'telefon', ['class' => 'form-control', 'inputmode' => 'tel', 'placeholder' => '0151 23456789',
                'value' => $model->telefon && !$model->hasErrors('telefon') ? $model->getTelefonAnzeige() : $model->telefon]) ?>
        </div>
        <?php endif ?>
        <?php if (!$model->isNewRecord): ?>
            <div class="form-check mb-2">
                <?= Html::activeCheckbox($model, 'aktiv', ['class' => 'form-check-input', 'label' => null, 'id' => 'ma-aktiv']) ?>
                <label class="form-check-label" for="ma-aktiv">Aktiv (bekommt Aufträge; inaktive Nummern landen wieder im normalen Eingang)</label>
            </div>
        <?php elseif ($module->bauhofMessengerAktiv()): ?>
            <div class="form-check mb-2">
                <?= Html::activeCheckbox($model, 'einwilligung', ['class' => 'form-check-input', 'label' => null, 'id' => 'ma-einwilligung']) ?>
                <label class="form-check-label small" for="ma-einwilligung"><?= Html::encode($model->getAttributeLabel('einwilligung')) ?></label>
            </div>
        <?php endif ?>
        <div>
            <button class="btn btn-primary"><i class="fa fa-save"></i> Speichern</button>
            <?php if (!$model->isNewRecord): ?>
                <?= Html::a('Abbrechen', $space->createUrl('/maengelmelder/bauhof/mitarbeiter'), ['class' => 'btn btn-light']) ?>
            <?php endif ?>
        </div>
        <?= Html::endForm() ?>

        <?php if (!$module->bauhofMessengerAktiv()): ?>
        <div class="alert alert-secondary mt-3 small" style="max-width:560px">
            Aufträge werden nur noch hier auf der Bauhof-Seite verwaltet; Mitarbeiter bekommen keine Nachrichten per
            Messenger, und Nachrichten von ihnen werden nicht ausgewertet. Handynummern werden deshalb nicht gespeichert;
            der Name dient nur zum Zuweisen der Aufträge.
        </div>
        <?php else: ?>
        <div class="alert alert-info mt-3 small" style="max-width:560px">
            <strong>So kommt ein neuer Mitarbeiter dazu:</strong> Nummer hier eintragen, dann schreibt er einmal „Hallo“ an
            die WhatsApp-Nummer der Plattform und bekommt eine Kurzanleitung. Danach kommen Aufträge direkt aufs Handy.
            Mit „Aufträge“ sieht er jederzeit seine offenen Aufträge.
        </div>
        <?php endif ?>
    </div>
</div>
<script <?= Html::nonce() ?>>
$('.bauhof-ma-loeschen').on('submit', function (e) {
    if (!confirm('Mitarbeiter wirklich löschen? Seine Nummer wird entfernt; Fotos und Nachrichten bleiben bei den Meldungen.')) e.preventDefault();
});
$('.bauhof-tg-trennen').on('submit', function (e) {
    if (!confirm('Telegram-Verbindung dieses Mitarbeiters trennen? Er muss sich dann neu verbinden.')) e.preventDefault();
});
$('.bauhof-tg-copy').on('click', function () {
    var link = $(this).data('link');
    if (navigator.clipboard) { navigator.clipboard.writeText(link); }
    $(this).find('i').removeClass('fa-copy').addClass('fa-check');
});
</script>
