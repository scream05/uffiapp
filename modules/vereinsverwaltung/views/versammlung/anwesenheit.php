<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Mitglied[] $mitglieder
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung[] $angemeldet angemeldete Nicht-Mitglieder
 * @var int $begleitungMitglieder Begleitpersonen angemeldeter Mitglieder
 */

use humhub\helpers\Html;

?>
<h1>Anwesenheitsliste</h1>
<p><?= Html::encode($v->titel) ?> · <?= Html::encode($v->zeitText()) ?><?= $v->ort ? ' · ' . Html::encode($v->ort) : '' ?></p>
<?php if ($mitglieder || !$angemeldet): ?>
<?php if ($angemeldet): ?><h2>Mitglieder</h2><?php endif ?>
<table>
    <tr><th>Nr.</th><th>Name</th><th>Stimmrecht</th><th style="width:40%">Unterschrift</th></tr>
    <?php foreach ($mitglieder as $m): ?>
        <tr style="height:2.1rem"><td><?= $m->nr ?></td><td><?= Html::encode($m->getListenName()) ?></td><td><?= isset($saetze[$m->art]) && $saetze[$m->art]->stimmrecht ? 'ja' : 'nein' ?></td><td></td></tr>
    <?php endforeach ?>
    <?php for ($i = 0; $i < 5; $i++): ?><tr style="height:2.1rem"><td></td><td></td><td></td><td></td></tr><?php endfor ?>
</table>
<?php endif ?>
<?php if ($angemeldet): ?>
<h2><?= $mitglieder ? 'Weitere Angemeldete' : 'Angemeldete Teilnehmer' ?></h2>
<table>
    <tr><th>Nr.</th><th>Name</th><th>Begleitung</th><th style="width:40%">Unterschrift</th></tr>
    <?php foreach ($angemeldet as $i => $a): ?>
        <tr style="height:2.1rem"><td><?= $i + 1 ?></td><td><?= Html::encode($a->getListenName()) ?></td><td><?= (int)$a->begleitung ?: '' ?></td><td></td></tr>
    <?php endforeach ?>
    <?php for ($i = 0; $i < 5; $i++): ?><tr style="height:2.1rem"><td></td><td></td><td></td><td></td></tr><?php endfor ?>
</table>
<?php endif ?>
<?php if ($begleitungMitglieder): ?><p>Angemeldete Begleitpersonen von Mitgliedern: <?= (int)$begleitungMitglieder ?></p><?php endif ?>
<p>Gäste: ______</p>
