<?php
/**
 * @var \humhub\modules\vereine\models\Verein[] $vereine
 * @var \humhub\modules\vereine\models\Verein[] $mine
 * @var array $anzahl Kategorie => Anzahl der Vereine
 * @var string $q
 * @var string $kategorie
 * @var string $ortsteil
 * @var \humhub\modules\vereine\Module $module
 * @var string[] $verwalter Verein-ID => Name des ersten Verwalters (nur für Admins gefüllt)
 */

use humhub\helpers\Html;

$space = $this->context->contentContainer;
$filtered = trim($q) !== '' || $kategorie !== '' || $ortsteil !== '';
$anriss = function (string $text): string { // ganze Wörter bis 100 Zeichen
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    return mb_strlen($text) <= 100 ? $text : preg_replace('/[\s,;:–-]+\S*$/u', '', mb_substr($text, 0, 100)) . ' …';
};
$url = fn(array $p = []) => $space->createUrl('/vereine/verein/index', array_filter($p, fn($v) => $v !== ''));
?>
<?php if ($mine): ?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= Yii::t('VereineModule.base', 'Meine Vereine') ?></strong></div>
    <div class="panel-body">
        <?php foreach ($mine as $v): ?>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                <?= $this->render('_logo', ['verein' => $v, 'size' => 32]) ?>
                <span style="flex:1"><?= Html::a(Html::encode($v->name), $v->getUrl()) ?></span>
                <?= Html::a('<i class="fa fa-calendar-plus-o"></i> ' . Yii::t('VereineModule.base', 'Termin eintragen'), $space->createUrl('/vereine/termin/create', ['verein' => $v->id]), ['class' => 'btn btn-sm btn-primary']) ?>
            </div>
        <?php endforeach ?>
    </div>
</div>
<?php endif ?>

<?php // Spiele & Ergebnisse stehen auf der Seite „Sport“ (Menüpunkt, spiele/index ohne Verein) ?>

<div class="panel panel-default">
    <div class="panel-heading"><strong><?= Yii::t('VereineModule.base', 'Vereinsverzeichnis') ?></strong></div>
    <div class="panel-body">
        <p class="help-block"><?= \humhub\modules\designwahl\components\Gemeinde::t('VereineModule.base', 'Vereine, Gruppen und Initiativen in {ort} und den Ortsteilen. Ihre Termine stehen im gemeinsamen Kalender unter „Veranstaltungen“. Du bist im Vorstand eines Vereins? Öffne die Seite deines Vereins und frag dort an, ob du ihn verwalten darfst.') ?></p>
        <div class="gw-branchen" role="group" aria-label="<?= Html::encode(Yii::t('VereineModule.base', 'Kategorie')) ?>">
            <?php foreach ($module->categories as $k): ?>
                <?php if (empty($anzahl[$k]) && $kategorie !== $k) continue; ?>
                <?= Html::a(Html::encode($module->kategorieLabel($k)) . ' <span class="gw-zahl">' . (int)($anzahl[$k] ?? 0) . '</span>',
                    $url(['kategorie' => $kategorie === $k ? '' : $k, 'ortsteil' => $ortsteil, 'q' => $q]),
                    ['class' => 'gw-branche' . ($kategorie === $k ? ' aktiv' : ''), 'aria-current' => $kategorie === $k ? 'true' : null]) ?>
            <?php endforeach ?>
        </div>

        <?= Html::beginForm($url(), 'get', ['class' => 'verein-filter', 'style' => 'display:flex;flex-wrap:wrap;gap:8px;margin:12px 0']) ?>
            <?= Html::hiddenInput('cguid', $space->guid) ?>
            <?= Html::textInput('q', $q, ['class' => 'form-control', 'placeholder' => Yii::t('VereineModule.base', 'Suchen …'), 'style' => 'flex:2 1 180px', 'aria-label' => Yii::t('VereineModule.base', 'Suchen')]) ?>
            <?= Html::dropDownList('kategorie', $kategorie, array_combine($module->categories, array_map([$module, 'kategorieLabel'], $module->categories)),
                ['class' => 'form-control', 'prompt' => Yii::t('VereineModule.base', 'Alle Kategorien'), 'style' => 'flex:1 1 150px', 'aria-label' => Yii::t('VereineModule.base', 'Kategorie')]) ?>
            <?= Html::dropDownList('ortsteil', $ortsteil, array_combine($module->ortsteile, array_map([$module, 'ortLabel'], $module->ortsteile)),
                ['class' => 'form-control', 'prompt' => Yii::t('VereineModule.base', 'Alle Orte'), 'style' => 'flex:1 1 130px', 'aria-label' => Yii::t('VereineModule.base', 'Ort')]) ?>
            <button type="submit" class="btn btn-light"><i class="fa fa-search"></i> <?= Yii::t('VereineModule.base', 'Filtern') ?></button>
            <?php if ($filtered): ?>
                <?= Html::a(Yii::t('VereineModule.base', 'Zurücksetzen'), $url(), ['class' => 'btn btn-link']) ?>
            <?php endif ?>
        <?= Html::endForm() ?>

        <p class="text-muted"><?= Yii::t('VereineModule.base', '{n, plural, =1{# Eintrag} other{# Einträge}}', ['n' => count($vereine)]) ?></p>
        <div class="gw-liste">
            <?php foreach ($vereine as $v): ?>
                <a href="<?= Html::encode($v->getUrl()) ?>" class="gw-karte">
                    <?= $this->render('_logo', ['verein' => $v, 'size' => 52]) ?>
                    <span style="flex:1;min-width:0">
                        <strong><?= Html::encode($v->name) ?></strong>
                        <small class="text-muted" style="display:block"><?= Html::encode($module->kategorieLabel($v->kategorie)) ?> · <?= Html::encode($module->ortLabel($v->ortsteil)) ?></small>
                        <?php if (trim((string)$v->beschreibung) !== ''): ?>
                            <small style="display:block;margin-top:2px"><?= Html::encode($anriss($v->beschreibung)) ?></small>
                        <?php endif ?>
                        <?php if (isset($verwalter[$v->id])): ?>
                            <small class="text-muted" style="display:block;margin-top:2px"><i class="fa fa-user" aria-hidden="true"></i> <?= Yii::t('VereineModule.base', 'Verwalter') ?>: <?= Html::encode($verwalter[$v->id]) ?></small>
                        <?php endif ?>
                        <?php // Nur „wartet auf Freigabe“ (sehen nur Verwalter); „aus öffentlichen Quellen“ steht auf der Vereinsseite ?>
                        <?php if ($v->status === \humhub\modules\vereine\models\Verein::STATUS_VORGESCHLAGEN): ?>
                            <small class="text-muted" style="display:block"><i class="fa fa-hourglass-half" aria-hidden="true"></i> <?= Html::encode($v->getStatusLabel()) ?></small>
                        <?php endif ?>
                    </span>
                </a>
            <?php endforeach ?>
        </div>
        <?php if (!$vereine): ?>
            <p><?= Yii::t('VereineModule.base', 'Nichts gefunden.') ?></p>
        <?php endif ?>
        <p style="margin-top:14px"><?= Yii::t('VereineModule.base', 'Dein Verein fehlt?') ?><br>
            <?= Html::a('<i class="fa fa-plus" aria-hidden="true"></i> ' . Yii::t('VereineModule.base', 'Verein vorschlagen'), $space->createUrl('/vereine/verein/create'), ['class' => 'btn btn-primary', 'style' => 'margin-top:6px']) ?></p>
    </div>
</div>
<?= $this->renderFile(\humhub\modules\verzeichnis\Module::LISTE_STIL) ?>
