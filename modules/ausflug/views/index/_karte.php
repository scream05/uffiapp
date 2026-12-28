<?php
/**
 * Leaflet mit Kacheln über den Server des Mängelmelders (Besucher verbinden sich nicht mit OpenStreetMap).
 * Zoom 9–16 deckt den Umkreis von 50 km ab, ab 17 nur das Gemeindegebiet, außerhalb wird dort die Stufe 16 vergrößert
 * (Grenzen in maengelmelder/components/Osm.php).
 */

use humhub\helpers\Html;
use humhub\modules\designwahl\components\Gemeinde;
use humhub\modules\maengelmelder\assets\MapAsset;
use yii\helpers\Url;

MapAsset::register($this);
$tileUrl = str_replace(['ZZ', 'XX', 'YY'], ['{z}', '{x}', '{y}'],
    Url::to(['/maengelmelder/tile/index', 'z' => 'ZZ', 'x' => 'XX', 'y' => 'YY']));
$nah = Gemeinde::kacheln('nah');
$j = fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<script <?= Html::nonce() ?>>
window.ausflugKarte = function (el) {
    var map = L.map(el, {minZoom: 9, maxZoom: 19});
    L.tileLayer(<?= $j($tileUrl) ?>, {
        minZoom: 9, maxZoom: 19, maxNativeZoom: 16,
        attribution: <?= $j('&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> · '
            . Yii::t('AusflugModule.base', 'Daten: {link}', ['link' => '<a href="https://data.bayerncloud.digital" target="_blank" rel="noopener">BayernCloud Tourismus</a>, <a href="' . \humhub\modules\ausflug\Module::BLOG_URL . '" target="_blank" rel="noopener">' . \humhub\modules\ausflug\Module::BLOG_NAME . '</a>'])) ?>
    }).addTo(map);
    L.tileLayer(<?= $j($tileUrl) ?>, {
        minZoom: 17, maxZoom: 19, bounds: <?= $j([[$nah['south'], $nah['west']], [$nah['north'], $nah['east']]]) ?>
    }).addTo(map);
    var c = map.getContainer();
    [['.leaflet-control-zoom-in', <?= $j(Yii::t('AusflugModule.base', 'Vergrößern')) ?>], ['.leaflet-control-zoom-out', <?= $j(Yii::t('AusflugModule.base', 'Verkleinern')) ?>]].forEach(function (z) {
        var b = c.querySelector(z[0]);
        if (b) { b.title = z[1]; b.setAttribute('aria-label', z[1]); }
    });
    return map;
};
// Punktgröße je Zoomstufe: im Überblick klein, nah groß genug zum Antippen
window.ausflugRadius = function (z) { return z <= 10 ? 4 : z <= 12 ? 5 : z <= 14 ? 7 : z <= 16 ? 9 : 11; };
window.ausflugReady = function (fn) {
    (function wait() { (window.L && window.ausflugKarte) ? fn() : setTimeout(wait, 50); })();
};
window.ausflugEsc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; };
</script>
