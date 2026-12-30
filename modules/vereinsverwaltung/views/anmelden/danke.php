<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung $a
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 */

use humhub\helpers\Html;

$mail = $verein->get('email');
?>
<div class="container" style="max-width:44rem">
<div class="panel panel-default">
    <div class="panel-heading"><strong>Anmeldung</strong></div>
    <div class="panel-body">
        <?= $this->render('_kopf', ['v' => $v, 'verein' => $verein]) ?>
        <?php // Immer dieselbe Rückmeldung, auch wenn es die Anmeldung schon gibt (sonst wäre ablesbar, wer kommt) ?>
        <div class="alert alert-success"><strong>Vielen Dank, Ihre Anmeldung ist eingegangen.</strong><br>
            <?= Html::encode($a->getName()) ?><?= $a->begleitung ? ' und ' . (int)$a->begleitung . ' Begleitperson' . ($a->begleitung > 1 ? 'en' : '') : '' ?></div>
        <?php if ($a->email): ?>
            <p>Eine E-Mail mit dem Stand Ihrer Anmeldung und einem Link zum Ändern oder Absagen ist an <?= Html::encode($a->email) ?> unterwegs (bitte auch im Spam-Ordner nachsehen).
                Waren Sie schon angemeldet, gilt der Stand in dieser E-Mail.</p>
        <?php elseif ($mail !== ''): ?>
            <p>Falls Sie doch nicht kommen können, sagen Sie bitte kurz ab: <?= Html::mailto(Html::encode($mail), $mail) ?></p>
        <?php endif ?>
    </div>
</div>
</div>
