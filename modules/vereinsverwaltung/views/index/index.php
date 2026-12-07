<?php

use humhub\helpers\Html;
use humhub\modules\vereinsverwaltung\components\Geld;

$c = $this->context;
$v = $c->verein;
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Vereinsverwaltung</strong> <span class="text-muted">· <?= Html::encode($v->get('name')) ?></span></div>
    <div class="panel-body">
        <?= $this->render('/_/tabs', ['aktiv' => 'index']) ?>

        <?php if ($keineRollen): ?>
            <div class="alert alert-info">
                <strong>Erster Schritt:</strong> Unter „Einstellungen“ die Rollen vergeben (Vorsitz, Schatzmeister/in, Schriftführung, Beisitz, Kassenprüfung)
                und die Vereinsdaten eintragen. Wer Mitglieder, Beiträge oder die Kasse sieht, hängt allein von diesen Rollen ab –
                auch Administratoren sehen ohne Rolle keine Mitgliederdaten.
            </div>
        <?php elseif ($ohneRolle): ?>
            <div class="alert alert-info">Du hast im Verein keine Rolle und kannst nur Rollen vergeben (Einstellungen).</div>
        <?php else: ?>
            <p class="vv-hinweis">Deine Rolle: <?= Html::encode($rollen) ?></p>
        <?php endif ?>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <?php if (isset($mitglieder)):
                $summe = array_sum(array_column($mitglieder, 'n')); ?>
                <div class="vv-kachel"><div class="vv-hinweis">Mitglieder</div><div class="gross"><?= $summe ?></div>
                    <?php if ($antraege): ?><div><a href="<?= $c->url('mitglied/index', ['status' => 'antrag']) ?>"><?= $antraege ?> offene Anträge</a></div><?php endif ?>
                </div>
            <?php endif ?>
            <?php if (isset($saldo)): ?>
                <div class="vv-kachel"><div class="vv-hinweis">Kassenstand heute</div><div class="gross"><?= Geld::format($saldo['bank'] + $saldo['bar']) ?></div>
                    <div class="vv-hinweis">Bank <?= Geld::format($saldo['bank']) ?> · Bar <?= Geld::format($saldo['bar']) ?></div></div>
            <?php endif ?>
            <?php if (isset($offenSumme)): ?>
                <div class="vv-kachel"><div class="vv-hinweis">Offene Beiträge</div><div class="gross"><?= Geld::format($offenSumme) ?></div>
                    <?php if ($ueberfaellig): ?><div class="vv-minus"><?= $ueberfaellig ?> überfällig</div><?php endif ?></div>
            <?php endif ?>
        </div>

        <h4>Zu erledigen</h4>
        <ul>
            <?php $nichts = true;
            if (!empty($sepaFehlt)): $nichts = false; ?>
                <li>Für den Lastschrifteinzug fehlen noch: <?= Html::encode(implode(', ', $sepaFehlt)) ?> (Einstellungen). Die Gläubiger-ID gibt es kostenlos bei der Bundesbank, sobald der Verein eingetragen ist.</li>
            <?php endif;
            if (isset($beitraegeAngelegt) && !$beitraegeAngelegt && !empty($mitglieder)): $nichts = false; ?>
                <li>Die Beiträge für <?= $jahr ?> sind noch nicht angelegt (<a href="<?= $c->url('beitrag/index', ['jahr' => $jahr]) ?>">Beiträge</a>).</li>
            <?php endif;
            if (!empty($ueberfaellig)): $nichts = false; ?>
                <li><?= $ueberfaellig ?> Beiträge sind überfällig – Erinnerung schicken (<a href="<?= $c->url('beitrag/index', ['status' => 'offen']) ?>">Beiträge</a>).</li>
            <?php endif;
            if (!empty($protokolleOffen)): $nichts = false; ?>
                <li><?= $protokolleOffen ?> Protokoll(e) noch nicht freigegeben (<a href="<?= $c->url('versammlung/index') ?>">Versammlungen</a>).</li>
            <?php endif;
            if (isset($letzteMv) && (!$letzteMv || $letzteMv < date('Y-m-d', strtotime('-11 months'))) && !empty($mitglieder)): $nichts = false; ?>
                <li>Die ordentliche Mitgliederversammlung findet einmal im Jahr statt (§ 11 Abs. 1). Einladung spätestens <?= (int)$v->get('mv_frist_tage') ?> Tage vorher in Textform.</li>
            <?php endif;
            if (!empty($zuLoeschen)): $nichts = false; ?>
                <li><?= $zuLoeschen ?> ehemalige Mitglieder sind länger als <?= (int)$v->get('loeschen_nach_jahren') ?> Jahre ausgeschieden – Daten löschen (<a href="<?= $c->url('mitglied/index', ['status' => 'ausgetreten']) ?>">Mitglieder</a>).</li>
            <?php endif;
            if ($nichts): ?>
                <li class="text-muted">Nichts offen.</li>
            <?php endif ?>
        </ul>

        <?php if (isset($termine)): ?>
            <h4>Nächste Termine</h4>
            <?php if (!$termine): ?><p class="text-muted">Keine geplant.</p><?php endif ?>
            <ul>
                <?php foreach ($termine as $t): ?>
                    <li><a href="<?= $c->url('versammlung/ansehen', ['id' => $t->id]) ?>"><?= Html::encode($t->titel) ?></a> – <?= Html::encode($t->zeitText()) ?>
                        <?= $t->eingeladen_am ? '<span class="badge text-bg-success">eingeladen</span>' : '<span class="badge text-bg-warning">noch nicht eingeladen</span>' ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </div>
</div>
