<?php
/**
 * @var array $bereiche aus Auskunft::bereiche()
 * @var bool $offen alle Bereiche aufgeklappt (Archiv)
 */

use humhub\modules\designwahl\components\Auskunft;
use yii\helpers\Html;

$t = fn($s) => Yii::t('DesignwahlModule.base', $s);
$wert = function ($v, string $spalte) use ($t): string {
    if ($v === null || $v === '') {
        return '';
    }
    if (is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)(?: (\d\d:\d\d)(?::\d\d)?)?$/', $v, $m)) {
        return "$m[3].$m[2].$m[1]" . (isset($m[4]) ? ', ' . $m[4] : '');
    }
    if ($spalte === 'Adresse' && preg_match('~^https?://~', (string)$v)) {
        return Html::a(Html::encode($t('Öffnen')), $v, ['target' => '_blank', 'rel' => 'noopener']);
    }
    return Html::encode(in_array($spalte, Auskunft::FESTE_WERTE, true)
        || ($spalte === 'Wert' && in_array($v, ['ja', 'gespeichert, aus Sicherheitsgründen nicht angezeigt'], true)) ? $t((string)$v) : (string)$v);
};
foreach ($bereiche as $b):
    // leere Spalten weglassen
    $spalten = [];
    foreach ($b['zeilen'] as $z) {
        foreach ($z as $k => $v) {
            if ($v !== null && $v !== '') {
                $spalten[$k] = true;
            }
        }
    }
    $spalten = $b['zeilen'] ? array_values(array_intersect(array_keys(array_merge(...$b['zeilen'])), array_keys($spalten))) : []; ?>
<details class="au-bereich"<?= $offen || $b['fehler'] ? ' open' : '' ?>>
    <summary><?= Html::encode($t($b['titel'])) ?><?php if (!$b['fehler']): ?> <span>(<?= count($b['zeilen']) ?>)</span><?php endif ?></summary>
    <div class="au-innen">
        <?php if ($b['hinweis']): ?><p><?= Html::encode($t($b['hinweis'])) ?></p><?php endif ?>
        <?php if ($spalten): ?>
        <table class="au-tabelle">
            <thead><tr><?php foreach ($spalten as $s): ?><th scope="col"><?= Html::encode($t($s)) ?></th><?php endforeach ?></tr></thead>
            <tbody><?php foreach ($b['zeilen'] as $z): ?><tr><?php foreach ($spalten as $s): ?><td data-spalte="<?= Html::encode($t($s)) ?>"><?= $wert($z[$s] ?? null, $s) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody>
        </table>
        <?php endif ?>
    </div>
</details>
<?php endforeach ?>
