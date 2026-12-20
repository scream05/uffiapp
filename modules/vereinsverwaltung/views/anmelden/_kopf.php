<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 */

use humhub\helpers\Html;

$wo = $v->form === 'virtuell' ? 'online' : $v->ort . ($v->form === 'hybrid' ? ' (auch online)' : '');
?>
<p class="text-muted mb-1"><?= Html::encode($verein->get('name')) ?></p>
<h3 class="mt-0"><?= Html::encode($v->titel) ?></h3>
<p><i class="fa fa-calendar"></i> <?= Html::encode($v->zeitText()) ?><br><i class="fa fa-map-marker"></i> <?= Html::encode($wo) ?></p>
