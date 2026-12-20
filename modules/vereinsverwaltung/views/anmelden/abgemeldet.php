<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 */

?>
<div class="container" style="max-width:44rem">
<div class="panel panel-default">
    <div class="panel-heading"><strong>Anmeldung gelöscht</strong></div>
    <div class="panel-body">
        <?= $this->render('_kopf', ['v' => $v, 'verein' => $verein]) ?>
        <div class="alert alert-success">Ihre Anmeldung ist gelöscht. Danke für die Rückmeldung!</div>
    </div>
</div>
</div>
