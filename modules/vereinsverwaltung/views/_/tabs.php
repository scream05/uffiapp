<?php
/**
 * Reiter der Vereinsverwaltung + Meldungen
 * @var \humhub\modules\vereinsverwaltung\components\BaseController $c
 * @var string $aktiv
 */

use humhub\helpers\Html;

$c = $this->context;
$r = $c->rechte;
$reiter = [
    'index' => ['Übersicht', 'uebersicht'],
    'mitglied' => ['Mitglieder', 'mitglieder.lesen'],
    'beitrag' => ['Beiträge', 'beitraege.lesen'],
    'kasse' => ['Kasse', 'kasse.lesen'],
    'versammlung' => ['Versammlungen', 'versammlung.lesen'],
    'einstellungen' => ['Einstellungen', null],
];
?>
<style>
    .vv-tabs { display:flex; flex-wrap:wrap; gap:.25rem; margin-bottom:1rem; border-bottom:1px solid var(--bs-border-color, #ddd); }
    .vv-tabs a { padding:.5rem .85rem; border-radius:.4rem .4rem 0 0; text-decoration:none; color:inherit; }
    .vv-tabs a.aktiv { background:var(--bs-primary, #2b6cb0); color:#fff; }
    .vv-zahl { font-variant-numeric: tabular-nums; text-align:right; white-space:nowrap; }
    .vv-kachel { border:1px solid var(--bs-border-color, #ddd); border-radius:.5rem; padding:.75rem 1rem; min-width:10rem; flex:1; }
    .vv-kachel .gross { font-size:1.5rem; font-weight:600; }
    .vv-tabelle td, .vv-tabelle th { vertical-align: middle; }
    .vv-hinweis { font-size:.9em; color: var(--bs-secondary-color, #666); }
    .vv-form .row > * { margin-bottom:.6rem; }
    .vv-minus { color:#b42318; }
</style>
<nav class="vv-tabs">
    <?php foreach ($reiter as $id => [$name, $recht]):
        if ($recht === null ? !($r->darf('einstellungen') || $r->rollenVergeben()) : !$r->darf($recht)) {
            continue;
        } ?>
        <a href="<?= $c->url($id . '/index') ?>" class="<?= $aktiv === $id ? 'aktiv' : '' ?>"><?= Html::encode($name) ?></a>
    <?php endforeach ?>
</nav>
<?php foreach (['vv-ok' => 'success', 'vv-fehler' => 'danger'] as $k => $farbe):
    if ($m = Yii::$app->session->getFlash($k)): ?>
        <div class="alert alert-<?= $farbe ?>"><?= nl2br(Html::encode($m)) ?></div>
    <?php endif;
endforeach ?>
