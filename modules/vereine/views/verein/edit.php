<?php
/**
 * @var \humhub\modules\vereine\models\Verein $verein
 * @var bool $isNew
 * @var string $nachricht
 * @var \humhub\modules\vereine\Module $module
 */

use humhub\helpers\Html;
use humhub\modules\content\widgets\richtext\RichTextField;
use humhub\modules\file\widgets\FilePreview;
use humhub\modules\file\widgets\UploadButton;
use humhub\modules\file\widgets\UploadProgress;
use humhub\modules\vereine\models\Verein;
use humhub\modules\vereine\Module;
use humhub\widgets\form\ActiveForm;

$space = $this->context->contentContainer;
$logo = $isNew ? null : $verein->getLogo();
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= $isNew ? Yii::t('VereineModule.base', 'Verein vorschlagen') : Yii::t('VereineModule.base', 'Vereinsseite bearbeiten') ?></strong></div>
    <div class="panel-body">
        <?php if ($isNew && !Module::canManageAll()): ?>
            <p class="help-block"><?= Yii::t('VereineModule.base', 'Dein Vorschlag wird kurz geprüft. Danach erscheint der Verein im Verzeichnis und du kannst Seite und Termine pflegen.') ?></p>
        <?php endif ?>
        <p class="help-block"><?= Yii::t('VereineModule.base', 'Bitte nur Angaben, die öffentlich sein dürfen: allgemeine Kontaktdaten des Vereins (z. B. info@…), keine privaten Adressen oder Telefonnummern ohne Einverständnis der Person.') ?></p>

        <?php $form = ActiveForm::begin(['id' => 'verein-form']) ?>
        <?= $form->field($verein, 'name')->textInput(['maxlength' => 150, 'readonly' => !$isNew && !Module::canManageAll()]) ?>
        <div class="row">
            <div class="col-sm-6"><?= $form->field($verein, 'kategorie')->dropDownList(array_combine($module->categories, array_map([$module, 'kategorieLabel'], $module->categories)), ['prompt' => Yii::t('VereineModule.base', 'Bitte wählen …')]) ?></div>
            <div class="col-sm-6"><?= $form->field($verein, 'ortsteil')->dropDownList(array_combine($module->ortsteile, array_map([$module, 'ortLabel'], $module->ortsteile))) ?></div>
        </div>
        <?= $form->field($verein, 'beschreibung')->widget(RichTextField::class, [
            'placeholder' => Yii::t('VereineModule.base', 'Wer sind wir, was machen wir, wann trifft man uns, wie kann man mitmachen?'),
            // Bilder im Text erlaubt (Büroklammer bzw. Einfügen), beim Speichern an den Verein gehängt (Verein::afterSave)
            'exclude' => $isNew ? ['mention', 'oembed', 'upload'] : ['mention', 'oembed'],
            'pluginOptions' => ['maxHeight' => '400px'],
        ]) ?>
        <?php if (!$isNew): ?><p class="help-block" style="margin-top:-8px"><?= Yii::t('VereineModule.base', 'Bilder kannst du direkt in den Text einfügen. Nur eigene Fotos oder Fotos mit Erlaubnis; bei Personen bitte deren Einverständnis.') ?></p><?php endif ?>
        <?= $form->field($verein, 'treffpunkt')->textInput(['placeholder' => \humhub\modules\designwahl\components\Gemeinde::t('VereineModule.base', 'z. B. Sportheim, Am Sportplatz 1, {plz} {ort_de}')]) ?>
        <div class="row">
            <div class="col-sm-4"><?= $form->field($verein, 'website')->textInput(['placeholder' => 'https://…']) ?></div>
            <div class="col-sm-4"><?= $form->field($verein, 'email')->textInput(['type' => 'email', 'placeholder' => 'info@…']) ?></div>
            <div class="col-sm-4"><?= $form->field($verein, 'telefon')->textInput(['type' => 'tel']) ?></div>
        </div>

        <?php
        $apRows = array_values($verein->apRows) ?: [['funktion' => '', 'name' => '', 'email' => '', 'telefon' => '']];
        $socialRows = array_values($verein->socialRows);
        // Eine Zeile je Ansprechpartner bzw. Link; weitere per Knopf (Vorlage im <template>), Entfernen per ×
        $apZeile = fn($i, array $row) => '<div class="verein-zeile verein-ap-zeile">'
            . '<div class="verein-zeile-felder">'
            . Html::textInput("Verein[apRows][$i][funktion]", $row['funktion'] ?? '', ['class' => 'form-control', 'placeholder' => Yii::t('VereineModule.base', 'Funktion, z. B. Jugendleiter'), 'aria-label' => Yii::t('VereineModule.base', 'Funktion')])
            . Html::textInput("Verein[apRows][$i][name]", $row['name'] ?? '', ['class' => 'form-control', 'placeholder' => Yii::t('VereineModule.base', 'Name'), 'aria-label' => Yii::t('VereineModule.base', 'Name')])
            . Html::textInput("Verein[apRows][$i][email]", $row['email'] ?? '', ['class' => 'form-control', 'type' => 'email', 'placeholder' => Yii::t('VereineModule.base', 'E-Mail (optional)'), 'aria-label' => Yii::t('VereineModule.base', 'E-Mail')])
            . Html::textInput("Verein[apRows][$i][telefon]", $row['telefon'] ?? '', ['class' => 'form-control', 'type' => 'tel', 'placeholder' => Yii::t('VereineModule.base', 'Telefon (optional)'), 'aria-label' => Yii::t('VereineModule.base', 'Telefon')])
            . '</div>'
            . Html::button('<i class="fa fa-times"></i>', ['class' => 'btn btn-light verein-zeile-weg', 'title' => Yii::t('VereineModule.base', 'Ansprechpartner entfernen'), 'aria-label' => Yii::t('VereineModule.base', 'Ansprechpartner entfernen')])
            . '</div>';
        $linkZeile = fn($i, array $row) => '<div class="verein-zeile verein-link-zeile">'
            . '<div class="verein-zeile-felder">'
            . Html::textInput("Verein[socialRows][$i][typ]", $row['typ'] ?? '', ['class' => 'form-control', 'placeholder' => Yii::t('VereineModule.base', 'z. B. Instagram'), 'aria-label' => Yii::t('VereineModule.base', 'Art')])
            . Html::textInput("Verein[socialRows][$i][url]", $row['url'] ?? '', ['class' => 'form-control', 'placeholder' => 'https://…', 'aria-label' => Yii::t('VereineModule.base', 'Adresse')])
            . '</div>'
            . Html::button('<i class="fa fa-times"></i>', ['class' => 'btn btn-light verein-zeile-weg', 'title' => Yii::t('VereineModule.base', 'Link entfernen'), 'aria-label' => Yii::t('VereineModule.base', 'Link entfernen')])
            . '</div>';
        ?>
        <style <?= Html::nonce() ?>>
            .verein-zeile { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 8px; }
            .verein-zeile-felder { flex: 1; display: grid; gap: 6px; }
            .verein-ap-zeile .verein-zeile-felder { grid-template-columns: repeat(4, minmax(0, 1fr)); }
            .verein-link-zeile .verein-zeile-felder { grid-template-columns: minmax(0, 1fr) minmax(0, 3fr); }
            @media (max-width: 767px) {
                .verein-zeile { padding-bottom: 8px; border-bottom: 1px solid var(--bs-border-color, #ddd); }
                .verein-ap-zeile .verein-zeile-felder { grid-template-columns: 1fr 1fr; }
                .verein-link-zeile .verein-zeile-felder { grid-template-columns: 1fr; }
            }
        </style>
        <div class="form-group verein-liste" data-max="<?= Verein::MAX_ANSPRECHPARTNER ?>">
            <label><?= Yii::t('VereineModule.base', 'Ansprechpartner') ?></label>
            <p class="help-block" style="margin-top:0"><?= Yii::t('VereineModule.base', 'Nur Personen, die damit einverstanden sind, auf der Vereinsseite genannt zu werden.') ?></p>
            <?= Html::hiddenInput('Verein[apRows][_]', '') /* damit auch „alle entfernt“ ankommt */ ?>
            <div class="verein-zeilen" data-next="<?= count($apRows) ?>">
                <?php foreach ($apRows as $i => $row): ?><?= $apZeile($i, $row) ?><?php endforeach ?>
            </div>
            <template><?= $apZeile('__i__', []) ?></template>
            <?= Html::button('<i class="fa fa-plus"></i> ' . Yii::t('VereineModule.base', 'Ansprechpartner hinzufügen'), ['class' => 'btn btn-light btn-sm verein-zeile-dazu']) ?>
            <?= Html::error($verein, 'apRows', ['class' => 'text-danger']) ?>
        </div>

        <div class="form-group verein-liste" data-max="<?= Verein::MAX_SOCIAL ?>">
            <label><?= Yii::t('VereineModule.base', 'Social Media / weitere Links') ?></label>
            <?= Html::hiddenInput('Verein[socialRows][_]', '') ?>
            <div class="verein-zeilen" data-next="<?= count($socialRows) ?>">
                <?php foreach ($socialRows as $i => $row): ?><?= $linkZeile($i, $row) ?><?php endforeach ?>
            </div>
            <template><?= $linkZeile('__i__', []) ?></template>
            <?= Html::button('<i class="fa fa-plus"></i> ' . Yii::t('VereineModule.base', 'Link hinzufügen'), ['class' => 'btn btn-light btn-sm verein-zeile-dazu']) ?>
            <?= Html::error($verein, 'socialRows', ['class' => 'text-danger']) ?>
        </div>
        <script <?= Html::nonce() ?>>
            (function () {
                document.querySelectorAll('#verein-form .verein-liste').forEach(function (liste) {
                    var zeilen = liste.querySelector('.verein-zeilen');
                    var dazu = liste.querySelector('.verein-zeile-dazu');
                    var max = parseInt(liste.dataset.max, 10);
                    var pruefen = function () { dazu.style.display = zeilen.children.length >= max ? 'none' : ''; };
                    dazu.addEventListener('click', function () {
                        var nr = parseInt(zeilen.dataset.next, 10);
                        zeilen.dataset.next = nr + 1;
                        zeilen.insertAdjacentHTML('beforeend', liste.querySelector('template').innerHTML.replace(/__i__/g, nr));
                        zeilen.lastElementChild.querySelector('input').focus();
                        pruefen();
                    });
                    zeilen.addEventListener('click', function (e) {
                        var weg = e.target.closest('.verein-zeile-weg');
                        if (weg) {
                            weg.closest('.verein-zeile').remove();
                            pruefen();
                            dazu.focus();
                        }
                    });
                    pruefen();
                });
            })();
        </script>

        <div class="form-group">
            <label><?= Yii::t('VereineModule.base', 'Logo') ?></label>
            <?php if ($logo): ?>
                <div style="margin-bottom:8px;display:flex;align-items:center;gap:12px">
                    <?= Html::img($logo->getUrl(), ['alt' => Yii::t('VereineModule.base', 'Aktuelles Logo'), 'style' => 'height:64px;border-radius:10px']) ?>
                    <label style="font-weight:normal"><?= Html::checkbox('logoEntfernen', false) ?> <?= Yii::t('VereineModule.base', 'Logo entfernen') ?></label>
                </div>
            <?php endif ?>
            <?= UploadButton::widget([
                'id' => 'verein-upload',
                'label' => $logo ? Yii::t('VereineModule.base', 'Anderes Logo hochladen') : Yii::t('VereineModule.base', 'Logo hochladen'),
                'tooltip' => false,
                'cssButtonClass' => 'btn-light',
                'progress' => '#verein-progress',
                'preview' => '#verein-preview',
                'max' => 1,
            ]) ?>
            <?= UploadProgress::widget(['id' => 'verein-progress']) ?>
            <?= FilePreview::widget(['id' => 'verein-preview', 'edit' => true, 'options' => ['style' => 'margin-top:10px']]) ?>
            <p class="help-block"><?= Yii::t('VereineModule.base', 'Bild (PNG/JPG), am besten quadratisch.') ?></p>
        </div>

        <?php $gallery = $isNew ? [] : $verein->getGallery(); $credits = $isNew ? [] : $verein->getBildnachweise(); ?>
        <div class="form-group">
            <label><?= Yii::t('VereineModule.base', 'Bilder') ?></label>
            <?php if ($gallery): ?>
                <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:8px">
                    <?php foreach ($gallery as $file): ?>
                        <label style="font-weight:normal;width:140px">
                            <?= Html::img($file->getUrl(), ['alt' => '', 'style' => 'width:140px;height:100px;object-fit:cover;border-radius:8px;display:block']) ?>
                            <?= Html::checkbox('bildEntfernen[]', false, ['value' => $file->guid]) ?> <?= Yii::t('VereineModule.base', 'entfernen') ?>
                            <?php if (isset($credits[$file->guid])): ?><br><small class="text-muted"><?= Html::encode($credits[$file->guid]['urheber'] ?? '') ?></small><?php endif ?>
                        </label>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
            <?php if (count($gallery) < Verein::MAX_BILDER): ?>
                <?= UploadButton::widget([
                    'id' => 'verein-galerie',
                    'submitName' => 'galerieList[]',
                    'label' => Yii::t('VereineModule.base', 'Bilder hinzufügen'),
                    'tooltip' => false,
                    'cssButtonClass' => 'btn-light',
                    'progress' => '#verein-galerie-progress',
                    'preview' => '#verein-galerie-preview',
                    'max' => Verein::MAX_BILDER - count($gallery),
                ]) ?>
                <?= UploadProgress::widget(['id' => 'verein-galerie-progress']) ?>
                <?= FilePreview::widget(['id' => 'verein-galerie-preview', 'edit' => true, 'options' => ['style' => 'margin-top:10px']]) ?>
            <?php endif ?>
            <p class="help-block"><?= Yii::t('VereineModule.base', 'Bis zu {n} Bilder, z. B. Vereinsheim, Training, Feste. Nur eigene Fotos oder Fotos mit Erlaubnis; bei Personen bitte deren Einverständnis.', ['n' => Verein::MAX_BILDER]) ?></p>
        </div>

        <?php if (!$isNew && Module::canManageAll()): ?>
            <div class="form-group" style="padding:10px 14px;border:1px dashed var(--bs-border-color, #ccc);border-radius:10px">
                <?= Html::hiddenInput('homepageAktiv', '0') ?>
                <label style="font-weight:normal;margin:0"><?= Html::checkbox('homepageAktiv', $verein->hatHomepage(), ['value' => '1']) ?>
                    <strong><?= Yii::t('VereineModule.base', '„Vereinsseite als Homepage gestalten“ freischalten') ?></strong>
                    <span class="text-muted"><?= Yii::t('VereineModule.base', '(nur Administratoren; nach dem Speichern erscheint bzw. verschwindet der Bereich, Inhalte bleiben erhalten)') ?></span></label>
            </div>
        <?php endif ?>

        <?php if (!$isNew && $verein->hatHomepage()): ?>
        <?php
        $titelbild = $verein->getTitelbild();
        $teambild = $verein->getTeambild();
        $teamRows = array_values($verein->teamRows);
        for ($i = count($teamRows); $i < min(Verein::MAX_TEAMS, max(2, count($teamRows) + 1)); $i++) {
            $teamRows[] = ['titel' => '', 'personen' => ''];
        }
        $bildFeld = function (string $art, $bild, string $label, string $hinweis) {
            ob_start(); ?>
            <div class="form-group">
                <label><?= $label ?></label>
                <?php if ($bild): ?>
                    <div style="margin-bottom:8px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                        <?= Html::img($bild->getUrl(), ['alt' => '', 'style' => 'height:90px;max-width:220px;object-fit:cover;border-radius:8px']) ?>
                        <label style="font-weight:normal"><?= Html::checkbox($art . 'Entfernen', false) ?> <?= Yii::t('VereineModule.base', 'Bild entfernen') ?></label>
                    </div>
                <?php endif ?>
                <?= UploadButton::widget([
                    'id' => "verein-$art",
                    'submitName' => $art . 'List[]',
                    'label' => $bild ? Yii::t('VereineModule.base', 'Anderes Bild hochladen') : Yii::t('VereineModule.base', 'Bild hochladen'),
                    'tooltip' => false,
                    'cssButtonClass' => 'btn-light',
                    'progress' => "#verein-$art-progress",
                    'preview' => "#verein-$art-preview",
                    'max' => 1,
                ]) ?>
                <?= UploadProgress::widget(['id' => "verein-$art-progress"]) ?>
                <?= FilePreview::widget(['id' => "verein-$art-preview", 'edit' => true, 'options' => ['style' => 'margin-top:10px']]) ?>
                <p class="help-block"><?= $hinweis ?></p>
            </div>
            <?php return ob_get_clean();
        };
        ?>
        <details class="verein-homepage-form" style="margin:6px 0 18px;padding:12px 14px;border:1px solid var(--bs-border-color, #ddd);border-radius:10px"<?= $verein->hatTitelbereich() || $verein->getTeamList() ? ' open' : '' ?>>
            <summary style="cursor:pointer"><strong><?= Yii::t('VereineModule.base', 'Vereinsseite als Homepage gestalten') ?></strong>
                <span class="text-muted"><?= Yii::t('VereineModule.base', '(optional: Titelbild, Slogan, Knopf, Team)') ?></span></summary>
            <div style="margin-top:12px">
                <?= $bildFeld('titelbild', $titelbild, Yii::t('VereineModule.base', 'Titelbild'),
                    Yii::t('VereineModule.base', 'Breites Bild (Querformat), erscheint ganz oben. Nur eigene Fotos oder Fotos mit Erlaubnis; bei Personen bitte deren Einverständnis.')) ?>
                <?= $form->field($verein, 'slogan')->textInput(['maxlength' => 150, 'placeholder' => Yii::t('VereineModule.base', 'z. B. Schwimmen lernen. Vertrauen gewinnen. Gemeinsam wachsen.')]) ?>
                <?= $form->field($verein, 'untertitel')->textInput(['maxlength' => 255]) ?>
                <?= $form->field($verein, 'stichwoerter')->textInput(['maxlength' => 255])->hint(Yii::t('VereineModule.base', 'Mit Komma trennen, höchstens {n}.', ['n' => Verein::MAX_STICHWOERTER])) ?>
                <div class="row">
                    <div class="col-sm-5"><?= $form->field($verein, 'knopf_text')->textInput(['maxlength' => 60, 'placeholder' => Yii::t('VereineModule.base', 'z. B. Jetzt Kurs buchen!')]) ?></div>
                    <div class="col-sm-7"><?= $form->field($verein, 'knopf_untertext')->textInput(['maxlength' => 150]) ?></div>
                </div>
                <p class="help-block" style="margin-top:-8px"><?= Yii::t('VereineModule.base', 'Der Knopf springt zu euren Kursen auf dieser Seite, ohne Kurse zum Kontakt. Leer lassen = kein Knopf.') ?></p>

                <h4 style="margin-top:18px"><?= Yii::t('VereineModule.base', 'Unser Team') ?></h4>
                <?= $bildFeld('teambild', $teambild, Yii::t('VereineModule.base', 'Teamfoto'),
                    Yii::t('VereineModule.base', 'Nur mit Einverständnis aller, die darauf zu sehen sind (bei Kindern und Jugendlichen der Eltern).')) ?>
                <?= $form->field($verein, 'team_text')->textarea(['rows' => 4, 'maxlength' => 3000]) ?>
                <p class="help-block"><?= Yii::t('VereineModule.base', 'Je Team ein Titel und eine Zeile pro Person, z. B. „Anna Muster (Trainerin C)“. Namen nur mit Einverständnis der Personen, bei Minderjährigen der Eltern.') ?></p>
                <div class="row">
                    <?php foreach ($teamRows as $i => $row): ?>
                        <div class="col-sm-6" style="margin-bottom:10px">
                            <?= Html::textInput("Verein[teamRows][$i][titel]", $row['titel'], ['class' => 'form-control', 'style' => 'margin-bottom:6px',
                                'placeholder' => Yii::t('VereineModule.base', 'Titel, z. B. Team Montag'), 'aria-label' => Yii::t('VereineModule.base', 'Titel des Teams')]) ?>
                            <?= Html::textarea("Verein[teamRows][$i][personen]", $row['personen'], ['class' => 'form-control', 'rows' => 5,
                                'placeholder' => Yii::t('VereineModule.base', 'Name (Funktion)'), 'aria-label' => Yii::t('VereineModule.base', 'Personen im Team')]) ?>
                        </div>
                    <?php endforeach ?>
                </div>
                <?= Html::error($verein, 'teamRows', ['class' => 'text-danger']) ?>
            </div>
        </details>
        <?php endif ?>

        <?php if ($isNew && !Module::canManageAll()): ?>
            <div class="form-group">
                <label for="verein-nachricht"><?= Yii::t('VereineModule.base', 'Deine Funktion im Verein') ?></label>
                <?= Html::textInput('nachricht', $nachricht, ['id' => 'verein-nachricht', 'class' => 'form-control', 'maxlength' => 1000,
                    'placeholder' => Yii::t('VereineModule.base', 'z. B. 1. Vorsitzender, Kassiererin'), 'required' => true]) ?>
            </div>
        <?php endif ?>

        <button type="submit" class="btn btn-primary"><?= $isNew ? Yii::t('VereineModule.base', 'Vorschlag absenden') : Yii::t('VereineModule.base', 'Speichern') ?></button>
        <?= Html::a(Yii::t('VereineModule.base', 'Abbrechen'), $isNew ? $space->createUrl('/vereine/verein/index') : $verein->getUrl(), ['class' => 'btn btn-link']) ?>
        <?php ActiveForm::end() ?>
    </div>
</div>
