<?php
/**
 * @var array|null $bereiche Daten nach Eingabe des Passworts, sonst null
 * @var string|null $fehler
 * @var bool $mitPasswort
 */

use humhub\helpers\Html;
use humhub\modules\designwahl\components\Gemeinde;

$t = fn($s, $p = []) => Yii::t('DesignwahlModule.base', $s, $p);
$mail = Gemeinde::plattform('mail');
$rtl = str_starts_with(Yii::$app->language, 'ar') ? ' dir="rtl"' : '';
?>
<div class="panel-heading"><strong><?= $t('Meine Daten') ?></strong></div>
<div class="panel-body" id="dn-auskunft"<?= $rtl ?>>
    <p><?= $t('Hier siehst du, was die App über dich gespeichert hat (Auskunft nach Art. 15 DSGVO). Du kannst alles anzeigen oder als Archiv herunterladen.') ?></p>
    <p class="help-block"><?= $t('Das Archiv enthält eine lesbare Übersicht, dieselben Daten maschinenlesbar und deine hochgeladenen Dateien. Es ist nicht verschlüsselt: Speichere es nur auf einem eigenen Gerät.') ?></p>

    <?= Html::beginForm(['/designwahl/auskunft/index'], 'post', ['data-pjax-prevent' => 1]) ?>
        <?php if ($mitPasswort): ?>
            <div class="mb-3">
                <label class="control-label" for="dn-auskunft-passwort"><?= $t('Dein Passwort') ?></label>
                <input type="password" class="form-control<?= $fehler ? ' is-invalid' : '' ?>" name="passwort" id="dn-auskunft-passwort" required
                       autocomplete="current-password" style="max-width:360px"<?= $fehler ? ' aria-invalid="true" aria-describedby="dn-auskunft-fehler"' : '' ?>>
                <?php if ($fehler): ?><div class="invalid-feedback d-block" id="dn-auskunft-fehler" role="alert"><?= Html::encode($fehler) ?></div><?php endif ?>
            </div>
        <?php endif ?>
        <div class="au-knoepfe">
            <button type="submit" name="anzeigen" value="1" class="btn btn-primary"><?= $t('Daten anzeigen') ?></button>
            <button type="submit" name="zip" value="1" class="btn btn-light"><?= $t('Archiv herunterladen (ZIP)') ?></button>
        </div>
    <?= Html::endForm() ?>

    <?php if ($bereiche !== null): ?>
        <h2 class="au-titel" id="au-daten" tabindex="-1"><?= $t('Zu dir gespeichert') ?></h2>
        <?= $this->render('_bereiche', ['bereiche' => $bereiche, 'offen' => false]) ?>
    <?php endif ?>

    <h2 class="au-titel"><?= $t('Wozu, wie lange und deine Rechte') ?></h2>
    <?php if (!str_starts_with(Yii::$app->language, 'de')): ?>
        <p class="help-block"><?= $t('Diesen rechtlichen Teil gibt es nur auf Deutsch.') ?></p>
    <?php endif ?>
    <?= $this->render('_erklaerung') ?>
    <p><?= $t('Fehlt dir etwas oder hast du Fragen? Schreib uns: {mail}', ['mail' => Html::a(Html::encode($mail), 'mailto:' . $mail)]) ?></p>
</div>
<style <?= Html::nonce() ?>>
<?= $this->render('_stil') ?>
    .au-knoepfe { display: flex; flex-wrap: wrap; gap: 8px; }
    .au-titel { font-size: 1.2em; margin: 28px 0 10px; }
</style>
<?php if ($bereiche !== null) {
    $this->registerJs("var d = document.getElementById('au-daten'); if (d) { d.focus({preventScroll: true}); d.scrollIntoView(); }");
} ?>
