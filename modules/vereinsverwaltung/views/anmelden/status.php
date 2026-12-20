<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung $a
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 * @var bool $vorbei
 * @var string|null $hinweis
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\models\Anmeldung;

?>
<div class="container" style="max-width:44rem">
<div class="panel panel-default">
    <div class="panel-heading"><strong>Ihre Anmeldung</strong></div>
    <div class="panel-body">
        <?= $this->render('_kopf', ['v' => $v, 'verein' => $verein]) ?>
        <p>Angemeldet: <strong><?= Html::encode($a->getName()) ?></strong><?= $a->begleitung ? ' und ' . (int)$a->begleitung . ' Begleitperson' . ($a->begleitung > 1 ? 'en' : '') : '' ?></p>
        <?php if ($vorbei): ?>
            <p class="text-muted">Die Sitzung hat schon begonnen, Änderungen sind nicht mehr möglich.</p>
        <?php else: ?>
            <?php if ($hinweis): ?><div class="alert alert-danger"><?= Html::encode($hinweis) ?></div><?php endif ?>
            <?= Html::beginForm('', 'post', ['class' => 'mb-3']) ?>
            <label class="form-label" for="vv-begleitung">Begleitpersonen</label>
            <div class="d-flex gap-2" style="max-width:20rem">
                <input type="number" id="vv-begleitung" name="begleitung" class="form-control" min="0" max="<?= Anmeldung::MAX_BEGLEITUNG ?>" value="<?= (int)$a->begleitung ?>">
                <button class="btn btn-primary">Ändern</button>
            </div>
            <?= Html::endForm() ?>
            <?= Html::beginForm('', 'post', ['onsubmit' => "return confirm('Anmeldung wirklich löschen?')"]) ?>
            <input type="hidden" name="aktion" value="abmelden">
            <button class="btn btn-danger"><i class="fa fa-times"></i> Ich komme nicht – Anmeldung löschen</button>
            <?= Html::endForm() ?>
        <?php endif ?>
    </div>
</div>
</div>
