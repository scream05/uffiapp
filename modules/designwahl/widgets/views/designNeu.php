<?php
/**
 * @var string|null $vorname null bei Gästen
 * @var array $mehr [id|null, text, icon (HTML), url, farbe, uffi, leiste (steht in der Leiste)]
 * @var string[] $leiste Ziele in der Leiste
 * @var string[] $weitere Ziele unter „Mehr“
 */

use humhub\helpers\Html;
use yii\helpers\Url;

// Sprache an die Wetter-Adressen hängen: der Browser speichert die Antworten zwischen, die Texte darin sind übersetzt
$sprache = str_starts_with(Yii::$app->language, 'de') ? [] : ['sprache' => Yii::$app->language];

?>
<template id="dn-hero-vorlage" data-wetter-url="<?= Html::encode(Url::to(['/designwahl/wetter'] + $sprache)) ?>"
          data-vorhersage-url="<?= Html::encode(Url::to(['/designwahl/wetter/vorhersage'] + $sprache)) ?>"
          data-termine-url="<?= \humhub\modules\designwahl\controllers\KalenderController::termineAus() ? '' : Html::encode(Url::to(['/designwahl/kalender/heute'])) ?>">
    <section class="dn-hero" aria-label="<?= Yii::t('DesignwahlModule.base', 'Begrüßung') ?>">
        <div class="dn-hero-text">
            <div class="dn-hero-zeile">
                <p class="dn-hero-datum"></p>
                <button type="button" class="dn-wetter" aria-haspopup="dialog" aria-expanded="false" aria-controls="dn-wetterfach" hidden></button>
            </div>
            <?php if ($vorname !== null): ?>
                <h1 class="dn-hero-titel"><span class="dn-hero-gruss"><?= Yii::t('DesignwahlModule.base', 'Hallo') ?></span> <strong><?= Html::encode($vorname) ?></strong></h1>
            <?php else: ?>
                <div class="dn-hero-kopf">
                    <h1 class="dn-hero-titel"><?= Yii::t('DesignwahlModule.base', 'Willkommen in {ort}', ['ort' => '<strong class="dn-hero-ort">' . \humhub\modules\designwahl\components\Gemeinde::name() . '</strong>']) ?></h1>
                    <button type="button" class="dn-hero-klapp" aria-expanded="true" aria-controls="dn-hero-mehr"
                            aria-label="<?= Yii::t('DesignwahlModule.base', 'Hinweis einklappen') ?>" title="<?= Yii::t('DesignwahlModule.base', 'Hinweis einklappen') ?>"><i class="fa fa-chevron-up" aria-hidden="true"></i></button>
                </div>
                <div class="dn-hero-mehr" id="dn-hero-mehr">
                <p class="dn-hero-gast"><?= \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', 'Termine, Abfuhr, Notdienste und Neues aus der {ort_art} – ohne Anmeldung. Mit kostenlosem Konto zusätzlich: Mängel melden, Abfuhr-Erinnerung aufs Handy und mitreden.') ?></p>
                <p class="dn-hero-knoepfe">
                    <a class="dn-hero-knopf" href="<?= Html::encode(Url::to(['/user/auth/login'])) ?>" data-pjax-prevent><?= Yii::t('DesignwahlModule.base', 'Konto anlegen') ?></a>
                    <a class="dn-hero-knopf dn-hero-knopf-hell" href="<?= Html::encode(Url::to(['/user/auth/login'])) ?>" data-pjax-prevent><?= Yii::t('DesignwahlModule.base', 'Anmelden') ?></a>
                </p>
                <p class="dn-hero-klein"><?= \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', 'Betreiber: {betreiber} (in Gründung), {betreiber_ort} – kein Angebot der {ort_voll}.') ?></p>
                </div>
            <?php endif ?>
        </div>
        <svg class="dn-hero-welle" viewBox="0 0 400 60" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 38 C60 18 110 52 175 36 S300 8 400 30 V60 H0 Z" fill="currentColor" opacity=".18"/>
            <path d="M0 48 C80 30 140 60 220 44 S340 26 400 42 V60 H0 Z" fill="currentColor" opacity=".28"/>
        </svg>
    </section>
</template>

<div class="dn-mehr" id="dn-mehr" role="dialog" aria-modal="true" aria-label="<?= Yii::t('DesignwahlModule.base', 'Mehr') ?>" hidden>
    <div class="dn-mehr-hinter" data-dn-zu></div>
    <div class="dn-mehr-fach">
        <div class="dn-mehr-griff" aria-hidden="true"></div>
        <div class="dn-mehr-kopf">
            <strong><?= Yii::t('DesignwahlModule.base', 'Mehr') ?></strong>
            <button type="button" class="dn-mehr-zu" data-dn-zu aria-label="<?= Yii::t('DesignwahlModule.base', 'Schließen') ?>"><i class="fa fa-times"></i></button>
        </div>
        <nav class="dn-mehr-ziele" data-leiste="<?= Html::encode(json_encode($leiste)) ?>" data-mehr="<?= Html::encode(json_encode($weitere)) ?>">
            <?php foreach ($mehr as $z): ?>
                <a class="dn-ziel dn-<?= $z['farbe'] ?>" href="<?= Html::encode($z['url']) ?>"<?= $z['uffi'] ? ' data-dn-uffi' : '' ?><?= $z['id'] ? ' data-dn-ziel="' . $z['id'] . '"' : '' ?><?= $z['leiste'] ? ' hidden' : '' ?>>
                    <span class="dn-ziel-icon"><?= $z['icon'] ?></span>
                    <span class="dn-ziel-text"><?= Html::encode($z['text']) ?></span>
                </a>
            <?php endforeach ?>
        </nav>
        <?php if ($vorname !== null): ?>
            <a class="dn-mehr-anpassen" href="<?= Html::encode(Url::to(['/designwahl/leiste/index'])) ?>"><i class="fa fa-sliders" aria-hidden="true"></i> <?= Yii::t('DesignwahlModule.base', 'Navigationsleiste anpassen') ?></a>
        <?php endif ?>
    </div>
</div>

<div class="dn-mehr dn-wetterfach" id="dn-wetterfach" role="dialog" aria-modal="true" aria-label="<?= \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', 'Wetter in {ort}') ?>" hidden>
    <div class="dn-mehr-hinter" data-dn-wetter-zu></div>
    <div class="dn-mehr-fach">
        <div class="dn-mehr-griff" aria-hidden="true"></div>
        <div class="dn-mehr-kopf">
            <strong><?= \humhub\modules\designwahl\components\Gemeinde::t('DesignwahlModule.base', 'Wetter in {ort}') ?></strong>
            <button type="button" class="dn-mehr-zu" data-dn-wetter-zu aria-label="<?= Yii::t('DesignwahlModule.base', 'Schließen') ?>"><i class="fa fa-times"></i></button>
        </div>
        <div class="dn-wf-inhalt" aria-live="polite"></div>
    </div>
</div>

<div class="dn-mehr dn-kastenfach" id="dn-kastenfach" role="dialog" aria-modal="true" aria-label="<?= Yii::t('DesignwahlModule.base', 'Notdienste, Öffnungszeiten, Spritpreise und Termine') ?>" hidden>
    <div class="dn-mehr-hinter" data-dn-kasten-zu></div>
    <div class="dn-mehr-fach">
        <div class="dn-mehr-griff" aria-hidden="true"></div>
        <div class="dn-mehr-kopf">
            <strong><?= Yii::t('DesignwahlModule.base', 'Auf einen Blick') ?></strong>
            <button type="button" class="dn-mehr-zu" data-dn-kasten-zu aria-label="<?= Yii::t('DesignwahlModule.base', 'Schließen') ?>"><i class="fa fa-times"></i></button>
        </div>
        <div class="dn-kf-inhalt"></div>
    </div>
</div>
