<?php
/**
 * @var array $b
 * @var \humhub\modules\vereinsverwaltung\models\Pruefung[] $pruefungen
 * @var bool $abgeschlossen
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\models\Buchung;
use humhub\modules\vereinsverwaltung\models\Pruefung;

$g = fn($c) => Html::encode(Geld::format($c));
?>
<h1>Kassenbericht <?= $b['jahr'] ?></h1>
<p>Einnahmen-Überschuss-Rechnung, Zeitraum 01.01.–31.12.<?= $b['jahr'] ?><?= $abgeschlossen ? ' (abgeschlossen)' : ' (vorläufig, Jahr nicht abgeschlossen)' ?>. Stand: <?= date('d.m.Y') ?></p>

<h2>Bestände</h2>
<table>
    <tr><th></th><th class="z">01.01.</th><th class="z">31.12.</th></tr>
    <?php foreach (Buchung::KONTEN as $k => $n): ?>
        <tr><td><?= $n ?></td><td class="z"><?= $g($b['anfang'][$k]) ?></td><td class="z"><?= $g($b['ende'][$k]) ?></td></tr>
    <?php endforeach ?>
    <tr class="summe"><td>Gesamt</td><td class="z"><?= $g(array_sum($b['anfang'])) ?></td><td class="z"><?= $g(array_sum($b['ende'])) ?></td></tr>
</table>
<?php if ($b['eroeffnung']): ?><p>Davon Eröffnungsbuchungen in <?= $b['jahr'] ?>: <?= $g($b['eroeffnung']) ?> (nicht im Ergebnis).</p><?php endif ?>

<h2>Einnahmen und Ausgaben nach Bereichen</h2>
<?php if (!$b['sphaeren']): ?><p>Keine Buchungen.</p><?php endif ?>
<?php foreach (Buchung::SPHAEREN as $s => $sn):
    if (empty($b['sphaeren'][$s])) continue;
    $se = $sa = 0; ?>
    <h3><?= Html::encode($sn) ?></h3>
    <table>
        <tr><th>Kategorie</th><th class="z">Einnahmen</th><th class="z">Ausgaben</th></tr>
        <?php foreach ($b['sphaeren'][$s] as $k => $w): $se += $w['ein']; $sa += $w['aus']; ?>
            <tr><td><?= Html::encode(Buchung::KATEGORIEN[$k][0] ?? $k) ?></td><td class="z"><?= $w['ein'] ? $g($w['ein']) : '' ?></td><td class="z"><?= $w['aus'] ? $g(-$w['aus']) : '' ?></td></tr>
        <?php endforeach ?>
        <tr class="summe"><td>Ergebnis <?= Html::encode($sn) ?></td><td class="z" colspan="2"><?= $g($se + $sa) ?></td></tr>
    </table>
<?php endforeach ?>

<table>
    <tr class="summe"><td>Summe Einnahmen</td><td class="z"><?= $g($b['ein']) ?></td></tr>
    <tr><td>Summe Ausgaben</td><td class="z"><?= $g(-$b['aus']) ?></td></tr>
    <tr class="summe"><td>Überschuss / Fehlbetrag</td><td class="z"><?= $g($b['ein'] + $b['aus']) ?></td></tr>
</table>
<p>Offene Mitgliedsbeiträge bis <?= $b['jahr'] ?>: <?= $b['offenAnzahl'] ?> (<?= $g($b['offenSumme']) ?>).</p>

<h2>Kassenprüfung</h2>
<?php if (!$pruefungen): ?><p>Noch nicht geprüft.</p><?php endif ?>
<?php foreach ($pruefungen as $p): ?>
    <p>Geprüft am <?= date('d.m.Y', strtotime($p->geprueft_am)) ?> von <?= Html::encode($p->pruefer) ?>: <strong><?= Html::encode(Pruefung::ERGEBNIS[$p->ergebnis] ?? '') ?></strong></p>
    <?php if ($p->bericht): ?><pre><?= Html::encode($p->bericht) ?></pre><?php endif ?>
<?php endforeach ?>

<div class="unterschrift"><div>Ort, Datum, Schatzmeister/in</div><div>Kassenprüfer/in</div><div>Kassenprüfer/in</div></div>
