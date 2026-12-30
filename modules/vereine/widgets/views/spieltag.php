<?php
/**
 * Startseite: heutige Spiele aller Sportarten; solange noch eines aussteht oder läuft, lädt sich der Kasten jede Minute neu
 * @var \humhub\modules\vereine\models\VereinSpiel[] $spiele
 * @var string[] $label
 * @var \humhub\modules\vereine\models\Verein $verein erster Verein (Adresse zum Neuladen)
 * @var \humhub\modules\vereine\models\Verein[] $vereinVon Mannschaft-ID => Verein
 * @var int $zeilen so viele sichtbar, der Rest aufklappbar (0 = alle)
 */

use humhub\helpers\Html;
use humhub\modules\vereine\components\Bfv;
use humhub\modules\vereine\components\Spielquellen;

$offen = array_filter($spiele, fn($s) => !$s->istVorbei() && $s->getZustand() === null);
$live = array_filter($spiele, fn($s) => $s->laeuft());
$gestrichen = fn($s) => $s->getZustand() !== null;
$seite = $verein->getSpieleUrl();
$nurFussball = !array_filter($spiele, fn($s) => $s->getQuelle() !== 'bfv');
$mehrereSportarten = count(array_unique(array_map(fn($s) => $s->getQuelle(), $spiele))) > 1;
// Je Sportart ein Link zur Seite (Reihenfolge wie im Menü)
$heuteIds = array_flip(array_map(fn($s) => $s->mannschaft_id, $spiele));
$seiten = [];
foreach ($vereinVon as $mid => $v) {
    if (isset($heuteIds[$mid])) {
        $seiten[$v->id] = $v;
    }
}
// Laufende und kommende zuerst (nach Uhrzeit), dann die jüngsten Ergebnisse; nur die ersten $zeilen sichtbar
usort($spiele, fn($a, $b) => [(int)$a->istVorbei(), $a->istVorbei() ? -$a->getZeitpunkt() : $a->getZeitpunkt()]
    <=> [(int)$b->istVorbei(), $b->istVorbei() ? -$b->getZeitpunkt() : $b->getZeitpunkt()]);
$weitere = $zeilen > 0 ? max(0, count($spiele) - $zeilen) : 0;
$seite = $seite . (str_contains($seite, '?') ? '&' : '?') . 'teil=heute' . ($zeilen > 0 ? '' : '&alle=1');
$seiteLink = $verein->getSpieleUrl();
// Skripte bei vollem Laden und beim Seitenwechsel in der App (PJAX, gilt auch als Ajax), nicht beim minütlichen Neuladen des Kastens
$anfrage = Yii::$app->request;
$mitSkript = $anfrage instanceof \yii\web\Request && (!$anfrage->isAjax || $anfrage->isPjax);
$wertungText = ['s' => Yii::t('VereineModule.base', 'gewonnen'), 'u' => Yii::t('VereineModule.base', 'unentschieden'), 'n' => Yii::t('VereineModule.base', 'verloren')];
?>
<div class="panel panel-default" id="fvs-heute" data-url="<?= Html::encode($seite) ?>" data-aktiv="<?= $offen ? 1 : 0 ?>">
    <style <?= Html::nonce() ?>>
        #fvs-heute .fvh-zeile { display: flex; align-items: center; gap: 8px; padding: 6px 0; border-top: 1px solid var(--bs-border-color, #e5e5e5); color: inherit; text-decoration: none; }
        #fvs-heute .fvh-zeile:first-child { border-top: 0; padding-top: 0; }
        #fvs-heute .fvh-mitte { flex: 1 1 auto; min-width: 0; line-height: 1.3; }
        #fvs-heute .fvh-team { font-weight: 600; }
        #fvs-heute .fvh-gegner { display: block; font-size: .85em; color: var(--bs-secondary-color, #6b6b6b); overflow-wrap: break-word; }
        #fvs-heute .fvh-stand { flex: 0 0 auto; min-width: 48px; text-align: center; font-weight: 700; font-variant-numeric: tabular-nums;
            border-radius: 6px; padding: 3px 7px; background: var(--bs-secondary-bg, #eee); line-height: 1.2; }
        #fvs-heute .fvh-stand small { display: block; font-weight: 400; font-size: .75em; }
        /* Laufender Stand neutral (Stadtblau): Rot/Grün bleiben Niederlage/Sieg nach Abpfiff, sonst wirkt ein 0:1 auswärts wie ein Rückstand */
        #fvs-heute .fvh-live { background: var(--dn-blau, #446e88); color: #fff; }
        /* Eigene Farben: das Stadt-Design setzt success-bg-subtle fast grau (#dfe5ce) – Sieg war nicht als grün erkennbar */
        #fvs-heute .fvh-s { background: #c6e48a; color: #263304; }
        [data-bs-theme="dark"] #fvs-heute .fvh-s { background: #3d5a0a; color: #e3f2c0; }
        #fvs-heute .fvh-n { background: #ffd8d6; color: #661813; }
        [data-bs-theme="dark"] #fvs-heute .fvh-n { background: #5c1a16; color: #ffd8d6; }
        #fvs-heute .fvh-leise { font-weight: 400; font-size: .85em; color: var(--bs-secondary-color, #6b6b6b); background: transparent; }
        #fvs-heute .fvh-punkt { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #c62828; margin-right: 2px; animation: fvh-puls 1.6s ease-in-out infinite; }
        @keyframes fvh-puls { 50% { opacity: .25; } }
        @media (prefers-reduced-motion: reduce) { #fvs-heute .fvh-punkt { animation: none; } }
        #fvs-heute .fvh-abgesetzt { color: var(--bs-danger-text-emphasis, #58151c); }
        #fvs-heute .fvh-weg .fvh-team, #fvs-heute .fvh-weg .fvh-gegner { text-decoration: line-through; opacity: .7; }
        #fvs-heute .fvh-alle { display: flex; flex-wrap: wrap; gap: 2px 12px; margin-top: 8px; }
        #fvs-heute .fvh-weitere { display: block; width: 100%; text-align: start; font-size: .85em; font-weight: 600; padding: 6px 0 0; border: 0;
            border-top: 1px solid var(--bs-border-color, #e5e5e5); background: none; color: var(--bs-link-color, #446e88); cursor: pointer; }
        #fvs-heute .fvh-demo { font-size: .75em; font-weight: 600; padding: 1px 7px; margin-left: 4px; border-radius: 9px; background: var(--bs-secondary-bg, #eee); color: var(--bs-secondary-color, #6b6b6b); }
        #fvs-heute .fvh-mehr { display: none; }
        #fvs-heute.fvh-offen .fvh-mehr { display: flex; }
        #fvs-heute .fvh-sport { flex: 0 0 auto; width: 16px; text-align: center; color: var(--bs-secondary-color, #6b6b6b); }
    </style>
    <div class="panel-heading">
        <?php if ($live): ?><span class="fvh-punkt" aria-hidden="true"></span><?php else: ?><i class="fa <?= $nurFussball ? 'fa-futbol-o' : 'fa-trophy' ?>"></i><?php endif ?>
        <strong><?= $nurFussball ? ($live ? Yii::t('VereineModule.base', 'Fußball live') : Yii::t('VereineModule.base', 'Fußball heute'))
                : ($live ? Yii::t('VereineModule.base', 'Sport live') : Yii::t('VereineModule.base', 'Sport heute')) ?></strong>
        <?php if (array_filter($spiele, fn($s) => $s->spiel_id === 'simulation')): ?><span class="fvh-demo">Demo</span><?php endif ?>
    </div>
    <div class="panel-body">
        <?php foreach ($spiele as $i => $s): ?>
            <?php $stand = $s->getAnzeigeStand(); $wertung = $s->getWertung();
            $v = $vereinVon[$s->mannschaft_id] ?? $verein; $q = Spielquellen::quelle($v);
            // Ohne Heimrecht (Volleyball) steht „gegen …“: dann das eigene Ergebnis zuerst
            if ($stand !== null && $s->getHeimspiel() === null && !$s->heim_eigen) {
                $stand = implode(':', array_reverse(explode(':', $stand)));
            } ?>
            <a class="fvh-zeile<?= $gestrichen($s) ? ' fvh-weg' : '' ?><?= $zeilen > 0 && $i >= $zeilen ? ' fvh-mehr' : '' ?>" href="<?= Html::encode($v->getSpieleUrl() ?: $seiteLink) ?>">
                <?php if ($mehrereSportarten): ?>
                    <i class="fa <?= $q['icon'] ?> fvh-sport" title="<?= Html::encode(Spielquellen::sport($v)) ?>"></i><span class="visually-hidden"><?= Html::encode(Spielquellen::sport($v)) ?>:</span>
                <?php endif ?>
                <span class="fvh-mitte">
                    <span class="fvh-team"><?= Html::encode($label[$s->mannschaft_id] ?? '') ?></span>
                    <span class="fvh-gegner"><?= $s->heim_eigen || $s->getHeimspiel() === null ? Yii::t('VereineModule.base', 'gegen {gegner}', ['gegner' => Html::encode($s->getGegner())])
                            : Yii::t('VereineModule.base', 'bei {gegner}', ['gegner' => Html::encode($s->heim)]) ?></span>
                </span>
                <?php if ($s->laeuft()): ?>
                    <?php $lage = $s->getLiveLage() ?>
                    <span class="fvh-stand fvh-live"<?= $lage !== null ? ' title="' . Html::encode($lage) . '"' : '' ?>><?= $stand !== null ? Html::encode($stand) : Yii::t('VereineModule.base', 'läuft') ?><?php if ($lage !== null): ?><span class="visually-hidden"> – <?= Html::encode($lage) ?></span><?php endif ?>
                        <?php if ($s->ticker_minute !== null): ?><small><?= (int)$s->ticker_minute ?>.</small><?php endif ?></span>
                <?php elseif ($gestrichen($s)): ?>
                    <span class="fvh-stand fvh-leise fvh-abgesetzt"><?= Html::encode($s->getZustand()) ?></span>
                <?php elseif ($wertung !== null): ?>
                    <span class="fvh-stand fvh-<?= $wertung ?>" title="<?= Html::encode($wertungText[$wertung]) ?>"><?= Html::encode($stand) ?></span>
                <?php elseif ($s->istVorbei()): ?>
                    <span class="fvh-stand fvh-leise"><?= Yii::t('VereineModule.base', 'Ergebnis folgt') ?></span>
                <?php else: ?>
                    <span class="fvh-stand fvh-leise"><?= $s->uhrzeit ? Html::encode(Bfv::format($s->getZeitpunkt(), 'Hm')) : '–' ?></span>
                <?php endif ?>
            </a>
        <?php endforeach ?>
        <?php if ($weitere): ?>
            <button type="button" class="fvh-weitere" aria-expanded="false" data-mehr="<?= Html::encode(Yii::t('VereineModule.base', '+ {n} weitere Spiele heute', ['n' => $weitere])) ?>"
                    data-weniger="<?= Html::encode(Yii::t('VereineModule.base', 'Weniger anzeigen')) ?>"><?= Yii::t('VereineModule.base', '+ {n} weitere Spiele heute', ['n' => $weitere]) ?></button>
        <?php endif ?>
        <div class="fvh-alle">
            <?php if (count($seiten) > 1): ?>
                <?php foreach ($seiten as $v): ?>
                    <?= Html::a(Html::encode(Spielquellen::sport($v) . ': ' . ($v->bfv_name ?: $v->name)) . ' <i class="fa fa-angle-right"></i>', $v->getSpieleUrl()) ?>
                <?php endforeach ?>
            <?php else: ?>
                <?= Html::a(Yii::t('VereineModule.base', 'Spiele & Ergebnisse') . ' <i class="fa fa-angle-right"></i>', $seiteLink) ?>
            <?php endif ?>
        </div>
    </div>
</div>
<?php if ($offen && $mitSkript) {
    $this->registerJs(<<<JS
;(function () { // „;“ nötig: der HumHub-Kern beendet sein Skript davor ohne Semikolon
    if (window.fvsHeuteTimer) { return; } // läuft schon (PJAX), findet den neuen Kasten selbst
    function laden() {
        var box = document.getElementById('fvs-heute');
        if (!box || box.dataset.aktiv !== '1') { clearInterval(window.fvsHeuteTimer); window.fvsHeuteTimer = null; return; }
        if (document.hidden) { return; }
        fetch(box.dataset.url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (html) {
                if (html === null || !document.body.contains(box)) { return; }
                if (html.trim() === '') { box.remove(); return; }
                var offen = box.classList.contains('fvh-offen');
                box.outerHTML = html;
                var neu = document.getElementById('fvs-heute');
                if (offen && neu) { neu.classList.add('fvh-offen'); var k = neu.querySelector('.fvh-weitere'); if (k) { k.textContent = k.dataset.weniger; k.setAttribute('aria-expanded', 'true'); } }
            }).catch(function () {});
    }
    window.fvsHeuteTimer = setInterval(laden, 60000);
    if (!window.fvsHeuteSichtbar) { // nur einmal je Seite, PJAX führt diesen Block mehrfach aus
        window.fvsHeuteSichtbar = true;
        document.addEventListener('visibilitychange', function () { if (!document.hidden && window.fvsHeuteTimer) { laden(); } });
    }
})();
JS);
} ?>
<?php if ($mitSkript) {
    // „+ n weitere“ auf- und zuklappen (auch nach dem Neuladen des Kastens)
    $this->registerJs(<<<JS
if (!window.fvsHeuteKlick) {
    window.fvsHeuteKlick = true;
    document.addEventListener('click', function (e) {
        var k = e.target.closest && e.target.closest('#fvs-heute .fvh-weitere');
        if (!k) { return; }
        var box = document.getElementById('fvs-heute');
        var offen = box.classList.toggle('fvh-offen');
        k.textContent = offen ? k.dataset.weniger : k.dataset.mehr;
        k.setAttribute('aria-expanded', offen ? 'true' : 'false');
    });
}
JS);
} ?>
