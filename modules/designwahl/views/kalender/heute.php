<?php
/**
 * Bereich „Heute & morgen“ der Startseite (KalenderController::actionHeute, eingesetzt von neu.js).
 *
 * @var array $laeuft mehrtägige Termine, die schon laufen
 * @var array $tage ['heute' => [...], 'morgen' => [...]]
 * @var array $naechste die nächsten Termine, wenn heute und morgen nichts ist
 * @var string $morgenDatum
 * @var string $alleUrl
 */

use humhub\helpers\Html;

$zeile = function (array $t): string {
    $farbe = preg_match('/^#[0-9a-fA-F]{3,8}$/', $t['farbe']) ? ' style="--dn-tm-farbe:' . $t['farbe'] . '"' : '';
    $mitBild = !empty($t['bild']) ? ' dn-tm-mit-bild' : '';
    return '<li><a class="dn-tm-termin' . $mitBild . '" href="' . Html::encode($t['url']) . '"' . $farbe . '>'
        . '<span class="dn-tm-zeit">' . Html::encode($t['text']) . '</span>'
        . '<span class="dn-tm-titel">' . Html::encode($t['titel']) . '</span>'
        . ($t['ort'] !== '' ? '<span class="dn-tm-ort">' . Html::encode($t['ort']) . '</span>' : '')
        . (!empty($t['bild']) ? '<img class="dn-tm-bild" src="' . Html::encode($t['bild']) . '" alt="" decoding="async">' : '')
        . '</a></li>';
};
$block = function (string $titel, array $liste, string $klasse = '') use ($zeile): string {
    if ($liste === []) {
        return '';
    }
    return '<div class="dn-tm-tag' . $klasse . '">' . ($titel !== '' ? '<h3>' . Html::encode($titel) . '</h3>' : '') . '<ul>' . implode('', array_map($zeile, $liste)) . '</ul></div>';
};
?>
<div class="dn-tm-kopf">
    <h2><?= $naechste !== [] ? Yii::t('DesignwahlModule.base', 'Nächste Termine') : Yii::t('DesignwahlModule.base', 'Heute & morgen') ?></h2>
    <a class="dn-tm-alle" href="<?= Html::encode($alleUrl) ?>"><?= Yii::t('DesignwahlModule.base', 'Alle Termine') ?> <i class="fa fa-angle-right" aria-hidden="true"></i></a>
</div>
<?php if ($naechste !== []): ?>
    <p class="dn-tm-leer"><?= Yii::t('DesignwahlModule.base', 'Heute und morgen steht nichts im Kalender.') ?></p>
    <?= $block('', $naechste) ?>
<?php else: ?>
    <?= $block(Yii::t('DesignwahlModule.base', 'Heute'), $tage['heute']) ?>
    <?= $block(Yii::t('DesignwahlModule.base', 'Morgen, {datum}', ['datum' => $morgenDatum]), $tage['morgen']) ?>
<?php endif ?>
<?= $block(Yii::t('DesignwahlModule.base', 'Läuft gerade'), $laeuft, ' dn-tm-laeuft') ?>
