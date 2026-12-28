<?php
/**
 * @var string $rubrik leer = alle Einträge
 * @var string $q
 * @var int $km
 * @var string $ansicht
 * @var array $eintraege
 * @var int $seite
 * @var array $anzahl
 * @var int|null $stand
 * @var bool $veraltet
 */

use humhub\helpers\Html;
use humhub\modules\ausflug\components\Daten;
use humhub\modules\ausflug\Module;
use yii\helpers\Url;

$t = fn(string $text, array $p = []) => \humhub\modules\designwahl\components\Gemeinde::t('AusflugModule.base', $text, $p);
$proSeite = 40;
$kmUrl = $km === Module::ENTFERNUNG_VORGABE ? null : $km; // nur abweichende Entfernung in die Links
$stadtVorn = $eintraege !== [] && Daten::ausDerStadt($eintraege[0]); // eigene Gemeinde steht zuerst (Daten::filtern)
$seiten = max(1, (int)ceil(count($eintraege) / $proSeite));
$seite = min($seite, $seiten);
$stadtLink = Html::a(Html::encode(\humhub\modules\designwahl\components\Gemeinde::websiteHost()), \humhub\modules\designwahl\components\Gemeinde::get('website'), ['target' => '_blank', 'rel' => 'noopener']);
$farbe = Module::RUBRIKEN[$rubrik][2] ?? '#446e88';
$eintragUrl = fn(array $e) => Url::to(['/ausflug/index/eintrag', 'id' => $e['id'], 'alle' => $rubrik === '' ? 1 : null, 'km' => $kmUrl]); // „zurück“ führt wieder zu allen
$mitte = \humhub\modules\designwahl\components\Gemeinde::mitte();
$url = fn(array $p = []) => Url::to(array_merge(['/ausflug/index/index'], array_filter(array_merge(
    ['rubrik' => $rubrik, 'q' => $q, 'km' => $kmUrl, 'ansicht' => $ansicht === 'karte' ? 'karte' : null], $p),
    fn($v) => $v !== null && $v !== '')));
?>
<?= $this->render('_stil') ?>
<div class="container">
    <div class="panel panel-default">
        <div class="panel-heading"><i class="fa fa-map-signs" aria-hidden="true"></i> <strong><?= $t('Ausflugstipps & Touren') ?></strong></div>
        <div class="panel-body" style="--af-farbe: <?= Html::encode($farbe) ?>">
            <p><?= $t('Sehenswertes, Touren, Veranstaltungen und mehr im Umkreis von 50 km um {ort} – aus den offenen Daten der BayernCloud Tourismus, dazu Familientipps aus dem Blog {blog}. Termine aus {ort} selbst findest du unter {termine}.', [
                    'blog' => Html::a(Module::BLOG_NAME, Module::BLOG_URL, ['target' => '_blank', 'rel' => 'noopener']),
                    'termine' => Html::a($t('Termine'), \humhub\modules\designwahl\Module::zielUrl('veranstaltungen', '/calendar/view/index') ?? Url::to(['/calendar/global/index']))]) ?></p>

            <?php if ($stadtVorn): ?>
                <p><?= $t('Ganz oben stehen die Sehenswürdigkeiten in {ort} und den Ortsteilen.') ?></p>
            <?php endif ?>

            <?php if ($stand === null): ?>
                <div class="alert alert-warning"><?= $t('Die Ausflugstipps werden gerade eingerichtet. Schau bitte später noch einmal vorbei.') ?></div>
            <?php elseif ($veraltet): ?>
                <div class="alert alert-warning"><?= $t('Die Daten konnten seit {datum} nicht aktualisiert werden. Termine und Öffnungszeiten bitte beim Anbieter prüfen.', ['datum' => Yii::$app->formatter->asDate($stand, 'dd.MM.yyyy')]) ?></div>
            <?php endif ?>

            <ul class="af-reiter" role="list">
                <?php if ($anzahl): ?>
                    <li><a href="<?= Html::encode(Url::to(['/ausflug/index/index', 'km' => $kmUrl, 'ansicht' => $ansicht === 'karte' ? 'karte' : null])) ?>"
                           class="<?= $rubrik === '' ? 'aktiv' : '' ?>" <?= $rubrik === '' ? 'aria-current="page"' : '' ?>>
                            <?= $t('Alle') ?><span class="af-zahl"><?= array_sum($anzahl) ?></span></a></li>
                <?php endif ?>
                <?php foreach (Module::RUBRIKEN as $id => [, $icon, $f]): ?>
                    <?php if (!isset($anzahl[$id])) continue; ?>
                    <li><a href="<?= Html::encode(Url::to(['/ausflug/index/index', 'rubrik' => $id, 'km' => $kmUrl, 'ansicht' => $ansicht === 'karte' ? 'karte' : null])) ?>"
                           class="<?= $id === $rubrik ? 'aktiv' : '' ?>" <?= $id === $rubrik ? 'aria-current="page"' : '' ?>>
                            <i class="fa fa-<?= $icon ?>" aria-hidden="true"></i> <?= Html::encode(Module::rubrikText($id)) ?><span class="af-zahl"><?= (int)$anzahl[$id] ?></span></a></li>
                <?php endforeach ?>
            </ul>

            <form class="af-filter" method="get" action="<?= Html::encode(Url::to(['/ausflug/index/index'])) ?>" role="search">
                <?php if ($rubrik !== ''): ?><input type="hidden" name="rubrik" value="<?= Html::encode($rubrik) ?>"><?php endif ?>
                <?php if ($ansicht === 'karte'): ?><input type="hidden" name="ansicht" value="karte"><?php endif ?>
                <input type="search" name="q" class="form-control" value="<?= Html::encode($q) ?>" placeholder="<?= Html::encode($t('Suchen, z. B. Burg, Rothenburg, Radweg')) ?>" aria-label="<?= Html::encode($t('Suchen')) ?>">
                <select name="km" class="form-control" aria-label="<?= Html::encode($t('Entfernung')) ?>">
                    <?php foreach (Module::ENTFERNUNGEN as $k): ?>
                        <option value="<?= $k ?>" <?= $km === $k ? 'selected' : '' ?>><?= $t('bis {km} km', ['km' => $k]) ?></option>
                    <?php endforeach ?>
                </select>
                <button class="btn btn-primary" type="submit"><?= $t('Suchen') ?></button>
                <span style="flex:1"></span>
                <div class="btn-group" role="group" aria-label="<?= Html::encode($t('Ansicht')) ?>">
                    <a class="btn btn-<?= $ansicht === 'liste' ? 'primary' : 'light' ?>" href="<?= Html::encode($url(['ansicht' => null, 'seite' => null])) ?>"><i class="fa fa-list" aria-hidden="true"></i> <?= $t('Liste') ?></a>
                    <a class="btn btn-<?= $ansicht === 'karte' ? 'primary' : 'light' ?>" href="<?= Html::encode($url(['ansicht' => 'karte'])) ?>"><i class="fa fa-map-o" aria-hidden="true"></i> <?= $t('Karte') ?></a>
                </div>
            </form>

            <?php if ($eintraege === [] && $stand !== null): ?>
                <p class="text-muted"><?= $t('Keine Einträge gefunden.') ?></p>
            <?php elseif ($ansicht === 'karte'): ?>
                <?php
                $punkte = array_map(fn($e) => [
                    'lat' => $e['lat'], 'lng' => $e['lng'], 'name' => $e['name'],
                    'url' => $eintragUrl($e), 'farbe' => Module::RUBRIKEN[$e['rubrik']][2] ?? $farbe,
                    'info' => implode(' · ', array_filter([
                        isset($e['start']) ? Daten::terminText($e['start'], $e['ende']) : '',
                        $e['ort'] ?? '',
                        Yii::$app->formatter->asDecimal($e['km'], 1) . ' km',
                    ])),
                ], $eintraege);
                ?>
                <div id="af-karte" class="af-karte" role="region" aria-label="<?= Html::encode($t('Karte')) ?>"></div>
                <p class="help-block" style="margin-top:8px"><?= $t('{anzahl} Einträge auf der Karte. Entfernungen in Luftlinie ab dem {mitte} {ort}.', ['anzahl' => count($punkte), 'mitte' => $mitte['name'] ?? 'Ortskern']) ?></p>
                <?= $this->render('_karte') ?>
                <script <?= Html::nonce() ?>>
                ausflugReady(function () {
                    var el = document.getElementById('af-karte');
                    if (!el || el._leaflet_id) return;
                    var map = ausflugKarte(el), punkte = <?= json_encode($punkte, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, gruppe = [], belegt = {};
                    map.setView([<?= (float)$mitte['lat'] ?>, <?= (float)$mitte['lng'] ?>], 10);
                    L.circleMarker([<?= (float)$mitte['lat'] ?>, <?= (float)$mitte['lng'] ?>], {radius: 6, color: '#fff', weight: 2, fillColor: '#222', fillOpacity: 1})
                        .bindTooltip(<?= json_encode(\humhub\modules\designwahl\components\Gemeinde::name(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>).addTo(map);
                    // Punkte an derselben Stelle (z. B. mehrere in einer Ortsmitte) im Kreis von rund 15 m auffächern
                    punkte.forEach(function (p) {
                        var k = p.lat.toFixed(4) + ',' + p.lng.toFixed(4), n = belegt[k] = (belegt[k] || 0) + 1;
                        if (n > 1) {
                            var w = (n - 2) * Math.PI / 3, r = 0.000135 * (1 + Math.floor((n - 2) / 6));
                            p.lat += r * Math.sin(w);
                            p.lng += r * Math.cos(w) / Math.cos(p.lat * Math.PI / 180);
                        }
                    });
                    // Rückwärts zeichnen: die ersten Einträge der Liste liegen oben
                    punkte.reverse().forEach(function (p) {
                        gruppe.push(L.circleMarker([p.lat, p.lng], {radius: ausflugRadius(map.getZoom()), color: '#fff', weight: 2, fillColor: p.farbe, fillOpacity: .95})
                            .bindPopup('<strong><a href="' + ausflugEsc(p.url) + '">' + ausflugEsc(p.name) + '</a></strong><br>' + ausflugEsc(p.info))
                            .addTo(map));
                    });
                    map.on('zoomend', function () {
                        var z = map.getZoom(), r = ausflugRadius(z);
                        gruppe.forEach(function (m) { m.setRadius(r); m.setStyle({weight: z <= 12 ? 1 : 2}); });
                    });
                    if (gruppe.length) {
                        map.fitBounds(L.featureGroup(gruppe).getBounds().pad(0.1), {maxZoom: 14, animate: false});
                    }
                });
                </script>
            <?php else: ?>
                <div>
                    <?php $vorher = null; $stadtVorher = $seite > 1 ? Daten::ausDerStadt($eintraege[($seite - 1) * $proSeite - 1]) : null; foreach (array_slice($eintraege, ($seite - 1) * $proSeite, $proSeite) as $i => $e): ?>
                        <?php $lauf = $rubrik === 'veranstaltungen' && Daten::laufend($e); ?>
                        <?php if ($lauf && $vorher !== true): ?>
                            <h2 class="h5 af-abschnitt"><?= $t('Läuft bereits: Ausstellungen, Märkte und mehr') ?></h2>
                        <?php endif; $vorher = $lauf; ?>
                        <?php $ausStadt = Daten::ausDerStadt($e); ?>
                        <?php if ($stadtVorn && $ausStadt !== $stadtVorher): ?>
                            <h2 class="h5 af-abschnitt"><?= $ausStadt ? $t('In {ort} und den Ortsteilen') : $t('Weitere Tipps nach Entfernung') ?></h2>
                        <?php endif; $stadtVorher = $ausStadt; ?>
                        <div class="af-eintrag">
                            <h3><a href="<?= Html::encode($eintragUrl($e)) ?>"><?= Html::encode($e['name']) ?></a></h3>
                            <div class="af-meta">
                                <?= implode(' · ', array_filter([
                                    $rubrik === '' && isset(Module::RUBRIKEN[$e['rubrik']]) ? '<span class="af-rubrik" style="color:' . Module::RUBRIKEN[$e['rubrik']][2] . '"><i class="fa fa-' . Module::RUBRIKEN[$e['rubrik']][1] . '" aria-hidden="true"></i> ' . Html::encode(Module::rubrikText($e['rubrik'])) . '</span>' : '',
                                    isset($e['start']) ? '<span class="af-termin">' . Html::encode(Daten::terminText($e['start'], $e['ende'])) . '</span>' : '',
                                    !empty($e['ort']) ? Html::encode($e['ort']) : '',
                                    !empty($e['laenge_km']) ? Html::encode(Yii::$app->formatter->asDecimal($e['laenge_km'], 1) . ' km ' . $t('Strecke')) : '',
                                    !empty($e['dauer_min']) ? Html::encode($t('ca. {h} Std.', ['h' => Yii::$app->formatter->asDecimal($e['dauer_min'] / 60, 1)])) : '',
                                    Html::encode($t('{km} km entfernt', ['km' => Yii::$app->formatter->asDecimal($e['km'], 1)])),
                                ])) ?>
                            </div>
                            <?php if (!empty($e['kurz'])): ?>
                                <p class="af-kurz"><?= Html::encode($e['kurz']) ?></p>
                            <?php endif ?>
                            <?php if (($e['quelle'] ?? '') === 'wp'): ?>
                                <div class="af-lizenz"><span class="af-familie"><i class="fa fa-child" aria-hidden="true"></i> <?= $t('Familientipp') ?></span> · <?= Html::encode(Module::BLOG_NAME) ?></div>
                            <?php elseif ($ausStadt): ?>
                                <div class="af-lizenz"><?= $t('Quelle: {link}', ['link' => Html::encode(\humhub\modules\designwahl\components\Gemeinde::websiteHost())]) ?></div>
                            <?php else: ?>
                                <div class="af-lizenz"><?= Html::encode(implode(' · ', array_filter([$e['urheber'] ? '© ' . $e['urheber'] : '', $e['lizenz']]))) ?></div>
                            <?php endif ?>
                        </div>
                    <?php endforeach ?>
                </div>
                <?php if ($seiten > 1): ?>
                    <nav class="af-seiten" aria-label="<?= Html::encode($t('Seiten')) ?>">
                        <?php if ($seite > 1): ?><a class="btn btn-light" href="<?= Html::encode($url(['seite' => $seite - 1])) ?>">‹ <?= $t('Zurück') ?></a><?php endif ?>
                        <span><?= $t('Seite {a} von {b}', ['a' => $seite, 'b' => $seiten]) ?></span>
                        <?php if ($seite < $seiten): ?><a class="btn btn-light" href="<?= Html::encode($url(['seite' => $seite + 1])) ?>"><?= $t('Weiter') ?> ›</a><?php endif ?>
                    </nav>
                <?php endif ?>
            <?php endif ?>

            <?php if ($stand !== null && $km < max(Module::ENTFERNUNGEN)): ?>
                <p class="af-weiter"><?= $t('Weitere Tipps nach Entfernung') ?>:
                    <?php foreach (Module::ENTFERNUNGEN as $k): ?>
                        <?php if ($k > $km): ?><a class="btn btn-light btn-sm" href="<?= Html::encode($url(['km' => $k, 'seite' => null])) ?>"><?= $t('bis {km} km', ['km' => $k]) ?></a><?php endif ?>
                    <?php endforeach ?>
                </p>
            <?php endif ?>

            <div class="af-quelle">
                <?= $t('Quelle: {link} – offene Daten der Tourismusorganisationen in Bayern. Lizenz und Urheber stehen bei jedem Eintrag; Beschreibungen sind teils gekürzt. Angaben ohne Gewähr, bitte Termine und Öffnungszeiten beim Anbieter prüfen.', [
                    'link' => Html::a('BayernCloud Tourismus', 'https://data.bayerncloud.digital', ['target' => '_blank', 'rel' => 'noopener'])]) ?>
                <?= $t('Einträge mit „Familientipp“ stammen aus dem Blog {blog}.', [
                    'blog' => Html::a(Module::BLOG_NAME, Module::BLOG_URL, ['target' => '_blank', 'rel' => 'noopener'])]) ?>
                <?php if ($stadtVorn): ?>
                    <?= $t('Die Einträge aus {ort} sind kurz zusammengefasst nach den Angaben auf der Website {link}.', ['link' => $stadtLink]) ?>
                <?php endif ?>
                <?php if ($stand): ?>
                    <?= $t('Stand: {datum}.', ['datum' => Yii::$app->formatter->asDatetime($stand, 'dd.MM.yyyy HH:mm')]) ?>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
