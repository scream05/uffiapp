<?php
/** @var \humhub\modules\kurse\models\Kurs $kurs @var string $betreff @var string $nachricht @var string $an @var int[] $anzahl */

use humhub\helpers\Html;
use humhub\modules\kurse\components\Anhang;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= Yii::t('KurseModule.base', 'Rundmail: {kurs}', ['kurs' => Html::encode($kurs->titel)]) ?></strong></div>
    <div class="panel-body">
        <p class="help-block"><?= Yii::t('KurseModule.base', 'Die Mail beginnt mit einer persönlichen Anrede und endet mit dem persönlichen Link zur Anmeldung, beides in der Sprache, in der sich die Eltern angemeldet haben. Antworten gehen an {email}.', ['email' => Html::encode($kurs->kontakt_email)]) ?></p>
        <?= Html::beginForm('', 'post', ['id' => 'rundmail-form']) ?>
        <div class="mb-3">
            <label class="form-label"><?= Yii::t('KurseModule.base', 'An') ?></label>
            <?= Html::radioList('an', $an, [
                'platz' => Yii::t('KurseModule.base', 'alle Teilnehmer ({n})', ['n' => $anzahl['platz']]),
                'warteliste' => Yii::t('KurseModule.base', 'nur Warteliste ({n})', ['n' => $anzahl['warteliste']]),
                'alle' => Yii::t('KurseModule.base', 'Teilnehmer und Warteliste ({n})', ['n' => $anzahl['alle']]),
            ], ['class' => 'd-flex flex-wrap gap-3']) ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="betreff"><?= Yii::t('KurseModule.base', 'Betreff') ?></label>
            <?= Html::textInput('betreff', $betreff, ['class' => 'form-control', 'id' => 'betreff', 'maxlength' => 150]) ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="nachricht"><?= Yii::t('KurseModule.base', 'Nachricht') ?></label>
            <?= Html::textarea('nachricht', $nachricht, ['class' => 'form-control', 'rows' => 8, 'id' => 'nachricht']) ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="anhang"><?= Yii::t('KurseModule.base', 'Anhänge (freiwillig)') ?></label>
            <input type="file" name="anhang[]" id="anhang" class="form-control" multiple accept=".<?= implode(',.', array_keys(Anhang::TYPEN)) ?>" aria-describedby="anhang-hinweis">
            <p class="help-block" id="anhang-hinweis"><?= Yii::t('KurseModule.base', 'Bis zu {n} Dateien, zusammen höchstens {mb} MB: PDF, JPG, PNG, Word, Excel oder OpenDocument. Alle Empfänger bekommen dieselben Dateien, also bitte keine Listen mit Daten anderer Familien anhängen.', ['n' => Anhang::MAX_ANZAHL, 'mb' => Anhang::MAX_MB]) ?></p>
        </div>
        <?= Html::submitButton(Html::encode(Yii::t('KurseModule.base', 'Senden')), ['class' => 'btn btn-primary', 'data-confirm' => Yii::t('KurseModule.base', 'Rundmail jetzt verschicken?')]) ?>
        <?= Html::a(Html::encode(Yii::t('KurseModule.base', 'Abbrechen')), $kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $kurs->id]), ['class' => 'btn btn-link']) ?>
        <?= Html::endForm() ?>
    </div>
</div>
<?php
// Mit Anhang per fetch statt Formular-Navigation: Die HumHub-App (WebView) schickt multipart-Formulare nicht ab.
// Ohne Anhang bleibt es beim normalen Absenden. jQuery-Ereignis, weil data-confirm das Formular über jQuery absendet.
$js = fn($s) => json_encode($s, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);
$this->registerJs('(function () {
    var $form = $("#rundmail-form"), feld = document.getElementById("anhang"), laeuft = false;
    $(feld).on("change", function () {
        var summe = 0;
        for (var i = 0; i < feld.files.length; i++) { summe += feld.files[i].size; }
        if (feld.files.length > ' . Anhang::MAX_ANZAHL . ' || summe > ' . Anhang::MAX_MB * 1024 * 1024 . ') {
            feld.value = "";
            alert(' . $js(Yii::t('KurseModule.base', 'Zu viele oder zu große Dateien: höchstens {n} Dateien, zusammen {mb} MB.', ['n' => Anhang::MAX_ANZAHL, 'mb' => Anhang::MAX_MB])) . ');
        }
    });
    $form.on("submit", function (e) {
        if (!feld.files || !feld.files.length) { return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        if (laeuft) { return; }
        laeuft = true;
        var $knopf = $form.find("button[type=submit]"), text = $knopf.html();
        $knopf.prop("disabled", true).text(' . $js(Yii::t('KurseModule.base', 'Wird verschickt …')) . ');
        var ende = function (meldung) { laeuft = false; $knopf.prop("disabled", false).html(text); alert(meldung); };
        fetch($form.attr("action") || window.location.href, {method: "POST", body: new FormData($form[0]), credentials: "same-origin",
            headers: {"X-Requested-With": "XMLHttpRequest", "Accept": "application/json"}})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (j) { if (j.fehler) { ende(j.fehler); } else { window.location.href = j.url; } })
            .catch(function () { ende(' . $js(Yii::t('KurseModule.base', 'Die Verbindung ist abgebrochen. Ein Teil der Mails kann schon verschickt sein, bitte nicht sofort noch einmal senden.')) . '); });
    });
})();');
?>
