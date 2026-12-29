<?php
/**
 * Teilnehmer in andere Kurse verschieben. Schritt 1: je Kind den neuen Kurs wählen. Schritt 2: je Zielkurs Platz oder
 * Warteliste festlegen, dann verschieben und Eltern informieren (KursController::actionVerschieben).
 *
 * @var \humhub\modules\kurse\models\Kurs $kurs
 * @var \humhub\modules\kurse\models\Kurs[] $ziele
 * @var \humhub\modules\kurse\models\Anmeldung[] $anmeldungen
 * @var array<int,int> $wahl Anmeldung => Zielkurs
 * @var array<int,string> $als Anmeldung => platz|warteliste
 * @var string $nachricht
 * @var int $schritt
 */

use humhub\helpers\Html;
use humhub\modules\kurse\models\Anmeldung;
use humhub\modules\kurse\models\Kurs;

$optionen = [];
foreach ($ziele as $z) {
    $optionen[$z->id] = $z->titel . ' – ' . ($z->status === Kurs::STATUS_ENTWURF ? Yii::t('KurseModule.base', 'Entwurf (nicht sichtbar)') . ', ' : '')
        . Yii::t('KurseModule.base', '{frei} von {plaetze} Plätzen frei', ['frei' => $z->freiePlaetze(), 'plaetze' => $z->plaetze]);
}
$zurListe = $kurs->createUrl('/kurse/kurs/teilnehmer', ['id' => $kurs->id]);
echo $this->render('_stil');
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong><?= Yii::t('KurseModule.base', 'Verschieben: {kurs}', ['kurs' => Html::encode($kurs->titel)]) ?></strong></div>
    <div class="panel-body">
        <p><?= Html::a('<i class="fa fa-arrow-left"></i> ' . Html::encode(Yii::t('KurseModule.base', 'Zur Teilnehmerliste')), $zurListe) ?></p>
        <?php if (!$ziele || !$anmeldungen): ?>
            <p class="text-muted"><?= !$ziele ? Yii::t('KurseModule.base', 'Es gibt keinen anderen Kurs, in den verschoben werden kann.') : Yii::t('KurseModule.base', 'Niemand in dieser Liste.') ?></p>
        <?php elseif ($schritt === 1): ?>
            <p class="help-block"><?= Yii::t('KurseModule.base', 'Wähle bei jedem Kind, das wechseln soll, den neuen Kurs. Im nächsten Schritt legst du fest, wer einen Platz bekommt und wer auf die Warteliste kommt. Erst danach wird verschoben.') ?></p>
            <?= Html::beginForm('', 'post', ['id' => 'verschieben-form']) ?>
            <?= Html::hiddenInput('schritt', 'pruefen') ?>
            <?= Html::hiddenInput('nachricht', $nachricht) ?>
            <?php foreach ($als as $aid => $w): ?><?= Html::hiddenInput("als[$aid]", $w) ?><?php endforeach ?>
            <div class="mb-3">
                <label class="form-label" for="verschieben-alle"><?= Yii::t('KurseModule.base', 'Alle auf einmal einstellen') ?></label>
                <?= Html::dropDownList('', null, ['' => Yii::t('KurseModule.base', '– bleibt in diesem Kurs –')] + $optionen, ['class' => 'form-select', 'id' => 'verschieben-alle']) ?>
            </div>
            <?php foreach ([Anmeldung::STATUS_PLATZ => Yii::t('KurseModule.base', 'Teilnehmer'), Anmeldung::STATUS_WARTELISTE => Yii::t('KurseModule.base', 'Warteliste')] as $status => $label): ?>
                <?php if (!$gruppe = array_filter($anmeldungen, fn($a) => $a->status === $status)) { continue; } ?>
                <h5 class="mt-3"><?= Html::encode($label) ?> (<?= count($gruppe) ?>)</h5>
                <?php foreach ($gruppe as $a): ?>
                    <div class="kurs-zeile">
                        <label class="d-block mb-1" for="ziel-<?= $a->id ?>"><strong><?= Html::encode($a->getKindName()) ?></strong>
                            <span class="text-muted small"><?= Html::encode($a->getAlterText()) ?></span></label>
                        <?= Html::dropDownList("ziel[{$a->id}]", $wahl[$a->id] ?? '', ['' => Yii::t('KurseModule.base', '– bleibt in diesem Kurs –')] + $optionen,
                            ['class' => 'form-select form-select-sm verschieben-ziel', 'id' => 'ziel-' . $a->id]) ?>
                    </div>
                <?php endforeach ?>
            <?php endforeach ?>
            <div class="mt-3">
                <?= Html::submitButton(Html::encode(Yii::t('KurseModule.base', 'Weiter')), ['class' => 'btn btn-primary']) ?>
                <?= Html::a(Html::encode(Yii::t('KurseModule.base', 'Abbrechen')), $zurListe, ['class' => 'btn btn-link']) ?>
            </div>
            <?= Html::endForm() ?>
        <?php else: ?>
            <p class="help-block"><?= Yii::t('KurseModule.base', 'Lege fest, wer im neuen Kurs einen Platz bekommt. Wer auf die Warteliste kommt, steht dort hinter allen, die schon warten.') ?></p>
            <?= Html::beginForm('', 'post', ['id' => 'verschieben-form']) ?>
            <?= Html::hiddenInput('schritt', 'ausfuehren') ?>
            <?php foreach ($ziele as $z): ?>
                <?php
                if (!$gruppe = array_filter($anmeldungen, fn($a) => ($wahl[$a->id] ?? 0) === (int)$z->id)) {
                    continue;
                }
                $frei = $z->freiePlaetze();
                ?>
                <div class="verschieben-ziel-block mb-4" data-frei="<?= $frei ?>">
                    <h5 class="mb-1"><?= $z->getSymbolHtml() . Html::encode($z->titel) ?></h5>
                    <p class="mb-1"><strong><?= Yii::t('KurseModule.base', '{frei} von {plaetze} Plätzen frei', ['frei' => $frei, 'plaetze' => $z->plaetze]) ?></strong>
                        · <?= Yii::t('KurseModule.base', '{n} auf der Warteliste', ['n' => $z->zaehle(Anmeldung::STATUS_WARTELISTE)]) ?>
                        <?php if ($z->status === Kurs::STATUS_ENTWURF): ?> · <?= Yii::t('KurseModule.base', 'Entwurf (nicht sichtbar)') ?><?php endif ?></p>
                    <?= Html::hiddenInput("frei[{$z->id}]", $frei) ?>
                    <?php foreach ($gruppe as $a): ?>
                        <?php
                        $a->populateRelation('kurs', $z); // Alter zum Beginn des neuen Kurses
                        $alter = $a->alterBeiBeginn();
                        $hinweise = [];
                        if ($alter !== null && (($z->alter_min !== null && $alter < (float)$z->alter_min) || ($z->alter_max !== null && $alter >= (float)$z->alter_max + 1))) {
                            $hinweise[] = Yii::t('KurseModule.base', 'Der Kurs ist für Kinder {alter}.', ['alter' => $z->getAlterText()]);
                        }
                        if ($z->nur_mitglieder && !$a->mitglied) {
                            $hinweise[] = Yii::t('KurseModule.base', 'Dieser Kurs ist nur für Vereinsmitglieder.');
                        }
                        if (!$a->email) {
                            $hinweise[] = Yii::t('KurseModule.base', 'Keine E-Mail-Adresse, bitte selbst informieren.');
                        }
                        ?>
                        <div class="kurs-zeile">
                            <?= Html::hiddenInput("ziel[{$a->id}]", $z->id) ?>
                            <div class="d-flex justify-content-between flex-wrap gap-2" role="radiogroup" aria-label="<?= Html::encode($a->getKindName()) ?>">
                                <div><strong><?= Html::encode($a->getKindName()) ?></strong> <span class="text-muted small"><?= Html::encode($a->getAlterText()) ?></span></div>
                                <div class="d-flex gap-3">
                                    <?php foreach ([Anmeldung::STATUS_PLATZ => Yii::t('KurseModule.base', 'Teilnehmer'), Anmeldung::STATUS_WARTELISTE => Yii::t('KurseModule.base', 'Warteliste')] as $wert => $label): ?>
                                        <label class="mb-0"><?= Html::radio("als[{$a->id}]", $als[$a->id] === $wert, ['value' => $wert, 'class' => 'form-check-input verschieben-als']) ?> <?= Html::encode($label) ?></label>
                                    <?php endforeach ?>
                                </div>
                            </div>
                            <?php if ($hinweise): ?><div class="small text-danger"><i class="fa fa-exclamation-triangle"></i> <?= Html::encode(implode(' ', $hinweise)) ?></div><?php endif ?>
                        </div>
                    <?php endforeach ?>
                    <p class="alert alert-warning mt-2 mb-0 verschieben-zuviel" role="status"<?= count(array_filter($gruppe, fn($a) => $als[$a->id] === Anmeldung::STATUS_PLATZ)) > $frei ? '' : ' style="display:none"' ?>><?=
                        Yii::t('KurseModule.base', 'Achtung: Du vergibst mehr Plätze, als frei sind. Der Kurs wird damit überbucht.') ?></p>
                </div>
            <?php endforeach ?>
            <div class="mb-3">
                <label class="form-label" for="nachricht"><?= Yii::t('KurseModule.base', 'Nachricht an die Eltern (freiwillig, z. B. der Grund)') ?></label>
                <?= Html::textarea('nachricht', $nachricht, ['class' => 'form-control', 'rows' => 3, 'id' => 'nachricht', 'maxlength' => 2000]) ?>
                <p class="help-block"><?= Yii::t('KurseModule.base', 'Alle Eltern bekommen eine Mail mit dem neuen Kurs, den Terminen, Platz oder Warteliste und den Zahlungsangaben. Frei gewordene Plätze in diesem Kurs gehen an dessen Warteliste.') ?></p>
            </div>
            <?= Html::submitButton(Html::encode(Yii::t('KurseModule.base', 'Verschieben und Eltern informieren')), ['class' => 'btn btn-primary',
                'data-confirm' => Yii::t('KurseModule.base', 'Jetzt verschieben und die Eltern per Mail informieren?')]) ?>
            <?= Html::submitButton(Html::encode(Yii::t('KurseModule.base', 'Zurück')), ['class' => 'btn btn-light', 'name' => 'zurueck', 'value' => 1]) ?>
            <?= Html::a(Html::encode(Yii::t('KurseModule.base', 'Abbrechen')), $zurListe, ['class' => 'btn btn-link']) ?>
            <?= Html::endForm() ?>
        <?php endif ?>
    </div>
</div>
<?php
$this->registerJs('(function () {
    $("#verschieben-alle").on("change", function () { $(".verschieben-ziel").val(this.value); });
    $(".verschieben-ziel-block").each(function () {
        var $b = $(this);
        $b.on("change", ".verschieben-als", function () {
            $b.find(".verschieben-zuviel").toggle($b.find(".verschieben-als[value=platz]:checked").length > Number($b.data("frei")));
        });
    });
})();');
