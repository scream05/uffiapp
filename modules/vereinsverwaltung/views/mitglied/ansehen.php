<?php
/**
 * @var \humhub\modules\vereinsverwaltung\models\Mitglied $m
 * @var \humhub\modules\vereinsverwaltung\models\Beitragssatz[] $saetze
 * @var bool $ibanZeigen
 * @var \humhub\modules\vereinsverwaltung\models\Versand[] $versand
 */

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Sepa;
use humhub\modules\vereinsverwaltung\models\Forderung;
use humhub\modules\vereinsverwaltung\models\Mitglied;

$c = $this->context;
$d = fn($x) => $x ? date('d.m.Y', strtotime($x)) : '–';
$zeile = fn($k, $w) => $w === null || $w === '' ? '' : '<tr><th style="width:35%">' . Html::encode($k) . '</th><td>' . $w . '</td></tr>';
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· Mitglied Nr. <?= $m->nr ?></span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'mitglied']) ?>
        <div class="d-flex justify-content-between flex-wrap gap-2">
            <h3 class="mt-0"><?= Html::encode($m->getName()) ?> <span class="badge text-bg-<?= $m->status === 'aktiv' ? 'success' : ($m->status === 'antrag' ? 'warning' : 'secondary') ?>"><?= Html::encode(Mitglied::STATUS[$m->status] ?? $m->status) ?></span></h3>
            <div>
                <?php if ($c->rechte->darf('mitglieder.schreiben') && $m->status !== 'geloescht'): ?>
                    <a class="btn btn-primary btn-sm" href="<?= $c->url('mitglied/bearbeiten', ['id' => $m->id]) ?>"><i class="fa fa-pencil"></i> Bearbeiten</a>
                <?php endif ?>
            </div>
        </div>
        <table class="table table-sm">
            <?= $zeile('Mitgliedsart', Html::encode($saetze[$m->art]->bezeichnung ?? $m->art) . (isset($saetze[$m->art]) && !$saetze[$m->art]->stimmrecht ? ' <span class="text-muted">(kein Stimmrecht)</span>' : '')) ?>
            <?= $zeile('vertreten durch', Html::encode($m->vertreten_durch)) ?>
            <?= $zeile('Anschrift', Html::encode(trim($m->strasse . ', ' . $m->plz . ' ' . $m->ort, ', '))) ?>
            <?= $zeile('E-Mail', Html::encode($m->email)) ?>
            <?= $zeile('Telefon', Html::encode($m->telefon)) ?>
            <?= $zeile('Geburtsdatum', $m->geburtsdatum ? $d($m->geburtsdatum) : null) ?>
            <?= $zeile('Konto auf der Plattform', $m->user ? Html::encode($m->user->displayName) : null) ?>
            <?= $zeile('Antrag vom', $m->antrag_am ? $d($m->antrag_am) : null) ?>
            <?= $zeile('Eintritt', $m->eintritt ? $d($m->eintritt) : null) ?>
            <?= $zeile('Ausgeschieden', $m->austritt ? $d($m->austritt) . ' (' . Html::encode(Mitglied::AUSTRITT[$m->austritt_grund] ?? '') . ')' : null) ?>
            <?= $zeile('Jahresbeitrag', Geld::format($m->jahresbeitrag($saetze)) . ($m->beitrag_abweichend !== null ? ' <span class="text-muted">(abweichend)</span>' : '')) ?>
            <?= $zeile('Zahlweise', Html::encode(Mitglied::ZAHLWEISE[$m->zahlweise] ?? '')) ?>
            <?php if ($m->zahlweise === 'lastschrift' && $c->rechte->darf('bank')): ?>
                <?= $zeile('Kontoinhaber/in', Html::encode($m->kontoinhaber)) ?>
                <?= $zeile('IBAN', $ibanZeigen ? Html::encode(Sepa::lesbar($m->iban)) : Html::encode(Sepa::maskiert($m->iban)) . ' <a href="' . $c->url('mitglied/ansehen', ['id' => $m->id, 'iban' => 1]) . '" class="small">anzeigen</a>') ?>
                <?= $zeile('BIC', Html::encode($m->bic)) ?>
                <?= $zeile('Mandat', Html::encode($m->mandat_ref) . ' vom ' . $d($m->mandat_datum) . ($m->mandat_genutzt ? ' (Folgelastschrift)' : ' (nächster Einzug: Erstlastschrift)')) ?>
            <?php elseif ($m->zahlweise === 'lastschrift'): ?>
                <?= $zeile('Lastschrift', $m->lastschriftFaehig() ? 'Mandat liegt vor' : '<span class="text-danger">Angaben unvollständig</span>') ?>
            <?php endif ?>
            <?= $zeile('Interne Bemerkung', nl2br(Html::encode($m->bemerkung))) ?>
        </table>

        <?php if ($c->rechte->darf('beitraege.lesen')): ?>
            <h4>Beiträge</h4>
            <?php if (!$m->forderungen): ?><p class="text-muted">Noch keine.</p><?php else: ?>
                <table class="table table-sm vv-tabelle"><thead><tr><th>Jahr</th><th class="vv-zahl">Betrag</th><th>fällig</th><th>Stand</th></tr></thead><tbody>
                    <?php foreach ($m->forderungen as $f): ?>
                        <tr><td><?= $f->jahr ?></td><td class="vv-zahl"><?= Geld::format($f->betrag) ?></td><td><?= $d($f->faellig) ?></td>
                            <td><?= Html::encode(Forderung::STATUS[$f->status] ?? $f->status) ?><?= $f->bezahlt_am ? ' am ' . $d($f->bezahlt_am) : '' ?><?= $f->mahnstufe ? ' · ' . $f->mahnstufe . '. Erinnerung ' . $d($f->gemahnt_am) : '' ?><?= $f->notiz ? ' · ' . Html::encode($f->notiz) : '' ?></td></tr>
                    <?php endforeach ?>
                </tbody></table>
            <?php endif ?>
        <?php endif ?>

        <?php if ($versand): ?>
            <h4>Versandte Mails</h4>
            <ul class="vv-hinweis">
                <?php foreach ($versand as $v): ?>
                    <li><?= date('d.m.Y H:i', strtotime($v->gesendet_am)) ?> – <?= Html::encode($v->betreff) ?> <?= $v->ok ? '' : '<span class="text-danger">(nicht zugestellt)</span>' ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>

        <?php if (in_array($m->status, ['ausgetreten', 'abgelehnt'], true) && $c->rechte->darf('mitglieder.schreiben')): ?>
            <hr>
            <?= Html::beginForm($c->url('mitglied/loeschen', ['id' => $m->id]), 'post', ['onsubmit' => "return confirm('Name, Anschrift, Kontakt- und Bankdaten dieses ehemaligen Mitglieds endgültig löschen? Nummer und Beitragsbuchungen bleiben für die Kasse erhalten.')"]) ?>
            <button class="btn btn-sm btn-danger"><i class="fa fa-trash"></i> Persönliche Daten löschen</button>
            <span class="vv-hinweis">Nach dem Ausscheiden, sobald nichts mehr offen ist (Löschkonzept: <?= (int)$c->verein->get('loeschen_nach_jahren') ?> Jahre).</span>
            <?= Html::endForm() ?>
        <?php endif ?>
    </div>
</div>
