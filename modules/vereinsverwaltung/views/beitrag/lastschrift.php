<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Forderung[] $kandidaten
 * @var string $vorschlag
 * @var int $vorab
 * @var string[] $sepaFehlt
 * @var int $ohneMandat
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;

$c = $this->context;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Lastschrift vorbereiten</span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'beitrag']) ?>
        <?php if ($sepaFehlt): ?>
            <div class="alert alert-warning">Bevor eine Datei für die Bank entstehen kann, fehlt in den Einstellungen: <?= Html::encode(implode(', ', $sepaFehlt)) ?>.</div>
        <?php endif ?>
        <ol class="vv-hinweis">
            <li>Beiträge auswählen und Einzugsdatum festlegen. Die Mitglieder bekommen eine Vorabinformation (Betrag, Datum, Mandatsreferenz, Gläubiger-ID) – Frist laut Einstellungen <?= $vorab ?> Tage.</li>
            <li>Die XML-Datei (pain.008, SEPA-Basislastschrift) im Online-Banking des Vereinskontos hochladen. Die Bank muss den Lastschrifteinzug freigeschaltet haben (Inkassovereinbarung).</li>
            <li>Nach der Gutschrift auf dem Konto „gutgeschrieben – buchen“ klicken: Das erzeugt eine Sammelbuchung im Kassenbuch und setzt die Beiträge auf bezahlt.</li>
        </ol>
        <?php if ($ohneMandat): ?>
            <div class="alert alert-info"><?= $ohneMandat ?> offene<?= $ohneMandat === 1 ? 'r Beitrag' : ' Beiträge' ?> von Mitgliedern mit Zahlweise Lastschrift, aber ohne vollständige Bankdaten (IBAN, Kontoinhaber, Mandatsdatum) – die werden hier nicht eingezogen. Daten beim Mitglied ergänzen oder per Überweisung abrechnen.</div>
        <?php endif ?>
        <?php if (!$kandidaten): ?>
            <p class="text-muted">Keine offenen Beiträge von Mitgliedern mit vollständigem Lastschriftmandat.</p>
        <?php else: ?>
            <?= Html::beginForm() ?>
            <table class="table table-sm vv-tabelle">
                <thead><tr><th><input type="checkbox" checked onclick="document.querySelectorAll('.vv-ls').forEach(e => e.checked = this.checked)"></th><th>Jahr</th><th>Nr.</th><th>Mitglied</th><th class="vv-zahl">Betrag</th><th>Art</th><th>E-Mail</th></tr></thead>
                <tbody>
                <?php foreach ($kandidaten as $f): $m = $f->mitglied; ?>
                    <tr><td><input type="checkbox" class="vv-ls" name="ids[]" value="<?= $f->id ?>" checked></td><td><?= $f->jahr ?></td><td><?= $m->nr ?></td>
                        <td><?= Html::encode($m->getListenName()) ?></td><td class="vv-zahl"><?= Geld::format($f->betrag) ?></td>
                        <td><?= $m->mandat_genutzt ? 'Folge' : 'Erst' ?></td><td><?= $m->email ? '✓' : '<span class="text-warning">fehlt</span>' ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
            <div class="row g-2 align-items-end">
                <div class="col-auto"><label class="form-label" for="vv-einzug">Einzug am (Werktag)</label>
                    <input type="date" id="vv-einzug" name="einzug_am" value="<?= Html::encode($vorschlag) ?>" min="<?= date('Y-m-d', strtotime('+2 days')) ?>" class="form-control"></div>
                <div class="col-auto"><div class="form-check mb-2"><input type="checkbox" class="form-check-input" id="vv-vorab" name="vorab" value="1" checked>
                        <label class="form-check-label" for="vv-vorab">Vorabinformation jetzt per Mail senden</label></div></div>
                <div class="col-auto"><button class="btn btn-primary" <?= $sepaFehlt ? 'disabled' : '' ?>>Einzug vorbereiten</button></div>
            </div>
            <?= Html::endForm() ?>
        <?php endif ?>
    </div>
</div>
