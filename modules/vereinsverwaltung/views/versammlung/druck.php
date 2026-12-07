<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var string $text
 */

use humhub\helpers\Html;

?>
<?= $v->protokoll_status !== 'freigegeben' ? '<p><strong>ENTWURF</strong></p>' : '' ?>
<pre><?= Html::encode($text) ?></pre>
<div class="unterschrift">
    <div>Versammlungsleitung<?= $v->leitung ? ': ' . Html::encode($v->leitung) : '' ?></div>
    <div>Protokollführung<?= $v->protokollfuehrung ? ': ' . Html::encode($v->protokollfuehrung) : '' ?></div>
</div>
