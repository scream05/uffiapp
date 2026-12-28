<?php
/** Angaben nach Art. 15 Abs. 1 und 2 DSGVO (data/auskunft.md, nur deutsch wie die Rechtstexte) */

use humhub\modules\designwahl\components\Gemeinde;
use yii\helpers\Markdown;

$text = Gemeinde::vorlage((string)file_get_contents(Yii::getAlias('@designwahl/data/auskunft.md')), 'de');
$text = str_replace('{{datenschutz}}', \yii\helpers\Url::to(['/legal/page/view', 'pageKey' => 'privacy'], true), $text);
?>
<div class="au-erklaerung" lang="de" dir="ltr"><?= Markdown::process($text, 'gfm') ?></div>
