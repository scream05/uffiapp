<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung[] $anmeldungen
 */

use humhub\helpers\Html;

$personen = array_sum(array_map(fn($a) => $a->personen(), $anmeldungen));
?>
<h1>Anmeldungen</h1>
<p><?= Html::encode($v->titel) ?> · <?= Html::encode($v->zeitText()) ?><?= $v->ort ? ' · ' . Html::encode($v->ort) : '' ?></p>
<p><strong><?= $personen ?> Personen</strong> (<?= count($anmeldungen) ?> Anmeldungen, <?= $personen - count($anmeldungen) ?> Begleitpersonen) · Stand <?= date('d.m.Y, H:i') ?> Uhr</p>
<table>
    <tr><th>Nr.</th><th>Name</th><th>Vorname</th><th class="z">Begleitung</th><th class="z">Personen</th></tr>
    <?php foreach ($anmeldungen as $i => $a): ?>
        <tr><td><?= $i + 1 ?></td><td><?= Html::encode($a->nachname) ?></td><td><?= Html::encode($a->vorname) ?></td><td class="z"><?= (int)$a->begleitung ?: '–' ?></td><td class="z"><?= $a->personen() ?></td></tr>
    <?php endforeach ?>
    <tr class="summe"><td></td><td colspan="3">Summe</td><td class="z"><?= $personen ?></td></tr>
</table>
