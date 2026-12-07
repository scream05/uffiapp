<?php
/**
 * @var string $inhalt
 * @var string $titel
 * @var \humhub\modules\vereinsverwaltung\components\Verein $verein
 */

use humhub\helpers\Html;

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title><?= Html::encode($titel) ?></title>
    <style>
        body { font-family: "Open Sans", Arial, sans-serif; font-size: 11pt; color: #111; max-width: 48rem; margin: 2rem auto; padding: 0 1rem; line-height: 1.4; }
        h1 { font-size: 16pt; margin-bottom: .2rem; } h2 { font-size: 13pt; margin-top: 1.4rem; } h3 { font-size: 11.5pt; }
        table { border-collapse: collapse; width: 100%; margin: .5rem 0; } td, th { border-bottom: 1px solid #ccc; padding: .25rem .4rem; text-align: left; vertical-align: top; }
        .z { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; } .summe td { font-weight: 700; border-top: 2px solid #333; }
        .kopf { color: #555; font-size: 9.5pt; border-bottom: 2px solid #333; padding-bottom: .4rem; margin-bottom: 1rem; }
        .unterschrift { display: flex; gap: 3rem; margin-top: 3rem; } .unterschrift div { flex: 1; border-top: 1px solid #333; padding-top: .3rem; font-size: 9.5pt; }
        pre { white-space: pre-wrap; font-family: inherit; }
        .knopf { margin: 1rem 0; } @media print { .knopf { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
<div class="knopf"><button onclick="window.print()">Drucken / als PDF speichern</button></div>
<div class="kopf"><?= Html::encode($verein->get('name')) ?><?= $verein->get('anschrift') !== '' ? ' · ' . Html::encode($verein->get('anschrift')) : '' ?></div>
<?= $inhalt ?>
</body>
</html>
