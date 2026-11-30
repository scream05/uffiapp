<?php
/**
 * Start und Schatzbuch des Kinder-Audioguides (/audioguide).
 *
 * @var \yii\web\View $this
 * @var array $daten
 * @var string $res
 */

use humhub\helpers\Html;

$geplant = 10; // geplante Zahl der Stationen (Konzept vom 30.11.2026); bisher gibt es nur die Probestation
?>
<header class="kopf">
    <div class="breite">
        <img src="<?= $res ?>/uffi-loewe.svg" alt="Uffi, der Löwe">
        <div>
            <div class="titel">Hörabenteuer in Uffenheim</div>
            <h1><?= Html::encode($daten['titel']) ?></h1>
            <p class="kurz"><?= Html::encode($daten['untertitel']) ?></p>
        </div>
    </div>
</header>
<main class="breite">
    <?php if (!empty($daten['hinweis_probe'])): ?>
        <p class="probe"><?= Html::encode($daten['hinweis_probe']) ?></p>
    <?php endif ?>

    <section class="karte">
        <h2>So geht's</h2>
        <ol>
            <li>Such die Schilder mit Uffi, dem Löwen, an den alten Häusern und Türmen in Uffenheim.</li>
            <li>Scann den QR-Code und hör dir die Geschichte an.</li>
            <li>Löse das Rätsel. Dann bekommst du eine Schatzziffer.</li>
            <li>Mit allen Ziffern öffnest du am Ende die Schatztruhe des Türmers.</li>
        </ol>
    </section>

    <section class="karte">
        <h2>Dein Schatzbuch</h2>
        <div class="schatzbuch" id="schatzbuch">
            <?php for ($i = 1; $i <= $geplant; $i++): ?>
                <?php $da = isset($daten['stationen'][(string)$i]); ?>
                <div class="feld" data-nr="<?= $i ?>"><div><span class="z">?</span><small><?= $da ? 'Nr. ' . $i : 'bald' ?></small></div></div>
            <?php endfor ?>
        </div>
        <p id="stand">Du hast noch keine Ziffer gefunden.</p>
    </section>

    <section class="karte">
        <h2>Stationen</h2>
        <?php foreach ($daten['stationen'] as $nr => $s): ?>
            <p><a class="knopf" href="/audioguide/<?= Html::encode($nr) ?>"><?= Html::encode($nr) ?>. <?= Html::encode($s['name']) ?></a><br>
                <small><?= Html::encode($s['kurz']) ?> · <?= Html::encode($s['ort']) ?></small></p>
        <?php endforeach ?>
        <p><small>Weitere Stationen folgen.</small></p>
    </section>
</main>
<script <?= Html::nonce() ?>>
(function () {
    var g = {};
    try { g = JSON.parse(localStorage.getItem('audioguide.ziffern') || '{}') || {}; } catch (e) {}
    var n = 0;
    document.querySelectorAll('#schatzbuch .feld').forEach(function (f) {
        if (g[f.dataset.nr] !== undefined) { f.classList.add('voll'); f.querySelector('.z').textContent = g[f.dataset.nr]; n++; }
    });
    if (n) document.getElementById('stand').textContent = n === 1 ? 'Du hast schon 1 Ziffer gefunden. Weiter so!' : 'Du hast schon ' + n + ' Ziffern gefunden. Weiter so!';
})();
</script>
