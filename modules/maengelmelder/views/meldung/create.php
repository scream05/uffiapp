<?php
/**
 * @var \humhub\modules\space\models\Space $space
 * @var bool $canPost
 * @var array $data
 * @var string[] $errors
 * @var \humhub\modules\maengelmelder\Module $module
 * @var \humhub\modules\maengelmelder\models\Mangel|null $bearbeiten Meldung, die der Bauhof ändert
 * @var \humhub\modules\maengelmelder\models\MeldeKontakt|null $kontakt Kontaktangaben (nicht beim Bearbeiten)
 * @var string|null $danke Nr. der eben eingegangenen Gastmeldung
 */

use humhub\helpers\Html;
use humhub\modules\file\widgets\FilePreview;
use humhub\modules\file\widgets\UploadButton;
use humhub\modules\file\widgets\UploadProgress;
use humhub\modules\maengelmelder\assets\MapAsset;
use humhub\widgets\form\CaptchaField;
use yii\helpers\Url;

MapAsset::register($this);
$gast = Yii::$app->user->isGuest;
$feld = fn(string $a) => $kontakt && $kontakt->hasErrors($a) ? ' is-invalid' : '';
// Fehler der Meldungsfelder (Schlüssel aus dem Controller) → Feld rot markieren, Hinweis direkt darunter
$feldIds = ['kategorie' => 'maengel-kategorie', 'beschreibung' => 'maengel-beschreibung', 'ort' => 'maengel-adresse', 'fotos' => 'maengel-fotos'];
foreach (['vorname', 'nachname', 'email', 'telefon', 'info_mail', 'info_whatsapp', 'datenschutz', 'captcha'] as $attr) {
    $feldIds['kontakt_' . $attr] = 'kontakt-' . str_replace('_', '-', $attr);
}
$ungueltig = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$hinweis = fn(string $k) => isset($errors[$k])
    ? Html::tag('div', Html::encode($errors[$k]), ['class' => 'invalid-feedback d-block', 'id' => $feldIds[$k] . '-fehler']) : '';
$fehlerAria = fn(string $k) => isset($errors[$k]) ? ['aria-invalid' => 'true', 'aria-describedby' => $feldIds[$k] . '-fehler'] : [];
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= $bearbeiten ? 'Meldung Nr. ' . $bearbeiten->getContentId() . ' bearbeiten' : Yii::t('MaengelmelderModule.base', 'Mangel melden') ?></strong>
        <?php if ($bearbeiten || Yii::$app->request->get('bauhof')): ?>
            <?= Html::a('<i class="fa fa-arrow-left"></i> Zurück zum Bauhof', $bearbeiten
                ? $space->createUrl('/maengelmelder/bauhof/mangel', ['id' => $bearbeiten->getContentId()])
                : $space->createUrl('/maengelmelder/bauhof/index'), ['class' => 'float-end small']) ?>
        <?php endif ?>
    </div>
    <div class="panel-body">
        <?php if ($danke !== null): ?>
            <?php $nr = (int)$danke; $req = Yii::$app->request ?>
            <div class="alert alert-success" role="status">
                <strong><?= $nr ? Yii::t('MaengelmelderModule.base', 'Vielen Dank, deine Meldung Nr. {nr} ist eingegangen.', ['nr' => $nr]) : Yii::t('MaengelmelderModule.base', 'Vielen Dank, deine Meldung ist eingegangen.') ?></strong><br>
                <?php if ($gast): ?>
                    <?= Yii::t('MaengelmelderModule.base', 'Der Bauhof prüft sie und schaltet sie danach auf der Karte frei. Bei Rückfragen meldet er sich über die angegebenen Kontaktdaten.') ?>
                <?php else: ?>
                    <?= Html::a(Yii::t('MaengelmelderModule.base', 'Zur Meldung'), ['/content/perma', 'id' => $nr]) ?>
                <?php endif ?>
            </div>
            <?php if ($nr && $req->get('mail')): ?>
                <div class="alert alert-info" role="status"><i class="fa fa-envelope-o"></i> <?= Yii::t('MaengelmelderModule.base', 'Wir haben dir eine E-Mail geschickt. Bitte bestätige darin deine Adresse – erst dann bekommst du Infos und Rückfragen per E-Mail.') ?></div>
            <?php endif ?>
            <?php if ($nr && $req->get('wa') && $module->buergerWhatsappAktiv()): ?>
                <div class="alert alert-info">
                    <strong><i class="fa fa-whatsapp"></i> <?= Yii::t('MaengelmelderModule.base', 'Noch ein Schritt für WhatsApp-Infos:') ?></strong>
                    <?= Yii::t('MaengelmelderModule.base', 'Tipp auf den Knopf und in WhatsApp auf Senden. Damit bestätigst du, dass die angegebene Nummer deine ist – so bekommt niemand Nachrichten, der sie nicht will. Erst danach schreiben wir dir per WhatsApp.') ?><br>
                    <?php // Die HumHub-App öffnet wa.me-Links in ihrem eigenen Browser; whatsapp:// gibt sie direkt an WhatsApp weiter
                    $inApp = \humhub\helpers\DeviceDetectorHelper::isAppRequest(); ?>
                    <?= Html::a('<i class="fa fa-whatsapp"></i> ' . Yii::t('MaengelmelderModule.base', 'WhatsApp-Infos einschalten'),
                        ($inApp ? 'whatsapp://send?phone=' : 'https://wa.me/') . $module->whatsappNummer
                            . ($inApp ? '&text=' : '?text=') . rawurlencode("START $nr"),
                        ['class' => 'btn btn-success btn-sm', 'style' => 'margin-top:8px', 'data-pjax-prevent' => 1]
                            + ($inApp ? [] : ['target' => '_blank', 'rel' => 'noopener'])) ?>
                    <small class="d-block text-muted" style="margin-top:6px"><?= Yii::t('MaengelmelderModule.base', 'Am Computer: Nachricht „START {nr}“ an {nummer} schicken.', ['nr' => $nr,
                        'nummer' => '+' . Html::encode(preg_replace('/^49(\d{3})(\d+)$/', '49 $1 $2', $module->whatsappNummer))]) ?></small>
                </div>
            <?php endif ?>
        <?php endif ?>
        <?php if (!$canPost && $gast): ?>
            <div class="alert alert-info"><?= Yii::t('MaengelmelderModule.base', 'Um einen Mangel zu melden, melde dich bitte an oder leg ein kostenloses Konto an.') ?>
                <?= Html::a(Yii::t('MaengelmelderModule.base', 'Anmelden'), ['/user/auth/login'], ['class' => 'alert-link', 'data-pjax-prevent' => 1]) ?></div>
        <?php elseif (!$canPost): ?>
            <div class="alert alert-info"><?= Yii::t('MaengelmelderModule.base', 'Um einen Mangel zu melden, tritt bitte zuerst dem Bereich „{bereich}“ bei.', ['bereich' => Html::encode($space->name)]) ?></div>
        <?php else: ?>
            <?php if ($bearbeiten): ?>
            <p class="help-block">Änderungen erscheinen direkt im Beitrag. Neue Fotos werden hinzugefügt; vorhandene bleiben.</p>
            <?php elseif ($gast): ?>
            <p class="help-block"><?= Yii::t('MaengelmelderModule.base', 'Schlagloch, defekte Laterne, wilder Müll? Beschreib den Mangel, markier den Ort auf der Karte und füg gern ein Foto hinzu. Du brauchst dafür kein Konto: Der Bauhof prüft deine Meldung und schaltet sie danach auf der Karte frei. Bitte keine Personen oder Kfz-Kennzeichen erkennbar fotografieren.') ?></p>
            <?php else: ?>
            <p class="help-block"><?= Yii::t('MaengelmelderModule.base', 'Schlagloch, defekte Laterne, wilder Müll? Beschreib den Mangel, markier den Ort auf der Karte und füg gern ein Foto hinzu. Die Meldung erscheint als Beitrag in diesem Bereich. Bitte keine Personen oder Kfz-Kennzeichen erkennbar fotografieren.') ?></p>
            <?php endif ?>
            <?php if ($errors): ?>
                <div class="alert alert-danger maengel-fehler" role="alert">
                    <?php foreach ($errors as $k => $e): ?>
                        <div><?= isset($feldIds[$k]) ? Html::a(Html::encode($e), '#' . $feldIds[$k], ['class' => 'alert-link']) : Html::encode($e) ?></div>
                    <?php endforeach ?>
                </div>
            <?php endif ?>

            <?= Html::beginForm('', 'post', ['id' => 'maengel-form'] + ($gast ? ['enctype' => 'multipart/form-data'] : [])) ?>
            <div class="form-group">
                <label for="maengel-kategorie"><?= Yii::t('MaengelmelderModule.base', 'Kategorie') ?></label>
                <?php // Gespeichert wird der deutsche Wert (Beitragstext, KI-Assistent), angezeigt die Übersetzung ?>
                <?= Html::dropDownList('Meldung[kategorie]', $data['kategorie'], array_combine($module->categories, array_map([$module, 'kategorieLabel'], $module->categories)),
                    ['id' => 'maengel-kategorie', 'class' => 'form-control' . $ungueltig('kategorie'), 'prompt' => Yii::t('MaengelmelderModule.base', 'Bitte wählen …'), 'required' => true] + $fehlerAria('kategorie')) ?>
                <?= $hinweis('kategorie') ?>
            </div>
            <div class="form-group">
                <label for="maengel-beschreibung"><?= Yii::t('MaengelmelderModule.base', 'Was ist kaputt?') ?></label>
                <?= Html::textarea('Meldung[beschreibung]', $data['beschreibung'],
                    ['id' => 'maengel-beschreibung', 'class' => 'form-control' . $ungueltig('beschreibung'), 'rows' => 4, 'minlength' => 5, 'maxlength' => 3000, 'required' => true,
                        'placeholder' => Yii::t('MaengelmelderModule.base', 'z. B. Tiefes Schlagloch am Fahrbahnrand, ca. 30 cm breit')] + $fehlerAria('beschreibung')) ?>
                <?= $hinweis('beschreibung') ?>
            </div>
            <div class="form-group">
                <label for="maengel-adresse"><?= Yii::t('MaengelmelderModule.base', 'Ort') ?></label>
                <p class="help-block" id="maengel-ort-hilfe" style="margin-top:0"><?= Yii::t('MaengelmelderModule.base', 'Adresse eingeben und suchen, in die Karte tippen oder deinen Standort verwenden.') ?></p>
                <div class="maengel-adresse-zeile">
                    <input type="text" id="maengel-adresse" class="form-control<?= $ungueltig('ort') ?>" autocomplete="street-address"
                           aria-describedby="maengel-ort-hilfe maengel-coords<?= isset($errors['ort']) ? ' maengel-adresse-fehler' : '' ?>"<?= isset($errors['ort']) ? ' aria-invalid="true"' : '' ?> placeholder="<?= Html::encode(Yii::t('MaengelmelderModule.base', 'z. B. Hauptstraße 5')) ?>">
                    <button type="button" class="btn btn-light" id="maengel-suchen"><i class="fa fa-search" aria-hidden="true"></i> <?= Yii::t('MaengelmelderModule.base', 'Ort suchen') ?></button>
                </div>
                <?= $hinweis('ort') ?>
                <div id="maengel-map" class="<?= isset($errors['ort']) ? 'maengel-ungueltig' : '' ?>" style="height:380px;border-radius:4px;margin-top:8px" role="region" aria-label="<?= Html::encode(Yii::t('MaengelmelderModule.base', 'Karte zum Markieren des Orts')) ?>"></div>
                <div style="margin-top:6px">
                    <button type="button" class="btn btn-light btn-sm" id="maengel-locate"><i class="fa fa-crosshairs" aria-hidden="true"></i> <?= Yii::t('MaengelmelderModule.base', 'Meinen Standort verwenden') ?></button>
                    <span id="maengel-coords" class="text-muted" style="margin-left:8px" role="status" aria-live="polite"></span>
                </div>
                <div id="maengel-nahe" class="alert alert-warning" style="display:none;margin-top:10px"></div>
                <?= Html::hiddenInput('Meldung[lat]', $data['lat'], ['id' => 'maengel-lat']) ?>
                <?= Html::hiddenInput('Meldung[lng]', $data['lng'], ['id' => 'maengel-lng']) ?>
            </div>
            <?php if ($gast): ?>
            <div class="form-group">
                <label for="maengel-fotos"><?= Yii::t('MaengelmelderModule.base', 'Fotos') ?> <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– freiwillig, höchstens {max}', ['max' => $module->gastFotos]) ?></small></label>
                <input type="file" name="fotos[]" id="maengel-fotos" class="form-control<?= $ungueltig('fotos') ?>" accept="image/*" multiple
                       data-max="<?= $module->gastFotos ?>" data-max-mb="<?= $module->gastFotoMaxMb ?>">
                <small class="text-muted" id="maengel-fotos-hinweis"></small>
                <?= $hinweis('fotos') ?>
            </div>
            <?php else: ?>
            <div class="form-group">
                <?= UploadButton::widget([
                    'id' => 'maengel-upload',
                    'label' => Yii::t('MaengelmelderModule.base', 'Foto hinzufügen'),
                    'tooltip' => false,
                    'cssButtonClass' => 'btn-light',
                    'progress' => '#maengel-progress',
                    'preview' => '#maengel-preview',
                    'dropZone' => '#maengel-form',
                    'max' => 5,
                ]) ?>
                <?= UploadProgress::widget(['id' => 'maengel-progress']) ?>
                <?= FilePreview::widget(['id' => 'maengel-preview', 'edit' => true, 'options' => ['style' => 'margin-top:10px']]) ?>
            </div>
            <?php endif ?>

            <?php if ($kontakt && $gast): ?>
            <fieldset class="maengel-kontakt">
                <legend><?= Yii::t('MaengelmelderModule.base', 'Deine Kontaktdaten') ?> <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– für Rückfragen des Bauhofs') ?></small></legend>
                <p class="help-block"><?= Yii::t('MaengelmelderModule.base', 'Deine Angaben sehen nur die Bauhofleitung und die Administratoren dieser Plattform, nicht die Öffentlichkeit. Sie werden nur für Rückfragen zu dieser Meldung verwendet und {monate} Monate nach ihrer Erledigung gelöscht.', ['monate' => round($module->kontaktAufbewahrungTage / 30)]) ?></p>
                <div class="row">
                    <div class="col-sm-6 form-group">
                        <label for="kontakt-vorname"><?= Yii::t('MaengelmelderModule.base', 'Vorname') ?></label>
                        <?= Html::activeTextInput($kontakt, 'vorname', ['id' => 'kontakt-vorname', 'class' => 'form-control' . $feld('vorname'),
                            'required' => true, 'maxlength' => 60, 'autocomplete' => 'given-name']) ?>
                        <?= $hinweis('kontakt_vorname') ?>
                    </div>
                    <div class="col-sm-6 form-group">
                        <label for="kontakt-nachname"><?= Yii::t('MaengelmelderModule.base', 'Nachname') ?></label>
                        <?= Html::activeTextInput($kontakt, 'nachname', ['id' => 'kontakt-nachname', 'class' => 'form-control' . $feld('nachname'),
                            'required' => true, 'maxlength' => 60, 'autocomplete' => 'family-name']) ?>
                        <?= $hinweis('kontakt_nachname') ?>
                    </div>
                </div>
                <div class="row">
                    <div class="col-sm-6 form-group">
                        <label for="kontakt-email"><?= Yii::t('MaengelmelderModule.base', 'E-Mail') ?></label>
                        <?= Html::activeInput('email', $kontakt, 'email', ['id' => 'kontakt-email', 'class' => 'form-control' . $feld('email'),
                            'maxlength' => 150, 'autocomplete' => 'email']) ?>
                        <?= $hinweis('kontakt_email') ?>
                    </div>
                    <div class="col-sm-6 form-group">
                        <label for="kontakt-telefon"><?= Yii::t('MaengelmelderModule.base', 'Telefon') ?></label>
                        <?= Html::activeInput('tel', $kontakt, 'telefon', ['id' => 'kontakt-telefon', 'class' => 'form-control' . $feld('telefon'),
                            'maxlength' => 30, 'autocomplete' => 'tel']) ?>
                        <?= $hinweis('kontakt_telefon') ?>
                    </div>
                </div>
                <p class="help-block"><?= Yii::t('MaengelmelderModule.base', 'Bitte mindestens E-Mail oder Telefon angeben.') ?></p>
                <?php if ($module->buergerInfoAktiv()): ?>
                <div class="form-group maengel-info">
                    <label><?= Yii::t('MaengelmelderModule.base', 'Über den Bearbeitungsstand informieren') ?> <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– freiwillig, bei jeder Statusänderung') ?></small></label>
                    <div class="form-check">
                        <?= Html::activeCheckbox($kontakt, 'info_mail', ['id' => 'kontakt-info-mail', 'class' => 'form-check-input' . $feld('info_mail'), 'label' => false]) ?>
                        <label class="form-check-label" for="kontakt-info-mail"><?= Yii::t('MaengelmelderModule.base', 'per E-Mail') ?><?= $gast ? '' : ' (' . Html::encode(Yii::$app->user->getIdentity()->email) . ')' ?></label>
                    </div>
                    <?php if ($module->buergerWhatsappAktiv()): ?>
                    <div class="form-check">
                        <?= Html::activeCheckbox($kontakt, 'info_whatsapp', ['id' => 'kontakt-info-whatsapp', 'class' => 'form-check-input' . $feld('info_whatsapp'), 'label' => false]) ?>
                        <label class="form-check-label" for="kontakt-info-whatsapp"><?= Yii::t('MaengelmelderModule.base', 'per WhatsApp an meine Handynummer') ?>
                            <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– danach schickst du uns einmal „START“ per WhatsApp; antworten geht auch, Abbestellen mit STOPP.') ?></small></label>
                    </div>
                    <?php endif ?>
                </div>
                <?php endif ?>

                <div class="maengel-feld-website" aria-hidden="true">
                    <label for="kontakt-website"><?= Yii::t('MaengelmelderModule.base', 'Website (bitte leer lassen)') ?></label>
                    <?= Html::activeTextInput($kontakt, 'website', ['id' => 'kontakt-website', 'tabindex' => -1, 'autocomplete' => 'off']) ?>
                </div>
                <div class="form-check form-group">
                    <?= Html::activeCheckbox($kontakt, 'datenschutz', ['id' => 'kontakt-datenschutz', 'class' => 'form-check-input' . $feld('datenschutz'),
                        'label' => false, 'uncheck' => '0', 'required' => true]) ?>
                    <label class="form-check-label" for="kontakt-datenschutz"><?= Yii::t('MaengelmelderModule.base', 'Ich bin einverstanden, dass meine Angaben zur Bearbeitung dieser Meldung gespeichert werden. Einzelheiten in der {link}.', [
                        'link' => Html::a(Yii::t('MaengelmelderModule.base', 'Datenschutzerklärung'), Url::to(['/legal/page/view', 'pageKey' => 'privacy']), ['target' => '_blank', 'rel' => 'noopener'])]) ?></label>
                    <?= $hinweis('kontakt_datenschutz') ?>
                </div>
                <div class="form-group maengel-captcha<?= isset($errors['kontakt_captcha']) ? ' maengel-ungueltig' : '' ?>">
                    <?= CaptchaField::widget(['model' => $kontakt, 'attribute' => 'captcha']) ?>
                    <?= $hinweis('kontakt_captcha') ?>
                </div>
            </fieldset>
            <?php elseif ($kontakt): ?>
            <?php $ich = Yii::$app->user->getIdentity() ?>
            <fieldset class="maengel-kontakt">
                <legend><?= Yii::t('MaengelmelderModule.base', 'Deine Kontaktdaten') ?> <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– für Rückfragen des Bauhofs') ?></small></legend>
                <p style="margin-bottom:8px"><i class="fa fa-user"></i> <?= Html::encode($ich->displayName) ?>
                    &nbsp; <i class="fa fa-envelope-o"></i> <?= Html::encode($ich->email) ?></p>
                <div class="form-group" style="max-width:360px">
                    <label for="kontakt-telefon"><?= Yii::t('MaengelmelderModule.base', 'Telefon') ?> <?php if ($module->buergerWhatsappAktiv()): ?><small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– freiwillig, für WhatsApp-Infos eine Handynummer') ?></small><?php endif ?></label>
                    <?= Html::activeInput('tel', $kontakt, 'telefon', ['id' => 'kontakt-telefon', 'class' => 'form-control' . $feld('telefon'),
                        'maxlength' => 30, 'autocomplete' => 'tel']) ?>
                        <?= $hinweis('kontakt_telefon') ?>
                    <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', 'Nur für Rückfragen zu dieser Meldung; sieht nur der Bauhof.') ?></small>
                </div>
                <?php if ($module->buergerInfoAktiv()): ?>
                <div class="form-group maengel-info">
                    <label><?= Yii::t('MaengelmelderModule.base', 'Über den Bearbeitungsstand informieren') ?> <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– freiwillig, bei jeder Statusänderung') ?></small></label>
                    <div class="form-check">
                        <?= Html::activeCheckbox($kontakt, 'info_mail', ['id' => 'kontakt-info-mail', 'class' => 'form-check-input' . $feld('info_mail'), 'label' => false]) ?>
                        <label class="form-check-label" for="kontakt-info-mail"><?= Yii::t('MaengelmelderModule.base', 'per E-Mail') ?><?= $gast ? '' : ' (' . Html::encode(Yii::$app->user->getIdentity()->email) . ')' ?></label>
                    </div>
                    <?php if ($module->buergerWhatsappAktiv()): ?>
                    <div class="form-check">
                        <?= Html::activeCheckbox($kontakt, 'info_whatsapp', ['id' => 'kontakt-info-whatsapp', 'class' => 'form-check-input' . $feld('info_whatsapp'), 'label' => false]) ?>
                        <label class="form-check-label" for="kontakt-info-whatsapp"><?= Yii::t('MaengelmelderModule.base', 'per WhatsApp an meine Handynummer (oben)') ?>
                            <small class="text-muted"><?= Yii::t('MaengelmelderModule.base', '– danach schickst du uns einmal „START“ per WhatsApp; antworten geht auch, Abbestellen mit STOPP.') ?></small></label>
                    </div>
                    <?php endif ?>
                </div>
                <?php endif ?>

            </fieldset>
            <?php endif ?>
            <button type="submit" class="btn btn-primary"><?= $bearbeiten ? 'Speichern' : Yii::t('MaengelmelderModule.base', 'Meldung absenden') ?></button>
            <?= Html::endForm() ?>
        <?php endif ?>
    </div>
</div>

<style <?= Html::nonce() ?>>
    .maengel-kontakt { margin: 18px 0 10px; padding-top: 14px; border-top: 1px solid var(--hh-border-color, #e5e5e5); }
    .maengel-kontakt legend { font-size: 1rem; font-weight: 600; margin-bottom: 6px; }
    .maengel-adresse-zeile { display: flex; gap: 8px; }
    .maengel-adresse-zeile .form-control { flex: 1; min-width: 0; }
    /* Fehlerhafte Felder deutlich zeigen: rote Beschriftung, roter Rahmen mit Schein, Karte rot umrandet */
    #maengel-form .form-group:has(.is-invalid) > label,
    #maengel-form .form-check:has(.is-invalid) .form-check-label { color: var(--bs-danger, #dc3545); font-weight: 600; }
    #maengel-form .form-control.is-invalid { border-color: var(--bs-danger, #dc3545) !important; border-width: 2px; box-shadow: 0 0 0 .2rem rgba(220, 53, 69, .2); }
    #maengel-form .form-control.is-invalid:focus { border-color: var(--bs-danger, #dc3545) !important; outline: none; box-shadow: 0 0 0 .25rem rgba(220, 53, 69, .35) !important; }
    #maengel-form .invalid-feedback { font-weight: 600; font-size: .9rem; }
    .maengel-captcha.maengel-ungueltig { outline: 2px solid var(--bs-danger, #dc3545); outline-offset: 4px; border-radius: 4px; }
    #maengel-map.maengel-ungueltig { outline: 2px solid var(--bs-danger, #dc3545); outline-offset: 2px; }
    .maengel-fehler .alert-link { text-decoration: underline; }
    .maengel-feld-website { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
</style>
<?= $this->render('_tiles') ?>
<?php if ($canPost): ?>
<script <?= Html::nonce() ?>>
maengelReady(function () {
    var el = document.getElementById('maengel-map');
    if (!el || el._leaflet_id) return;
    var lat = document.getElementById('maengel-lat'), lng = document.getElementById('maengel-lng');
    var coords = document.getElementById('maengel-coords');
    var bounds = L.latLngBounds([<?= $module->bounds['south'] ?>, <?= $module->bounds['west'] ?>], [<?= $module->bounds['north'] ?>, <?= $module->bounds['east'] ?>]);
    var map = L.map(el, {maxBounds: bounds.pad(0.2)}).setView([<?= $module->centerLat ?>, <?= $module->centerLng ?>], 15);
    maengelTiles(map);
    // Nur im Stadtgebiet (Gemeindegrenze aus OpenStreetMap): außerhalb grau, Grenze gestrichelt, Punkte dort abgelehnt
    var gebiet = <?= json_encode($module->getStadtgebiet()) ?>;
    function imGebiet(ll) {
        var innen = false;
        for (var i = 0, j = gebiet.length - 1; i < gebiet.length; j = i++) {
            var a = gebiet[i], b = gebiet[j];
            if ((a[0] > ll.lat) !== (b[0] > ll.lat) && ll.lng < (b[1] - a[1]) * (ll.lat - a[0]) / (b[0] - a[0]) + a[1]) innen = !innen;
        }
        return innen;
    }
    L.polygon([[[-85, -180], [-85, 180], [85, 180], [85, -180]], gebiet],
        {interactive: false, stroke: false, fillColor: '#555', fillOpacity: 0.3}).addTo(map);
    L.polyline(gebiet, {interactive: false, color: '#c00', weight: 2, dashArray: '6 6', opacity: 0.8}).addTo(map);
    var marker = null;
    // Schon gemeldet? Offene Meldungen in der Nähe anzeigen, damit man sich anschließen kann statt doppelt zu melden
    var nahe = document.getElementById('maengel-nahe'), naheLayer = L.layerGroup().addTo(map), naheTimer = null;
    var naheUrl = <?= json_encode($space->createUrl('/maengelmelder/meldung/nahe')) ?>;
    var bearbeiten = <?= $bearbeiten ? 'true' : 'false' ?>, gast = <?= $gast ? 'true' : 'false' ?>;
    var fotos = document.getElementById('maengel-fotos');
    // Übersetzte Texte (Platzhalter {name} ersetzt fmt)
    var t = <?= json_encode([
        'fotosMax' => Yii::t('MaengelmelderModule.base', 'Bitte höchstens {max} Fotos auswählen.'),
        'fotoGross' => Yii::t('MaengelmelderModule.base', 'Ein Foto ist größer als {mb} MB.'),
        'verkleinern' => Yii::t('MaengelmelderModule.base', 'Fotos werden verkleinert …'),
        'naheTitel' => Yii::t('MaengelmelderModule.base', 'In der Nähe wurde schon etwas gemeldet.'),
        'naheText' => Yii::t('MaengelmelderModule.base', 'Ist es derselbe Mangel? Dann schließ dich bitte an, statt ihn noch einmal zu melden.'),
        'entfernt' => Yii::t('MaengelmelderModule.base', 'ca. {m} m entfernt'),
        'gemeldet' => Yii::t('MaengelmelderModule.base', 'gemeldet {datum}'),
        'weitere' => Yii::t('MaengelmelderModule.base', '{n} weitere betroffen'),
        'ansehen' => Yii::t('MaengelmelderModule.base', 'Ansehen'),
        'naheGast' => Yii::t('MaengelmelderModule.base', 'Ist es derselbe Mangel? Dann ist keine neue Meldung nötig.'),
        'eigene' => Yii::t('MaengelmelderModule.base', '(deine eigene Meldung)'),
        'angeschlossen' => Yii::t('MaengelmelderModule.base', 'Du hast dich bereits angeschlossen'),
        'auch' => Yii::t('MaengelmelderModule.base', 'Betrifft mich auch'),
        'ausserhalb' => \humhub\modules\designwahl\components\Gemeinde::t('MaengelmelderModule.base', 'Dieser Ort liegt außerhalb von {ort}.'),
        'markiert' => Yii::t('MaengelmelderModule.base', 'Markiert: {koordinaten}'),
        'zuKurz' => Yii::t('MaengelmelderModule.base', 'Bitte mindestens 3 Zeichen der Adresse eingeben.'),
        'sucht' => Yii::t('MaengelmelderModule.base', 'Adresse wird gesucht …'),
        'gesetzt' => Yii::t('MaengelmelderModule.base', 'Ort gesetzt: {ort}. Bei Bedarf in der Karte verschieben.'),
        'sucheFehler' => Yii::t('MaengelmelderModule.base', 'Die Suche hat nicht geklappt. Bitte noch einmal versuchen oder in die Karte tippen.'),
        'https' => Yii::t('MaengelmelderModule.base', 'Die Ortung geht nur über eine sichere Verbindung (https).'),
        'verweigert' => Yii::t('MaengelmelderModule.base', 'Der Standortzugriff ist nicht erlaubt. Bitte in den Einstellungen des Browsers bzw. der App und des Handys (Ortungsdienste) erlauben – oder den Ort in der Karte antippen.'),
        'zeit' => Yii::t('MaengelmelderModule.base', 'Der Standort konnte nicht rechtzeitig ermittelt werden. Bitte noch einmal versuchen oder in die Karte tippen.'),
        'nichtVerfuegbar' => Yii::t('MaengelmelderModule.base', 'Standort nicht verfügbar (Ortungsdienste aus?) – bitte in die Karte tippen.'),
        'standortAusserhalb' => \humhub\modules\designwahl\components\Gemeinde::t('MaengelmelderModule.base', 'Dein Standort liegt außerhalb von {ort}. Bitte den Ort des Mangels in der Karte antippen.'),
        'keinGps' => Yii::t('MaengelmelderModule.base', 'Standort wird von diesem Browser nicht unterstützt – bitte in die Karte tippen.'),
        'ermittelt' => Yii::t('MaengelmelderModule.base', 'Standort wird ermittelt …'),
        'ermitteltUngenau' => Yii::t('MaengelmelderModule.base', 'Standort wird ermittelt (ungenauer) …'),
        'ortFehlt' => Yii::t('MaengelmelderModule.base', 'Bitte zuerst den Ort angeben: Adresse suchen, in die Karte tippen oder Standort verwenden.'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    function fmt(s, p) { return s.replace(/\{(\w+)\}/g, function (a, k) { return p[k] !== undefined ? p[k] : a; }); }
    if (fotos) {
        fotos.addEventListener('change', function () {
            var max = +fotos.dataset.max, maxMb = +fotos.dataset.maxMb, zuGross = [].some.call(fotos.files, function (f) { return f.size > maxMb * 1048576; });
            var text = fotos.files.length > max ? fmt(t.fotosMax, {max: max}) : (zuGross ? fmt(t.fotoGross, {mb: maxMb}) : '');
            document.getElementById('maengel-fotos-hinweis').textContent = text;
            fotos.setCustomValidity(text);
            if (!text) verkleinern();
        });
    }
    // Handyfotos vor dem Senden auf höchstens 2000 px (JPEG) verkleinern: statt mehrerer MB je Foto nur einige hundert KB,
    // das Absenden geht über das Mobilnetz viel schneller. Der Server bearbeitet die Bilder trotzdem (GastFotos).
    function verkleinern() {
        if (!window.DataTransfer || !window.createImageBitmap || !HTMLCanvasElement.prototype.toBlob) return;
        var hinweis = document.getElementById('maengel-fotos-hinweis'), knopf = document.querySelector('#maengel-form [type=submit]');
        var liste = [].slice.call(fotos.files);
        if (!liste.some(function (f) { return /^image\/(jpeg|png|webp|heic|heif)$/.test(f.type) && f.size > 600 * 1024; })) return;
        hinweis.textContent = t.verkleinern;
        if (knopf) knopf.disabled = true;
        Promise.all(liste.map(function (f) {
            if (!/^image\/(jpeg|png|webp|heic|heif)$/.test(f.type) || f.size <= 600 * 1024) return Promise.resolve(f);
            return createImageBitmap(f, {imageOrientation: 'from-image'}).then(function (bild) {
                var faktor = Math.min(1, 2000 / Math.max(bild.width, bild.height));
                var c = document.createElement('canvas');
                c.width = Math.round(bild.width * faktor); c.height = Math.round(bild.height * faktor);
                c.getContext('2d').drawImage(bild, 0, 0, c.width, c.height);
                return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', 0.85); });
            }).then(function (blob) {
                return blob && blob.size < f.size ? new File([blob], f.name.replace(/\.\w+$/, '') + '.jpg', {type: 'image/jpeg'}) : f;
            }, function () { return f; }); // nicht lesbar (z. B. HEIC in manchen Browsern): Original senden
        })).then(function (neu) {
            var dt = new DataTransfer();
            neu.forEach(function (f) { dt.items.add(f); });
            fotos.files = dt.files;
            hinweis.textContent = '';
        }).finally(function () { if (knopf) knopf.disabled = false; });
    }
    var csrfParam = document.querySelector('meta[name=csrf-param]').content, csrfToken = document.querySelector('meta[name=csrf-token]').content;
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    // Standort und Adresse nur im Anfragekörper senden, nie in der Webadresse
    function sende(url, werte) {
        var d = new FormData();
        d.append(csrfParam, csrfToken);
        Object.keys(werte).forEach(function (k) { d.append(k, werte[k]); });
        return fetch(url, {method: 'POST', body: d, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
    }
    function loadNahe(ll) {
        if (bearbeiten) return; // beim Bearbeiten keine „Schon gemeldet?“-Hinweise
        clearTimeout(naheTimer);
        naheTimer = setTimeout(function () {
            sende(naheUrl, {lat: ll.lat.toFixed(6), lng: ll.lng.toFixed(6)})
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(showNahe, function () { showNahe([]); });
        }, 250);
    }
    function showNahe(list) {
        naheLayer.clearLayers();
        if (!list.length) { nahe.style.display = 'none'; nahe.innerHTML = ''; return; }
        var html = '<strong><i class="fa fa-info-circle"></i> ' + esc(t.naheTitel) + '</strong> '
            + esc(t.naheText)
            + '<ul class="list-unstyled" style="margin:8px 0 0">';
        list.forEach(function (m) {
            L.circleMarker([m.lat, m.lng], {radius: 8, color: '#fff', weight: 2, fillColor: m.farbe, fillOpacity: 0.9})
                .bindPopup('<strong>' + esc(m.titel) + '</strong><br>' + esc(m.auszug)).addTo(naheLayer);
            html += '<li style="padding:6px 0;border-top:1px solid rgba(0,0,0,.08)">'
                + '<strong>' + esc(m.titel) + '</strong> <small class="text-muted">· ' + esc(fmt(t.entfernt, {m: m.entfernung})) + ' · '
                + esc(m.statusLabel) + ' · ' + esc(fmt(t.gemeldet, {datum: m.datum}))
                + (m.auch ? ' · ' + esc(fmt(t.weitere, {n: m.auch})) : '') + '</small><br>'
                + '<span>' + esc(m.auszug) + '</span><br>'
                + (m.url ? '<a href="' + esc(m.url) + '" target="_blank" rel="noopener">' + esc(t.ansehen) + '</a>' : '');
            if (gast) {
                html += ' <small class="text-muted">' + esc(t.naheGast) + '</small>';
            } else if (m.eigene) {
                html += ' <small class="text-muted">' + esc(t.eigene) + '</small>';
            } else if (m.auchMeins) {
                html += ' <small class="text-muted"><i class="fa fa-check"></i> ' + esc(t.angeschlossen) + '</small>';
            } else {
                html += ' <button type="button" class="btn btn-primary btn-sm" style="margin-left:8px" data-auch-url="'
                    + esc(m.auchUrl) + '">' + esc(t.auch) + '</button>';
            }
            html += '</li>';
        });
        nahe.innerHTML = html + '</ul>';
        nahe.style.display = '';
    }
    // Eigenes Formular außerhalb des Meldeformulars absenden (Formulare dürfen nicht verschachtelt sein)
    nahe.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-auch-url]');
        if (!btn) return;
        var f = document.createElement('form');
        f.method = 'post';
        f.action = btn.getAttribute('data-auch-url');
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = csrfParam; i.value = csrfToken;
        f.appendChild(i);
        document.body.appendChild(f);
        f.submit();
    });
    function setPoint(ll, pan) {
        if (!imGebiet(ll)) {
            coords.textContent = t.ausserhalb;
            if (marker) { map.removeLayer(marker); marker = null; lat.value = ''; lng.value = ''; }
            return;
        }
        if (!marker) {
            marker = L.marker(ll, {draggable: true}).addTo(map);
            marker.on('dragend', function () { setPoint(marker.getLatLng(), false); });
        } else {
            marker.setLatLng(ll);
        }
        lat.value = ll.lat.toFixed(6);
        lng.value = ll.lng.toFixed(6);
        fehlerWeg(document.getElementById('maengel-adresse'));
        coords.textContent = fmt(t.markiert, {koordinaten: lat.value + ', ' + lng.value});
        loadNahe(ll);
        if (pan) map.setView(ll, Math.max(map.getZoom(), 17));
    }
    map.on('click', function (e) { setPoint(e.latlng, false); });
    // Ort per Adresse (ohne Karte bedienbar)
    var adresse = document.getElementById('maengel-adresse'), suchen = document.getElementById('maengel-suchen');
    var sucheUrl = <?= json_encode($space->createUrl('/maengelmelder/meldung/suche')) ?>;
    function adresseSuchen() {
        var q = adresse.value.trim();
        if (q.length < 3) { coords.textContent = t.zuKurz; adresse.focus(); return; }
        coords.textContent = t.sucht;
        suchen.disabled = true;
        sende(sucheUrl, {q: q})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                suchen.disabled = false;
                if (d.fehler) { coords.textContent = d.fehler; return; }
                setPoint(L.latLng(d.lat, d.lng), true);
                coords.textContent = fmt(t.gesetzt, {ort: d.name.split(',').slice(0, 3).join(',')});
            }, function () { suchen.disabled = false; coords.textContent = t.sucheFehler; });
    }
    suchen.addEventListener('click', adresseSuchen);
    adresse.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); adresseSuchen(); } });
    if (lat.value && lng.value) setPoint(L.latLng(+lat.value, +lng.value), true);
    // Standort: erst genau (GPS), bei Zeitüberschreitung noch einmal ungenauer (WLAN/Funkzelle), Fehler verständlich melden
    var locateBtn = document.getElementById('maengel-locate');
    function locateFehler(err) {
        locateBtn.disabled = false;
        if (!window.isSecureContext) {
            coords.textContent = t.https;
        } else if (err && err.code === 1) {
            coords.textContent = t.verweigert;
        } else if (err && err.code === 3) {
            coords.textContent = t.zeit;
        } else {
            coords.textContent = t.nichtVerfuegbar;
        }
    }
    function locateTreffer(p) {
        locateBtn.disabled = false;
        var ll = L.latLng(p.coords.latitude, p.coords.longitude);
        if (!imGebiet(ll)) {
            coords.textContent = t.standortAusserhalb;
            return;
        }
        setPoint(ll, true);
    }
    locateBtn.addEventListener('click', function () {
        if (!navigator.geolocation) { coords.textContent = t.keinGps; return; }
        coords.textContent = t.ermittelt;
        locateBtn.disabled = true;
        navigator.geolocation.getCurrentPosition(locateTreffer, function (err) {
            if (err && (err.code === 3 || err.code === 2)) {
                coords.textContent = t.ermitteltUngenau;
                navigator.geolocation.getCurrentPosition(locateTreffer, locateFehler,
                    {enableHighAccuracy: false, timeout: 15000, maximumAge: 120000});
            } else {
                locateFehler(err);
            }
        }, {enableHighAccuracy: true, timeout: 12000, maximumAge: 30000});
    });
    document.getElementById('maengel-form').addEventListener('submit', function (e) {
        if (!lat.value) { e.preventDefault(); coords.textContent = t.ortFehlt; adresse.focus(); return; }
        // Doppelt tippen (Foto-Upload dauert) legte sonst zwei Meldungen an; nach „Zurück“ wieder freigeben
        var knopf = this.querySelector('button[type=submit]');
        if (this.dataset.gesendet) { e.preventDefault(); return; }
        this.dataset.gesendet = '1';
        setTimeout(function () { knopf.disabled = true; }, 0);
    });
    window.addEventListener('pageshow', function () {
        var f = document.getElementById('maengel-form');
        if (f) { delete f.dataset.gesendet; f.querySelector('button[type=submit]').disabled = false; }
    });
});
// Nach einer abgelehnten Meldung direkt zum ersten fehlerhaften Feld führen; Markierung verschwindet beim Korrigieren
function fehlerWeg(feld) {
    if (!feld || !feld.classList.contains('is-invalid')) return;
    feld.classList.remove('is-invalid');
    feld.removeAttribute('aria-invalid');
    var hinweis = document.getElementById(feld.id + '-fehler');
    if (hinweis) hinweis.remove();
    if (feld.id === 'maengel-adresse') document.getElementById('maengel-map').classList.remove('maengel-ungueltig');
    if (feld.id === 'kontakt-captcha') feld.closest('.maengel-captcha').classList.remove('maengel-ungueltig');
}
<?php if (Yii::$app->request->isPost): ?>
// Diese Seite ist die Antwort auf ein abgelehntes Absenden. Ohne das hier landet „Zurück“ nach der erfolgreichen
// Meldung hier und der Browser meldet „Seite abgelaufen / Formular erneut senden?“ – so lädt er das Formular neu.
if (window.history.replaceState) window.history.replaceState(null, '', window.location.href);
<?php endif ?>
(function () {
    var form = document.getElementById('maengel-form');
    if (!form) return;
    ['input', 'change'].forEach(function (ev) {
        form.addEventListener(ev, function (e) {
            if (e.target.id === 'maengel-adresse') return;
            // Vom Browser geprüfte Felder bleiben rot, bis sie wirklich passen (z. B. mindestens 5 Zeichen)
            if (e.target.dataset.browserFehler && e.target.checkValidity && !e.target.checkValidity()) return;
            fehlerWeg(e.target);
        });
    });
    // Prüfung des Browsers (Pflichtfeld, Mindestlänge, E-Mail-Format) vor dem Absenden: Feld genauso rot markieren
    // wie bei einer Ablehnung durch den Server, Hinweis darunter (statt nur der kurzen Sprechblase des Browsers)
    var eigeneTexte = <?= json_encode([
        'maengel-kategorie' => Yii::t('MaengelmelderModule.base', 'Bitte eine Kategorie wählen.'),
        'maengel-beschreibung' => Yii::t('MaengelmelderModule.base', 'Bitte kurz beschreiben, was kaputt ist.'),
    ], JSON_UNESCAPED_UNICODE) ?>;
    form.addEventListener('invalid', function (e) {
        var feld = e.target;
        if (!feld.id || feld.type === 'hidden') return;
        feld.dataset.browserFehler = '1';
        feld.classList.add('is-invalid');
        feld.setAttribute('aria-invalid', 'true');
        var hinweis = document.getElementById(feld.id + '-fehler');
        if (!hinweis) {
            hinweis = document.createElement('div');
            hinweis.id = feld.id + '-fehler';
            hinweis.className = 'invalid-feedback d-block';
            var nach = feld.closest('.form-check') || feld;
            nach.after(hinweis);
            feld.setAttribute('aria-describedby', ((feld.getAttribute('aria-describedby') || '') + ' ' + hinweis.id).trim());
        }
        hinweis.textContent = eigeneTexte[feld.id] || feld.validationMessage;
    }, true);
    function hinfuehren(feld) {
        feld.scrollIntoView({block: 'center', behavior: 'smooth'});
        // Captcha ist ein eigenes Element: das Kästchen darin fokussieren
        var ziel = feld.tagName === 'ALTCHA-WIDGET' ? (feld.querySelector('input') || feld) : feld;
        try { ziel.focus({preventScroll: true}); } catch (e) { ziel.focus(); }
    }
    var captcha = document.getElementById('kontakt-captcha');
    if (captcha) captcha.addEventListener('verified', function () { fehlerWeg(captcha); });
    var erstes = form.querySelector('.is-invalid, .maengel-captcha.maengel-ungueltig');
    if (erstes && erstes.classList.contains('maengel-captcha')) erstes = erstes.querySelector('altcha-widget') || erstes;
    if (erstes) hinfuehren(erstes);
    // Links im roten Kasten: sanft zum Feld scrollen und hineinsetzen
    document.querySelectorAll('.maengel-fehler a[href^="#"]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            var feld = document.getElementById(a.getAttribute('href').slice(1));
            if (feld) { e.preventDefault(); hinfuehren(feld); }
        });
    });
})();
</script>
<?php endif ?>
