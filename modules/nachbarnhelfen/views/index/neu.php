<?php
/**
 * @var \humhub\modules\space\models\Space $space
 * @var \humhub\modules\nachbarnhelfen\Module $modul
 * @var \humhub\modules\nachbarnhelfen\models\Eintrag $eintrag
 * @var bool $zuViele
 */

use humhub\helpers\Html;
use humhub\modules\nachbarnhelfen\Module;
use humhub\modules\ui\icon\widgets\Icon;

$t = fn(string $text, array $p = []) => \humhub\modules\designwahl\components\Gemeinde::t('NachbarnhelfenModule.base', $text, $p);
$fehler = fn(string $attr) => $eintrag->hasErrors($attr)
    ? '<div class="nh-fehler" role="alert">' . Html::encode($eintrag->getFirstError($attr)) . '</div>' : '';
$name = fn(string $attr) => Html::getInputName($eintrag, $attr);
?>
<?= $this->render('_stil') ?>
<div class="nh">
    <div class="nh-kopf">
        <h1><?= Html::encode($t('Neuer Eintrag')) ?></h1>
        <p><?= Html::a('← ' . Html::encode($t('zurück zur Übersicht')), $space->createUrl('/nachbarnhelfen/index/index')) ?></p>
    </div>

    <?php if ($zuViele): ?>
        <div class="nh-karte nh-hinweis">
            <p><?= Html::encode($t('Du hast schon {n} offene Einträge. Schließe oder lösche bitte zuerst einen davon.', ['n' => $modul->maxOffen])) ?></p>
        </div>
    <?php else: ?>
    <div class="nh-karte nh-form">
        <?= Html::beginForm($space->createUrl('/nachbarnhelfen/index/neu'), 'post') ?>

        <div class="nh-feld">
            <span class="nh-titel nh-titel-block"><?= Html::encode($t('Ich …')) ?></span>
            <div class="nh-wahl" role="radiogroup">
                <label><input type="radio" name="<?= $name('art') ?>" value="suche" <?= $eintrag->art === 'suche' ? 'checked' : '' ?>>
                    <?= Icon::get('hand-paper-o') ?><span><?= Html::encode($t('suche Hilfe')) ?></span></label>
                <label><input type="radio" name="<?= $name('art') ?>" value="biete" <?= $eintrag->art === 'biete' ? 'checked' : '' ?>>
                    <?= Icon::get('heart') ?><span><?= Html::encode($t('biete Hilfe')) ?></span></label>
            </div>
            <?= $fehler('art') ?>
        </div>

        <div class="nh-feld">
            <span class="nh-titel nh-titel-block"><?= Html::encode($t('Kategorie')) ?></span>
            <div class="nh-wahl" role="radiogroup">
                <?php foreach (Module::KATEGORIEN as $k): ?>
                    <label><input type="radio" name="<?= $name('kategorie') ?>" value="<?= $k ?>" <?= $eintrag->kategorie === $k ? 'checked' : '' ?>>
                        <?= Icon::get(Module::kategorieSymbol($k)) ?>
                        <span><?= Html::encode(Module::kategorieText($k)) ?><small><?= Html::encode(Module::kategorieBeispiel($k)) ?></small></span></label>
                <?php endforeach ?>
            </div>
            <?= $fehler('kategorie') ?>
        </div>

        <div class="nh-feld">
            <label class="nh-titel" for="nh-text"><?= Html::encode($t('Worum geht es?')) ?></label>
            <textarea id="nh-text" name="<?= $name('text') ?>" maxlength="300" required
                      placeholder="<?= Html::encode($t('z. B. „Suche jemanden, der mich am Dienstag zum Arzt nach Bad Windsheim fährt.“ oder „Ich gehe samstags einkaufen und bringe gern etwas mit.“')) ?>"><?= Html::encode($eintrag->text) ?></textarea>
            <div class="nh-klein"><?= Html::encode($t('Ein, zwei Sätze reichen. Bitte keine Adresse oder Telefonnummer – die tauscht ihr per Nachricht aus.')) ?></div>
            <?= $fehler('text') ?>
        </div>

        <div class="nh-feld">
            <span class="nh-titel nh-titel-block"><?= Html::encode($t('Wann?')) ?></span>
            <div class="nh-wahl" role="radiogroup">
                <?php foreach (Module::WANN as $w): ?>
                    <label><input type="radio" name="<?= $name('wann') ?>" value="<?= $w ?>" <?= $eintrag->wann === $w ? 'checked' : '' ?>>
                        <span><?= Html::encode(Module::wannText($w)) ?></span></label>
                <?php endforeach ?>
            </div>
            <?= $fehler('wann') ?>
        </div>

        <div class="nh-feld">
            <label class="nh-titel" for="nh-datum"><?= Html::encode($t('Datum (wenn einmalig, freiwillig)')) ?></label>
            <input type="date" id="nh-datum" name="<?= $name('datum') ?>" value="<?= Html::encode((string)$eintrag->datum) ?>"
                   min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+6 months')) ?>">
            <?= $fehler('datum') ?>
        </div>

        <div class="nh-feld">
            <label class="nh-titel" for="nh-ort"><?= Html::encode($t('Ortsteil')) ?></label>
            <?= Html::dropDownList($name('ortsteil'), $eintrag->ortsteil, array_combine(Module::ortsteile(), Module::ortsteile()), ['id' => 'nh-ort']) ?>
            <?= $fehler('ortsteil') ?>
        </div>

        <div class="nh-feld">
            <input type="hidden" name="<?= $name('fuer_andere') ?>" value="0">
            <label class="nh-check"><input type="checkbox" name="<?= $name('fuer_andere') ?>" value="1" <?= $eintrag->fuer_andere ? 'checked' : '' ?>>
                <span><?= Html::encode($eintrag->getAttributeLabel('fuer_andere')) ?></span></label>
        </div>

        <div class="nh-hinweis nh-feld">
            <?= Html::encode($t('Hilfe unter Nachbarn ist kostenlos. Erstattet werden höchstens Auslagen, bei Fahrten bis 30 Cent pro Kilometer. Dein Eintrag ist {n} Tage sichtbar (bei festem Datum bis zu diesem Tag).', ['n' => $modul->laufzeitTage])) ?>
            <?= Html::a(Html::encode($t('Gut zu wissen')), $space->createUrl('/nachbarnhelfen/index/hinweise')) ?>
        </div>

        <button type="submit" class="btn btn-primary nh-senden"><?= Html::encode($t('Eintrag veröffentlichen')) ?></button>
        <?= Html::endForm() ?>
    </div>
    <?php endif ?>
</div>
