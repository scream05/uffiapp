<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Mitglied $m
 * @var bool $neu
 * @var bool $bank
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 * @var \humhub\modules\user\models\User[] $konten
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Sepa;
use humhub\modules\vereinsverwaltung\models\Mitglied;

$c = $this->context;
$feld = function (string $a, string $typ = 'text', array $opt = []) use ($m) {
    $wert = array_key_exists('value', $opt) ? $opt['value'] : $m->$a;
    unset($opt['value']);
    $id = 'vv-' . $a;
    $h = '<label class="form-label" for="' . $id . '">' . Html::encode($m->getAttributeLabel($a)) . '</label>';
    $o = array_merge(['class' => 'form-control' . ($m->hasErrors($a) ? ' is-invalid' : ''), 'id' => $id], $opt);
    $h .= $typ === 'textarea' ? Html::textarea("Mitglied[$a]", $wert, $o + ['rows' => 3]) : Html::input($typ, "Mitglied[$a]", $wert, $o);
    if ($m->hasErrors($a)) {
        $h .= '<div class="invalid-feedback d-block">' . Html::encode($m->getFirstError($a)) . '</div>';
    }
    return $h;
};
$auswahl = function (string $a, array $liste, array $opt = []) use ($m) {
    $h = '<label class="form-label" for="vv-' . $a . '">' . Html::encode($m->getAttributeLabel($a)) . '</label>';
    $h .= Html::dropDownList("Mitglied[$a]", $m->$a, $liste, array_merge(['class' => 'form-select' . ($m->hasErrors($a) ? ' is-invalid' : ''), 'id' => 'vv-' . $a], $opt));
    if ($m->hasErrors($a)) {
        $h .= '<div class="invalid-feedback d-block">' . Html::encode($m->getFirstError($a)) . '</div>';
    }
    return $h;
};
$arten = [];
foreach ($saetze as $s) {
    $arten[$s->art] = $s->bezeichnung . ' – ' . ($s->mindestbetrag ? 'ab ' : '') . Geld::format($s->betrag);
}
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· <?= $neu ? 'Mitglied aufnehmen' : 'Mitglied Nr. ' . $m->nr . ' bearbeiten' ?></span></div>
    <div class="panel-body vv-form">
        <?= $this->render('/_/tabs', ['aktiv' => 'mitglied']) ?>
        <?php if ($m->hasErrors()): ?><div class="alert alert-danger">Bitte die markierten Felder prüfen.</div><?php endif ?>
        <?= Html::beginForm('', 'post', ['autocomplete' => 'off']) ?>
        <h4>Mitgliedschaft</h4>
        <div class="row">
            <div class="col-md-4"><?= $auswahl('status', Mitglied::STATUS) ?></div>
            <div class="col-md-8"><?= $auswahl('art', $arten) ?></div>
            <div class="col-md-4"><?= $feld('antrag_am', 'date') ?></div>
            <div class="col-md-4"><?= $feld('eintritt', 'date') ?></div>
            <div class="col-md-4"><?= $feld('beitragEuro', 'text', ['inputmode' => 'decimal', 'placeholder' => 'z. B. 50,00']) ?></div>
            <div class="col-md-4"><?= $feld('austritt', 'date') ?></div>
            <div class="col-md-4"><?= $auswahl('austritt_grund', ['' => '–'] + Mitglied::AUSTRITT) ?></div>
        </div>
        <p class="vv-hinweis">Aufnahme: Der Vorstand entscheidet (§ 5 Abs. 4). Bis dahin Status „Antrag“. Austritt nur zum Monatsende (§ 6 Abs. 2).</p>

        <h4>Person / Organisation</h4>
        <div class="row">
            <div class="col-md-6"><?= $feld('vorname') ?></div>
            <div class="col-md-6"><?= $feld('nachname') ?></div>
            <div class="col-md-6"><?= $feld('organisation') ?></div>
            <div class="col-md-6"><?= $feld('vertreten_durch') ?></div>
            <div class="col-md-6"><?= $feld('strasse') ?></div>
            <div class="col-md-2"><?= $feld('plz', 'text', ['inputmode' => 'numeric']) ?></div>
            <div class="col-md-4"><?= $feld('ort') ?></div>
            <div class="col-md-6"><?= $feld('email', 'email') ?></div>
            <div class="col-md-3"><?= $feld('telefon', 'tel') ?></div>
            <div class="col-md-3"><?= $feld('geburtsdatum', 'date') ?></div>
            <div class="col-md-6"><?= $auswahl('user_id', ['' => '– kein Konto verknüpft –'] + array_combine(array_map(fn($u) => $u->id, $konten), array_map(fn($u) => $u->displayName, $konten))) ?>
                <div class="vv-hinweis">Nur Mitglieder dieses Spaces. Die Verknüpfung ist rein informativ.</div></div>
        </div>

        <?php if ($bank): ?>
            <h4>Beitragszahlung</h4>
            <div class="row">
                <div class="col-md-4"><?= $auswahl('zahlweise', Mitglied::ZAHLWEISE) ?></div>
                <div class="col-md-8"><?= $feld('kontoinhaber') ?></div>
                <div class="col-md-6"><?= $feld('iban', 'text', ['value' => $m->hasErrors('iban') || $neu ? $m->iban : '', 'placeholder' => $neu ? 'DE…' : ($m->iban ? Sepa::maskiert($m->iban) . ' – leer lassen = unverändert' : 'DE…'), 'spellcheck' => 'false']) ?></div>
                <div class="col-md-6"><?= $feld('bic') ?></div>
                <div class="col-md-6"><?= $feld('mandat_ref', 'text', ['placeholder' => 'leer = MITGLIED-' . ($m->nr ?: 'Nr.')]) ?></div>
                <div class="col-md-6"><?= $feld('mandat_datum', 'date') ?></div>
            </div>
            <p class="vv-hinweis">Bankdaten sind freiwillig und können später ergänzt werden – ohne IBAN, Kontoinhaber und Mandatsdatum wird das Mitglied beim Lastschrifteinzug übersprungen. Das unterschriebene Mandat (Papier oder PDF) aufbewahren – bis 14 Monate nach der letzten Lastschrift. Neue IBAN oder Mandatsreferenz ⇒ nächster Einzug als Erstlastschrift.</p>
        <?php else: ?>
            <p class="vv-hinweis">Zahlweise und Bankdaten pflegen nur Schatzmeister/in und Vorsitz.</p>
        <?php endif ?>

        <h4>Intern</h4>
        <?= $feld('bemerkung', 'textarea') ?>
        <p class="vv-hinweis">Keine Gesundheits- oder sonstigen sensiblen Angaben eintragen.</p>
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary">Speichern</button>
            <a class="btn btn-light" href="<?= $neu ? $c->url('mitglied/index') : $c->url('mitglied/ansehen', ['id' => $m->id]) ?>">Abbrechen</a>
        </div>
        <?= Html::endForm() ?>
    </div>
</div>
