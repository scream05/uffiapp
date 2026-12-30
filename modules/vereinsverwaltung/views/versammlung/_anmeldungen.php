<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Versammlung $v
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung[] $anmeldungen
 * @var \humhub\modules\vereinsverwaltung\models\Anmeldung $neu
 * @var bool $schreiben
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\models\Anmeldung;

$c = $this->context;
$personen = array_sum(array_map(fn($a) => $a->personen(), $anmeldungen));
$begleitung = $personen - count($anmeldungen);
$namen = array_count_values(array_map(fn($a) => mb_strtolower($a->getListenName()), $anmeldungen));
$gesperrt = $v->anmeldungGesperrt();
?>
<h4 class="mt-4" id="anmeldungen">Anmeldungen</h4>
<?php if (!$v->anmeldung_aktiv && !$anmeldungen): ?>
    <p class="vv-hinweis">Die Anmeldung per Link ist für diese Sitzung aus.<?= $schreiben ? ' Einschalten unter ' . Html::a('Bearbeiten', $c->url('versammlung/bearbeiten', ['id' => $v->id])) . '.' : '' ?></p>
<?php else: ?>
    <p class="fs-5 mb-1"><strong><?= $personen ?> Person<?= $personen === 1 ? '' : 'en' ?></strong>
        <span class="text-muted fs-6">(<?= count($anmeldungen) ?> Anmeldung<?= count($anmeldungen) === 1 ? '' : 'en' ?><?= $begleitung ? ", davon $begleitung Begleitperson" . ($begleitung === 1 ? '' : 'en') : '' ?><?= $v->anmeldung_max ? ' · Höchstzahl ' . (int)$v->anmeldung_max : '' ?>)</span></p>
    <?php if ($v->anmeldung_aktiv && $v->anmeldeUrl()): ?>
        <p class="mb-1">
            <?php if ($gesperrt === null): ?>
                <span class="badge text-bg-success">Anmeldung offen</span> bis <?= date('d.m.Y, H:i', strtotime($v->anmeldeschluss())) ?> Uhr
            <?php else: ?>
                <span class="badge text-bg-secondary">geschlossen</span> <?= Html::encode($gesperrt) ?>
            <?php endif ?>
        </p>
        <div class="input-group mb-2" style="max-width:44rem">
            <input type="text" class="form-control" readonly value="<?= Html::encode($v->anmeldeUrl()) ?>" id="vv-anmeldelink" onclick="this.select()">
            <button type="button" class="btn btn-light vv-link-kopieren"><i class="fa fa-clipboard"></i> <span>Kopieren</span></button>
            <button type="button" class="btn btn-light vv-link-teilen" hidden><i class="fa fa-share-alt"></i> Teilen</button>
            <a class="btn btn-light" href="<?= Html::encode($v->anmeldeUrl()) ?>" target="_blank" rel="noopener" data-pjax-prevent>Öffnen</a>
        </div>
        <p class="vv-hinweis text-danger" id="vv-kopierhinweis" role="status" hidden>Der Browser lässt das Kopieren nicht zu. Der Link ist markiert: gedrückt halten (oder Strg+C) und „Kopieren“ wählen.</p>
        <?php $this->registerJs(<<<'JS'
(function () {
    // Handler nur einmal binden (Seitenwechsel per PJAX), Teilen nur zeigen, wenn das Gerät es kann
    if (navigator.share) $('.vv-link-teilen').prop('hidden', false);
    if (window.vvLinkKopieren) return;
    window.vvLinkKopieren = true;
    $(document).on('click', '.vv-link-kopieren', function () {
        var $text = $(this).find('span'), feld = document.getElementById('vv-anmeldelink'), ok = false;
        var melden = function (geklappt) {
            $('#vv-kopierhinweis').prop('hidden', geklappt);
            if (geklappt) {
                $text.text('Kopiert ✓');
                setTimeout(function () { $text.text('Kopieren'); }, 2500);
            } else {
                feld.focus();
                feld.setSelectionRange(0, feld.value.length);
            }
        };
        // Zuerst der alte Weg: läuft sofort im Klick und auch dort, wo die Zwischenablage-Schnittstelle gesperrt ist
        feld.focus();
        feld.setSelectionRange(0, feld.value.length);
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        if (ok) return melden(true);
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(feld.value).then(function () { melden(true); }, function () { melden(false); });
        } else {
            melden(false);
        }
    });
    $(document).on('click', '.vv-link-teilen', function () {
        navigator.share({url: document.getElementById('vv-anmeldelink').value}).catch(function () {});
    });
})();
JS) ?>
        <p class="vv-hinweis">Diesen Link per Mail, Messenger oder Aushang weitergeben. In der Vorlage der Einladungsmail steht er schon, dort lässt er sich auch entfernen.</p>
    <?php elseif (!$v->anmeldung_aktiv): ?>
        <p class="vv-hinweis">Die Anmeldung per Link ist aus; neue Anmeldungen nur von Hand.</p>
    <?php endif ?>

    <?php if ($anmeldungen): ?>
        <table class="table table-sm">
            <thead><tr><th>Name</th><th>Vorname</th><th class="text-end">Begleitung</th><th>E-Mail</th><th>angemeldet</th><?= $schreiben ? '<th></th>' : '' ?></tr></thead>
            <tbody>
            <?php foreach ($anmeldungen as $a): ?>
                <tr>
                    <td><?= Html::encode($a->nachname) ?><?= $namen[mb_strtolower($a->getListenName())] > 1 ? ' <span class="badge bg-warning text-dark" title="Zwei Personen mit gleichem Namen oder doppelt angemeldet? Bitte prüfen.">Name mehrfach</span>' : '' ?></td>
                    <td><?= Html::encode($a->vorname) ?></td>
                    <td class="text-end"><?= (int)$a->begleitung ?: '–' ?></td>
                    <td><?= Html::encode((string)$a->email) ?></td>
                    <td class="small text-muted"><?= date('d.m. H:i', strtotime($a->created_at)) ?><?= $a->quelle === 'hand' ? ' · von Hand' : '' ?></td>
                    <?php if ($schreiben): ?>
                        <td class="text-end"><?= Html::beginForm($c->url('versammlung/anmeldung-loeschen', ['id' => $v->id, 'anmeldung' => $a->id]), 'post', ['class' => 'd-inline', 'onsubmit' => "return confirm('Anmeldung von " . Html::encode(addslashes($a->getName())) . " löschen?')"]) ?>
                            <button class="btn btn-sm btn-link text-danger p-0" title="Löschen"><i class="fa fa-trash"></i></button><?= Html::endForm() ?></td>
                    <?php endif ?>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/druck', ['id' => $v->id, 'was' => 'anmeldungen']) ?>" target="_blank" data-pjax-prevent><i class="fa fa-print"></i> Liste drucken</a>
            <a class="btn btn-sm btn-light" href="<?= $c->url('versammlung/druck', ['id' => $v->id, 'was' => 'csv']) ?>" data-pjax-prevent><i class="fa fa-download"></i> CSV (Excel)</a>
        </div>
    <?php endif ?>

    <?php if ($schreiben): ?>
        <details class="mb-2"><summary>Anmeldung von Hand eintragen (z. B. nach Anruf)</summary>
            <?= Html::beginForm($c->url('versammlung/anmeldung-hand', ['id' => $v->id]), 'post', ['class' => 'row g-2 mt-1 align-items-end']) ?>
            <div class="col-sm-3"><label class="form-label small">Vorname</label><?= Html::textInput('Anmeldung[vorname]', '', ['class' => 'form-control form-control-sm', 'required' => true, 'maxlength' => 100]) ?></div>
            <div class="col-sm-3"><label class="form-label small">Name</label><?= Html::textInput('Anmeldung[nachname]', '', ['class' => 'form-control form-control-sm', 'required' => true, 'maxlength' => 100]) ?></div>
            <div class="col-sm-2"><label class="form-label small">Begleitung</label><input type="number" name="Anmeldung[begleitung]" value="0" min="0" max="<?= Anmeldung::MAX_BEGLEITUNG ?>" class="form-control form-control-sm"></div>
            <div class="col-sm-3"><label class="form-label small">E-Mail (freiwillig)</label><input type="email" name="Anmeldung[email]" class="form-control form-control-sm" maxlength="255"></div>
            <div class="col-sm-1"><button class="btn btn-sm btn-primary w-100">Eintragen</button></div>
            <?= Html::endForm() ?>
            <p class="vv-hinweis mt-1 mb-0">Von Hand Eingetragene bekommen keine Mail.</p>
        </details>
        <?php if ($v->anmeldung_aktiv): ?>
            <?= Html::beginForm($c->url('versammlung/anmeldelink-neu', ['id' => $v->id]), 'post', ['class' => 'd-inline', 'onsubmit' => "return confirm('Neuen Link erzeugen? Der bisherige Link funktioniert dann nicht mehr – auch nicht der in schon verschickten Einladungen.')"]) ?>
            <button class="btn btn-sm btn-link p-0">Neuen Anmeldelink erzeugen (alten ungültig machen)</button>
            <?= Html::endForm() ?>
        <?php endif ?>
    <?php endif ?>
    <p class="vv-hinweis mt-2">Anmeldungen werden <?= Anmeldung::LOESCHEN_NACH_TAGEN ?> Tage nach der Sitzung automatisch gelöscht.</p>
<?php endif ?>
