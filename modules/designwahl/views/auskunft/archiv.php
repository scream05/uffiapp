<?php
/** Eigenständige Datei auskunft.html im Archiv
 * @var array $bereiche */

use yii\helpers\Html;

$t = fn($s, $p = []) => Yii::t('DesignwahlModule.base', $s, $p);
$user = Yii::$app->user->getIdentity();
$titel = $t('Meine Daten') . ' – ' . Yii::$app->name;
?>
<!DOCTYPE html>
<html lang="<?= Html::encode(Yii::$app->language) ?>"<?= str_starts_with(Yii::$app->language, 'ar') ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= Html::encode($titel) ?></title>
<style>
    body { font: 16px/1.5 system-ui, sans-serif; color: #222; max-width: 1000px; margin: 0 auto; padding: 20px 16px; }
    h1 { font-size: 1.6em; } h2 { font-size: 1.25em; margin-top: 32px; }
<?= $this->render('_stil') ?>
</style>
</head>
<body>
<h1><?= Html::encode($titel) ?></h1>
<p><?= Html::encode($t('Auskunft nach Art. 15 DSGVO für {name}, erstellt am {datum}', ['name' => $user->displayName, 'datum' => date('d.m.Y, H:i')])) ?></p>
<h2><?= $t('Zu dir gespeichert') ?></h2>
<?= $this->render('_bereiche', ['bereiche' => $bereiche, 'offen' => true]) ?>
<h2><?= $t('Wozu, wie lange und deine Rechte') ?></h2>
<?= $this->render('_erklaerung') ?>
</body>
</html>
