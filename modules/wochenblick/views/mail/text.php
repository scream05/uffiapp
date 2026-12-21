<?php
/**
 * Wochenüberblick als reiner Text (E-Mail ohne HTML, Konsole wochenblick/zeigen)
 * @var array $d Ueberblick::daten()
 */

use humhub\modules\wochenblick\components\Ueberblick;
use yii\helpers\Url;

$z = [\humhub\modules\designwahl\components\Gemeinde::t('WochenblickModule.base', 'Das steht in {ort} an ({von} bis {bis}):', ['von' => Ueberblick::tag($d['von']), 'bis' => Ueberblick::tag($d['bis'])])];
if ($d['wetter']) {
    $z[] = "\n" . Yii::t('WochenblickModule.base', 'Wetter am Wochenende');
    foreach ($d['wetter'] as [$tag, $symbol, $text, $min, $max, $regen]) {
        $z[] = "- $tag: $text, {$min}–{$max} °C" . ($regen >= 0.5 ? ', ' . Yii::t('WochenblickModule.base', '{mm} mm Regen', ['mm' => Yii::$app->formatter->asDecimal($regen, 1)]) : '');
    }
}
if ($d['termine']) {
    $z[] = "\n" . Yii::t('WochenblickModule.base', 'Veranstaltungen');
    foreach ($d['termine'] as [$datum, $uhr, $titel, $ort, $url]) {
        $z[] = "- $datum" . ($uhr !== '' ? ", $uhr" : '') . ": $titel" . ($ort !== '' ? " ($ort)" : '') . "\n  $url";
    }
    if ($d['mehrTermine']) {
        $z[] = Yii::t('WochenblickModule.base', '{n, plural, =1{1 weiterer Termin} other{# weitere Termine}} im Kalender', ['n' => $d['mehrTermine']]);
    }
}
if ($d['abfuhr']) {
    $z[] = "\n" . Yii::t('WochenblickModule.base', 'Müllabfuhr') . ((!class_exists(\humhub\modules\abfuhr\components\Erinnerung::class) || \humhub\modules\abfuhr\components\Erinnerung::geteilt())
        ? ' (' . ($d['gebiet'] === 'ortsteil' ? Yii::t('WochenblickModule.base', 'Ortsteile') : Yii::t('WochenblickModule.base', 'Kernstadt')) . ')' : '');
    foreach ($d['abfuhr'] as [$tag, $text]) {
        $z[] = "- $tag: $text";
    }
}
if ($d['spiele']) {
    $z[] = "\n" . Yii::t('WochenblickModule.base', 'Spiele am Wochenende');
    foreach ($d['spiele'] as [$tag, $uhr, $text, $zustand]) {
        $z[] = "- $tag" . ($uhr !== '' ? ", $uhr" : '') . ": $text" . ($zustand !== '' ? " ($zustand)" : '');
    }
}
if ($d['sitzungen'] ?? []) {
    $z[] = "\n" . \humhub\modules\designwahl\components\Gemeinde::t('WochenblickModule.base', '{rat} und Ausschüsse');
    foreach ($d['sitzungen'] as [$tag, $uhr, $gremium, $top, $url]) {
        $z[] = "- $tag" . ($uhr !== '' ? ", $uhr" : '') . ": $gremium (" . ($top ? Yii::t('WochenblickModule.base', '{n, plural, =1{1 Punkt} other{# Punkte}} auf der Tagesordnung', ['n' => $top]) : Yii::t('WochenblickModule.base', 'Tagesordnung folgt')) . ")\n  $url";
    }
}
if ($d['mb']) {
    $z[] = "\n" . Yii::t('WochenblickModule.base', 'Mitteilungsblatt') . "\n- " . Yii::t('WochenblickModule.base', 'Neue Ausgabe {titel} vom {datum}', ['titel' => $d['mb'][0], 'datum' => $d['mb'][1]]) . "\n  " . $d['mb'][2];
}
if ($d['gutscheine']) {
    $z[] = "\n" . Yii::t('WochenblickModule.base', 'Neue Gutscheine');
    foreach ($d['gutscheine'] as [$titel, $betrieb, $bis, $url]) {
        $z[] = "- $titel · $betrieb (" . Yii::t('WochenblickModule.base', 'bis {datum}', ['datum' => $bis]) . ")\n  $url";
    }
}
$z[] = "\n" . Yii::t('WochenblickModule.base', 'Abbestellen: Konto → Wochenüberblick') . ' ' . Url::to(['/wochenblick/einstellungen'], true);
echo implode("\n", $z);
