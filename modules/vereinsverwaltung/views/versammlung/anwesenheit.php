<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Mitglied[] $mitglieder
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 */

use humhub\helpers\Html;

?>
<h1>Anwesenheitsliste</h1>
<p><?= Html::encode($v->titel) ?> · <?= Html::encode($v->zeitText()) ?><?= $v->ort ? ' · ' . Html::encode($v->ort) : '' ?></p>
<table>
    <tr><th>Nr.</th><th>Name</th><th>Stimmrecht</th><th style="width:40%">Unterschrift</th></tr>
    <?php foreach ($mitglieder as $m): ?>
        <tr style="height:2.1rem"><td><?= $m->nr ?></td><td><?= Html::encode($m->getListenName()) ?></td><td><?= isset($saetze[$m->art]) && $saetze[$m->art]->stimmrecht ? 'ja' : 'nein' ?></td><td></td></tr>
    <?php endforeach ?>
    <?php for ($i = 0; $i < 5; $i++): ?><tr style="height:2.1rem"><td></td><td></td><td></td><td></td></tr><?php endfor ?>
</table>
<p>Gäste: ______</p>
