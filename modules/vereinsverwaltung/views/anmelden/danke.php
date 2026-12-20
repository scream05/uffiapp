<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung $a
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 * @var bool $doppelt
 */

use humhub\helpers\Html;

$mail = $verein->get('email');
?>
<div class="container" style="max-width:44rem">
<div class="panel panel-default">
    <div class="panel-heading"><strong>Anmeldung</strong></div>
    <div class="panel-body">
        <?= $this->render('_kopf', ['v' => $v, 'verein' => $verein]) ?>
        <?php if ($doppelt): ?>
            <div class="alert alert-info">Unter dem Namen <strong><?= Html::encode($a->getName()) ?></strong> ist schon eine Anmeldung eingegangen.
                Wenn Sie etwas ändern möchten, nutzen Sie bitte den Link aus Ihrer Bestätigungsmail<?= $mail !== '' ? ' oder schreiben Sie an ' . Html::mailto(Html::encode($mail), $mail) : '' ?>.</div>
        <?php else: ?>
            <div class="alert alert-success"><strong>Vielen Dank, Sie sind angemeldet.</strong><br>
                <?= Html::encode($a->getName()) ?><?= $a->begleitung ? ' und ' . (int)$a->begleitung . ' Begleitperson' . ($a->begleitung > 1 ? 'en' : '') : '' ?>.</div>
            <?php if ($a->email): ?>
                <p>Eine Bestätigung mit einem Link zum Ändern oder Absagen ist an <?= Html::encode($a->email) ?> unterwegs (bitte auch im Spam-Ordner nachsehen).</p>
            <?php elseif ($mail !== ''): ?>
                <p>Falls Sie doch nicht kommen können, sagen Sie bitte kurz ab: <?= Html::mailto(Html::encode($mail), $mail) ?></p>
            <?php endif ?>
        <?php endif ?>
    </div>
</div>
</div>
