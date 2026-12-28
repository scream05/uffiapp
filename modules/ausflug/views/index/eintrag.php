<?php
/**
 * @var array $e
 * @var int $km Entfernung der Liste, aus der man kommt (für „zurück“)
 * @var int|null $stand
 */

use humhub\helpers\Html;
use humhub\modules\ausflug\components\Daten;
use humhub\modules\ausflug\Module;
use yii\helpers\Url;

$t = fn(string $text, array $p = []) => \humhub\modules\designwahl\components\Gemeinde::t('AusflugModule.base', $text, $p);
$f = Yii::$app->formatter;
[, $icon, $farbe] = Module::RUBRIKEN[$e['rubrik']] ?? ['', 'map-marker', '#3d5a06'];
$stadt = Daten::ausDerStadt($e);
$adresse = $stadt && empty($e['strasse']) ? '' : trim(implode(', ', array_filter([$e['strasse'] ?? '', trim(($e['plz'] ?? '') . ' ' . ($e['ort'] ?? ''))])));
$web = !empty($e['web']) && preg_match('~^https?://~i', $e['web']) ? $e['web'] : null;
$tel = $e['telefon'] ?? '';
$blog = ($e['quelle'] ?? '') === 'wp';
$lage = $blog || $stadt; // Einträge mit Angabe, wie genau der Kartenpunkt ist
$bc = ($blog || $stadt) && !empty($e['bc']) ? Daten::eintrag($e['bc']) : null;
$osm = sprintf('https://www.openstreetmap.org/?mlat=%F&mlon=%F#map=15/%F/%F', $e['lat'], $e['lng'], $e['lat'], $e['lng']);
?>
<?= $this->render('_stil') ?>
<div class="container">
    <div class="panel panel-default">
        <div class="panel-heading">
            <a href="<?= Html::encode(Url::to(['/ausflug/index/index', 'rubrik' => $alle ? null : $e['rubrik'], 'km' => $km === Module::ENTFERNUNG_VORGABE ? null : $km])) ?>"><i class="fa fa-arrow-left" aria-hidden="true"></i> <?= $alle ? $t('Ausflugstipps & Touren') : Html::encode(Module::rubrikText($e['rubrik'])) ?></a>
        </div>
        <div class="panel-body">
            <h1 class="h3" style="margin-top:0"><i class="fa fa-<?= $icon ?>" style="color:<?= Html::encode($farbe) ?>" aria-hidden="true"></i> <?= Html::encode($e['name']) ?></h1>
            <div class="af-meta">
                <?= Html::encode(implode(' · ', array_filter([
                    !empty($e['ort_name']) && $e['ort_name'] !== $e['name'] && $e['ort_name'] !== ($e['ort'] ?? '') ? $e['ort_name'] : '',
                    $e['ort'] ?? '',
                    $t('{km} km von {ort} (Luftlinie)', ['km' => $f->asDecimal($e['km'], 1)]),
                    !empty($e['fahrt_km']) ? $t('ca. {km} km Fahrstrecke', ['km' => $f->asDecimal($e['fahrt_km'], 0)]) : '',
                ]))) ?>
            </div>
            <?php if ($blog): ?>
                <div class="af-merkmale">
                    <span class="af-familie"><i class="fa fa-child" aria-hidden="true"></i> <?= $t('Familientipp') ?></span>
                    <?php foreach ($e['merkmale'] ?? [] as $m): ?><span><?= Html::encode($m) ?></span><?php endforeach ?>
                </div>
            <?php endif ?>

            <?php if (!empty($e['termine'])): ?>
                <div class="af-fakten">
                    <div><strong><?= $t('Termine') ?>:</strong>
                        <?= implode(' · ', array_map(fn($x) => '<span class="af-termin" style="color:#1f5f8b;font-weight:600">' . Html::encode(Daten::terminText($x[0], $x[1])) . '</span>', $e['termine'])) ?>
                    </div>
                </div>
            <?php endif ?>

            <?php if ($e['rubrik'] === 'touren' && isset($e['rundweg'])): ?>
                <div class="af-fakten">
                    <?php if (!empty($e['laenge_km'])): ?><span><i class="fa fa-arrows-h" aria-hidden="true"></i> <?= Html::encode($f->asDecimal($e['laenge_km'], 1)) ?> km</span><?php endif ?>
                    <?php if (!empty($e['dauer_min'])): ?><span><i class="fa fa-clock-o" aria-hidden="true"></i> <?= Html::encode($t('ca. {h} Std.', ['h' => $f->asDecimal($e['dauer_min'] / 60, 1)])) ?></span><?php endif ?>
                    <?php if (!empty($e['aufstieg_m'])): ?><span><i class="fa fa-line-chart" aria-hidden="true"></i> <?= Html::encode($t('{m} m bergauf', ['m' => $e['aufstieg_m']])) ?></span><?php endif ?>
                    <span><i class="fa fa-<?= !empty($e['rundweg']) ? 'refresh' : 'long-arrow-right' ?>" aria-hidden="true"></i> <?= !empty($e['rundweg']) ? $t('Rundweg') : $t('Streckenweg') ?></span>
                </div>
            <?php endif ?>

            <?php if (!empty($e['text'])): ?>
                <div class="af-text"><?= Html::encode($e['text']) ?></div>
            <?php endif ?>

            <?php if (!empty($e['links']) && $blog || $bc): ?>
                <div class="af-fakten">
                    <?php foreach ($e['links'] ?? [] as [$text, $link]): ?>
                        <?php if (preg_match('~^https?://~i', $link)): ?><span><i class="fa fa-external-link" aria-hidden="true"></i> <?= Html::a(Html::encode($text), $link, ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow']) ?></span><?php endif ?>
                    <?php endforeach ?>
                    <?php if ($bc): ?><span><i class="fa fa-info-circle" aria-hidden="true"></i> <?= Html::a($t('Adresse und Kontakt (BayernCloud)'), Url::to(['/ausflug/index/eintrag', 'id' => $bc['id']])) ?></span><?php endif ?>
                </div>
            <?php endif ?>

            <?php if ($adresse !== '' || $tel !== '' || ($web && !$blog)): ?>
                <div class="af-fakten">
                    <?php if ($adresse !== ''): ?><span><i class="fa fa-map-marker" aria-hidden="true"></i> <?= Html::encode($adresse) ?></span><?php endif ?>
                    <?php if ($tel !== ''): ?><span><i class="fa fa-phone" aria-hidden="true"></i> <?= Html::a(Html::encode($tel), 'tel:' . preg_replace('/[^\d+]/', '', $tel)) ?></span><?php endif ?>
                    <?php if ($web && !$blog): ?><span><i class="fa fa-external-link" aria-hidden="true"></i> <?= Html::a($stadt ? $t('Mehr dazu auf {website}', ['website' => \humhub\modules\designwahl\components\Gemeinde::websiteHost()]) : $t('Website'), $web, ['target' => '_blank', 'rel' => 'noopener noreferrer']) ?></span><?php endif ?>
                </div>
            <?php endif ?>

            <?php if ($blog && empty($e['lage_genau'])): ?>
                <p class="help-block"><i class="fa fa-map-marker" aria-hidden="true"></i> <?= $t('Lage ungefähr ({hinweis}) – den genauen Ort findest du in der Beschreibung.', ['hinweis' => Html::encode($e['lage_hinweis'] ?: $t('Ortsmitte'))]) ?></p>
            <?php elseif ($lage && !empty($e['lage_hinweis'])): ?>
                <p class="help-block"><i class="fa fa-map-marker" aria-hidden="true"></i> <?= Html::encode($e['lage_hinweis']) ?></p>
            <?php endif ?>
            <div id="af-karte" class="af-karte-klein" role="region" aria-label="<?= Html::encode($t('Karte')) ?>"></div>
            <p><?= Html::a('<i class="fa fa-location-arrow" aria-hidden="true"></i> ' . $t('Auf OpenStreetMap öffnen (Route planen)'), $osm, ['target' => '_blank', 'rel' => 'noopener noreferrer']) ?></p>
            <?= $this->render('_karte') ?>
            <script <?= Html::nonce() ?>>
            ausflugReady(function () {
                var el = document.getElementById('af-karte');
                if (!el || el._leaflet_id) return;
                var map = ausflugKarte(el), farbe = <?= json_encode($farbe) ?>;
                var linie = <?= json_encode($e['linie'] ?? null) ?>;
                var mk = L.circleMarker([<?= (float)$e['lat'] ?>, <?= (float)$e['lng'] ?>], {radius: 9, color: '#fff', weight: 2, fillColor: farbe, fillOpacity: .95}).addTo(map);
                if (linie && linie.length > 1) {
                    var l = L.polyline(linie, {color: farbe, weight: 4, opacity: .85}).addTo(map);
                    map.fitBounds(l.getBounds().pad(0.08), {maxZoom: 15});
                } else {
                    map.setView(mk.getLatLng(), 15);
                }
            });
            </script>

            <div class="af-quelle">
                <?php if ($blog): ?>
                    <?= $t('Quelle: Beitrag vom {datum} im Blog {blog} (Freizeitideen mit der Familie rund um Uffenheim). {original} {gekuerzt}Angaben ohne Gewähr, bitte Öffnungszeiten und Preise beim Anbieter prüfen.', [
                        'datum' => Html::encode(implode('.', array_reverse(explode('-', $e['datum'])))), // Datum des Beitrags, ohne Zeitzonen-Umrechnung
                        'blog' => Html::a(Module::BLOG_NAME, Module::BLOG_URL, ['target' => '_blank', 'rel' => 'noopener']),
                        'original' => Html::a($t('Zum Originalbeitrag mit Fotos'), $e['beitrag'], ['target' => '_blank', 'rel' => 'noopener']) . '.',
                        'gekuerzt' => str_ends_with($e['text'] ?? '', '…') ? $t('Beschreibung gekürzt.') . ' ' : '',
                    ]) ?>
                <?php elseif ($stadt): ?>
                    <?= $t('Kurz zusammengefasst nach den Angaben auf {link}. Kartenpunkt: OpenStreetMap. Angaben ohne Gewähr.', [
                        'link' => Html::a(Html::encode(\humhub\modules\designwahl\components\Gemeinde::websiteHost()), $web ?: \humhub\modules\designwahl\components\Gemeinde::get('website'), ['target' => '_blank', 'rel' => 'noopener'])]) ?>
                <?php else: ?>
                    <?= $t('Quelle: {urheber}, Lizenz {lizenz}, bereitgestellt über {bct}. {gekuerzt}Angaben ohne Gewähr.', [
                        'urheber' => Html::encode($e['urheber'] ?: '–'),
                        'lizenz' => Html::a(Html::encode($e['lizenz']), $e['lizenz_url'], ['target' => '_blank', 'rel' => 'noopener license']),
                        'bct' => Html::a('BayernCloud Tourismus', 'https://data.bayerncloud.digital', ['target' => '_blank', 'rel' => 'noopener']),
                        'gekuerzt' => str_ends_with($e['text'] ?? '', '…') ? $t('Beschreibung gekürzt.') . ' ' : '',
                    ]) ?>
                    <?php if ($stand): ?><?= $t('Stand: {datum}.', ['datum' => $f->asDatetime($stand, 'dd.MM.yyyy HH:mm')]) ?><?php endif ?>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
