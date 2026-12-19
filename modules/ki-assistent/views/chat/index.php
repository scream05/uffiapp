<?php
/**
 * @var bool $configured
 * @var bool $ageConfirmed
 * @var string $model
 * @var array $usage [Anfragen, Eingabe-Tokens, Ausgabe-Tokens]
 * @var int $limit
 */

use humhub\helpers\Html;
use humhub\modules\kiAssistent\assets\ChatAsset;
use yii\helpers\Url;
use yii\web\View;

ChatAsset::register($this);
// Links nur zu diesen Seiten klickbar (siehe Module::$linkDomains)
$this->registerJs('window.kiChatDomains = ' . json_encode(Yii::$app->getModule('ki-assistent')->getLinkDomains()) . ';', \yii\web\View::POS_HEAD);
\humhub\modules\kiAssistent\widgets\FloatingChat::texteRegistrieren($this);

?>
<div class="container ki-page">
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 style="font-size:inherit;margin:0;font-weight:inherit"><strong><?= \yii\helpers\Html::encode(\humhub\modules\designwahl\components\Gemeinde::assistent('de')) ?></strong> <span class="text-muted">· <?= Yii::t('KiAssistentModule.base', 'KI-Assistent') ?></span></h1>
        </div>
        <div class="panel-body">
            <style <?= Html::nonce() ?>>
                #ki-info { margin-bottom: 10px; }
                #ki-info summary { cursor: pointer; color: var(--hh-text-color-soft, #777); font-size: 0.9em; }
                #ki-messages { max-height: 60vh; overflow-y: auto; margin-bottom: 15px; }
                /* Handy: kein eigener Scrollbereich, die Seite scrollt */
                @media (max-width: 767px) { #ki-messages { max-height: none; overflow: visible; } }
            </style>
            <details id="ki-info" open>
                <summary><?= Yii::t('KiAssistentModule.base', 'KI-Antworten von {anbieter} – unverbindlich. Persönliche Daten nur für Formulare angeben.', ['anbieter' => Yii::$app->getModule('ki-assistent')->getAnbieterName()]) ?> <u><?= Yii::t('KiAssistentModule.base', 'Mehr') ?></u></summary>
                <p class="help-block" style="margin-top:6px">
                    <?= \humhub\modules\designwahl\components\Gemeinde::t('KiAssistentModule.base', 'Beantwortet Fragen zu Abfuhrterminen, Veranstaltungen, Vereinen, Nachrichten und Informationen der Stadt, bereitet Mängelmeldungen vor, trägt Termine in deinen Kalender ein und füllt ausgewählte Antragsformulare der Stadt mit dir aus. Deine Nachrichten – bei Formularen auch deine Angaben wie Name und Anschrift – werden zur Beantwortung an Claude von Anthropic ({modell}) übermittelt und hier nicht gespeichert; ein ausgefülltes Formular ist eine Stunde lang abrufbar und wird dann gelöscht. Bewertest du eine Antwort mit 👍/👎, speichern wir Frage und Antwort ohne deinen Namen, um {assistent} zu verbessern. Antworten sind keine verbindliche Auskunft der {ort_voll}.', ['modell' => Html::encode($model)]) ?>
                </p>
                <?php if (Yii::$app->user->isAdmin()): ?>
                <p class="help-block" id="ki-usage">
                    Diesen Monat: <?= $usage[0] ?> von <?= $limit ?> Anfragen (davon <?= $usage[3] ?? 0 ?> ohne Konto), <?= number_format($usage[1], 0, ',', '.') ?> Eingabe- / <?= number_format($usage[2], 0, ',', '.') ?> Ausgabe-Tokens (Eingabe nach Preis gewichtet, Cache-Lesen = 0,1)
                </p>
                <p class="help-block">
                    <?php $test = Yii::$app->getModule('ki-assistent')->getTestUsage() ?>
                    Testläufe diesen Monat (zählen nicht zur Grenze): <?= number_format($test[0], 0, ',', '.') ?> Eingabe- / <?= number_format($test[1], 0, ',', '.') ?> Ausgabe-Tokens
                </p>
                <?php endif ?>
            </details>
            <?php if (!$configured): ?>
                <div class="alert alert-danger">Kein KI-Schlüssel hinterlegt (<code><?= Html::encode(Yii::$app->getModule('ki-assistent')->getApiKeyDatei()) ?></code>).</div>
            <?php endif ?>
            <?php if (!$ageConfirmed): ?>
                <div class="alert alert-info">
                    <?= Html::beginForm(['confirm-age'], 'post', ['class' => 'ki-zustimmung']) ?>
                    <p><?= \humhub\modules\designwahl\components\Gemeinde::t('KiAssistentModule.base', '{assistent} steht nur Personen ab 18 Jahren zur Verfügung.') ?>
                        <?= Yii::$app->user->isGuest ? Yii::t('KiAssistentModule.base', 'Bitte bestätige dein Alter.') : Yii::t('KiAssistentModule.base', 'Bitte bestätige einmalig dein Alter.') ?></p>
                    <div class="checkbox">
                        <label><input type="checkbox" name="adult" value="1" required> <?= Yii::t('KiAssistentModule.base', 'Ich bin mindestens 18 Jahre alt.') ?></label>
                    </div>
                    <div class="checkbox">
                        <label><input type="checkbox" name="einwilligung" value="1" required> <?= Html::encode(Yii::$app->getModule('ki-assistent')->einwilligungText()) ?></label>
                    </div>
                    <p class="small"><?= Yii::t('KiAssistentModule.base', 'Bitte gib keine sensiblen persönlichen Daten ein. Die Einwilligung kannst du jederzeit unter dem Chat widerrufen.') ?>
                        <?= Html::a(Html::encode(Yii::t('KiAssistentModule.base', 'Datenschutz')), ['/legal/page/view', 'pageKey' => 'privacy']) ?></p>
                    <button type="submit" class="btn btn-primary"><?= Yii::t('KiAssistentModule.base', 'Bestätigen') ?></button>
                    <?= Html::endForm() ?>
                </div>
            <?php endif ?>
            <?php $enabled = $configured && $ageConfirmed ?>
            <div id="ki-messages" class="ki-messages" role="log" aria-live="polite" aria-relevant="additions" aria-label="<?= \humhub\modules\designwahl\components\Gemeinde::t('KiAssistentModule.base', 'Gespräch mit {assistent}') ?>"></div>
            <?php // Eingabefeld erst nach Bestätigung von Alter + Einwilligung zeigen (08.12.2026) ?>
            <form id="ki-form" class="ki-form"<?= $ageConfirmed ? '' : ' hidden' ?>>
                <div class="input-group">
                    <input type="text" id="ki-input" class="form-control ki-input" maxlength="2000" autocomplete="off"
                           dir="auto" placeholder="<?= Yii::t('KiAssistentModule.base', 'z. B. Wann kommt die nächste Biotonne? · Laterne kaputt in der Hauptstraße · Saisonkarte beantragen') ?>" <?= $enabled ? '' : 'disabled' ?>>
                    <button class="btn btn-primary" type="submit" <?= $enabled ? '' : 'disabled' ?>><?= Yii::t('KiAssistentModule.base', 'Fragen') ?></button>
                </div>
            </form>
            <p style="margin-top:8px"><a href="#" id="ki-reset" class="ki-reset"><?= Yii::t('KiAssistentModule.base', 'Neues Gespräch') ?></a>
                <?php if ($ageConfirmed): ?> · <?= Html::a(Html::encode(Yii::t('KiAssistentModule.base', 'Einwilligung widerrufen')), ['widerrufen'], ['data-method' => 'post', 'data-pjax' => '0']) ?><?php endif ?>
                <?php if (Yii::$app->user->isAdmin()): ?> · <?= Html::a('Bewertungen', ['bewertungen']) ?><?php endif ?></p>
        </div>
    </div>
</div>

<?php ob_start() // nach ki-chat.js ausführen ?>
(function () {
    var info = document.getElementById('ki-info');
    var mobile = function () { return window.matchMedia('(max-width: 767px)').matches; };
    if (mobile()) info.removeAttribute('open');
    kiChat(document.querySelector('.ki-page'), {
        askUrl: <?= json_encode(Url::to(['ask'])) ?>,
        feedbackUrl: <?= json_encode(Url::to(['feedback'])) ?>,
        storageKey: 'ki-assistent-chat', // gleiches Gespräch wie im Chatfenster
        pageScroll: mobile,
        onAsk: function () { info.removeAttribute('open'); },
        onUsage: function (usage) {
            if (!document.getElementById('ki-usage')) return;
            document.getElementById('ki-usage').textContent = 'Diesen Monat: ' + usage[0] + ' von <?= $limit ?> Anfragen (davon ' + (usage[3] || 0) + ' ohne Konto), '
                + usage[1].toLocaleString('de-DE') + ' Eingabe- / ' + usage[2].toLocaleString('de-DE') + ' Ausgabe-Tokens';
        }
    });
})();
<?php $this->registerJs(ob_get_clean(), View::POS_END) ?>
