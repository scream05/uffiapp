<?php
/**
 * @var \humhub\modules\nachbarn\Module $modul
 * @var \humhub\modules\space\models\Space $space
 * @var string $gemeinde
 * @var string $art
 * @var int $seite
 * @var \humhub\modules\nachbarn\models\Eintrag[] $eintraege
 * @var bool $weitere
 * @var \humhub\modules\nachbarn\models\Eintrag[] $termine
 * @var int|null $letzterAbruf
 * @var bool $veraltet
 */

use humhub\helpers\Html;
use humhub\modules\nachbarn\Module;

$t = fn(string $text, array $p = []) => Yii::t('NachbarnModule.base', $text, $p);
$f = Yii::$app->formatter;
$url = fn(array $p = []) => $space->createUrl('/nachbarn/index/index', array_filter($p + ['gemeinde' => $gemeinde, 'art' => $art]));
$farbe = fn(string $slug) => 'nb-' . ($modul->gemeinden[$slug][2] ?? 'blau');
$name = fn(string $slug) => $modul->gemeinden[$slug][0] ?? $slug;
$zeit = fn(?string $d) => $d ? strtotime($d) : null;
$terminText = function ($e) use ($f, $t, $zeit) {
    $b = $zeit($e->beginn);
    $n = $zeit($e->ende);
    $ganztags = date('H:i', $b) === '00:00';
    if ($n && date('Y-m-d', $n) !== date('Y-m-d', $b)) {
        // Anfangstag steht schon daneben (Datumskästchen bzw. Spalte links)
        return $ganztags ? $t('bis {bis}', ['bis' => $f->asDate($n, 'EEE d.M.')])
            : $t('{von} Uhr bis {bis}', ['von' => date('H:i', $b), 'bis' => $f->asDate($n, 'EEE d.M.')]);
    }
    if ($ganztags) {
        return $t('ganztägig');
    }
    return $n && $n > $b ? $t('{von} bis {bis} Uhr', ['von' => date('H:i', $b), 'bis' => date('H:i', $n)]) : $t('{von} Uhr', ['von' => date('H:i', $b)]);
};
?>
<?= $this->render('_stil') ?>
<div class="nb">
    <div class="nb-kopf">
        <p><?= $t('Neuigkeiten und Termine aus {orte}, automatisch übernommen aus Heimat-Info. Den ganzen Beitrag liest du beim Original.', [
                'orte' => Html::encode(implode(' ' . $t('und') . ' ', array_column($modul->gemeinden, 0)))]) ?></p>
    </div>

    <?php if ($letzterAbruf === null): ?>
        <div class="alert alert-info"><?= $t('Die Beiträge werden gerade zum ersten Mal abgerufen. Schau bitte gleich noch einmal vorbei.') ?></div>
    <?php elseif ($veraltet): ?>
        <div class="alert alert-warning"><?= $t('Heimat-Info war zuletzt nicht erreichbar. Stand: {zeit}', ['zeit' => $f->asDatetime($letzterAbruf, 'dd.MM.yyyy HH:mm')]) ?></div>
    <?php endif ?>

    <ul class="nb-reiter" role="list" aria-label="<?= Html::encode($t('Filter')) ?>">
        <li><a href="<?= Html::encode($url(['gemeinde' => null])) ?>" class="<?= $gemeinde === '' ? 'aktiv' : '' ?>" <?= $gemeinde === '' ? 'aria-current="page"' : '' ?>><?= $t('Alle Gemeinden') ?></a></li>
        <?php foreach ($modul->gemeinden as $slug => [$gName]): ?>
            <li><a href="<?= Html::encode($url(['gemeinde' => $slug])) ?>" class="<?= $gemeinde === $slug ? 'aktiv' : '' ?>" <?= $gemeinde === $slug ? 'aria-current="page"' : '' ?>><?= Html::encode($gName) ?></a></li>
        <?php endforeach ?>
        <li class="nb-trenner" aria-hidden="true"></li>
        <li><a href="<?= Html::encode($url(['art' => null])) ?>" class="nb-art <?= $art === '' ? 'aktiv' : '' ?>"><?= $t('Alles') ?></a></li>
        <?php foreach (Module::ARTEN as $a): ?>
            <li><a href="<?= Html::encode($url(['art' => $a])) ?>" class="nb-art <?= $art === $a ? 'aktiv' : '' ?>" <?= $art === $a ? 'aria-current="page"' : '' ?>><?= Html::encode(Module::artText($a)) ?></a></li>
        <?php endforeach ?>
    </ul>

    <div class="nb-raster">
        <div class="nb-strom">
            <?php if ($eintraege === []): ?>
                <div class="nb-karte nb-leer"><?= $art === 'termin' ? $t('Keine kommenden Termine.') : $t('Hier gibt es gerade nichts.') ?></div>
            <?php endif ?>
            <?php foreach ($eintraege as $e):
                $warnung = $e->art === 'warnung' && strtotime($e->erstellt) > time() - 3 * 86400;
                $dok = $e->dokumente(); ?>
                <?php if ($e->istTermin()): $b = $zeit($e->beginn); ?>
                    <article class="nb-karte nb-termin <?= $warnung ? 'nb-warnung' : '' ?>">
                        <div class="nb-datum" aria-hidden="true"><span><?= Html::encode(rtrim($f->asDate($b, 'EEE'), '.')) ?></span><strong><?= date('j', $b) ?></strong><span><?= Html::encode(rtrim($f->asDate($b, 'MMM'), '.')) ?></span></div>
                        <div>
                            <div class="nb-meta"><span class="nb-marke <?= $farbe($e->gemeinde) ?>"><?= Html::encode($name($e->gemeinde)) ?></span><span><?= $t('Termin') ?><?= $e->absender ? ' · ' . Html::encode($e->absender) : '' ?></span></div>
                            <h2><?= Html::encode($e->titel) ?></h2>
                            <p><span class="sr-only"><?= Html::encode($f->asDate($b, 'EEEE, d. MMMM yyyy')) ?>, </span><?= Html::encode($terminText($e)) ?><?= $e->ort ? ' · ' . Html::encode($e->ort) : '' ?></p>
                            <div class="nb-links">
                                <a href="<?= Html::encode($space->createUrl('/nachbarn/index/ics', ['id' => $e->id])) ?>" data-pjax-prevent><?= $t('In meinen Kalender') ?></a>
                                <?php foreach ($dok as $d): ?><a href="<?= Html::encode($d['url']) ?>" target="_blank" rel="noopener"><?= $t('Anhang (PDF)') ?></a><?php endforeach ?>
                                <a href="<?= Html::encode($e->originalUrl()) ?>" target="_blank" rel="noopener"><?= $t('Weiterlesen bei Heimat-Info') ?> ↗</a>
                            </div>
                        </div>
                    </article>
                <?php else: ?>
                    <article class="nb-karte <?= $warnung ? 'nb-warnung' : '' ?>">
                        <div class="nb-meta">
                            <?php if ($e->art === 'warnung'): ?><span class="nb-marke nb-rot"><?= $t('Warnung') ?></span><?php endif ?>
                            <span class="nb-marke <?= $farbe($e->gemeinde) ?>"><?= Html::encode($name($e->gemeinde)) ?></span>
                            <span><?= Html::encode(implode(' · ', array_filter([$e->absender, $f->asDate(strtotime($e->erstellt), 'dd.MM.yyyy')]))) ?></span>
                        </div>
                        <h2><?= Html::encode($e->titel) ?></h2>
                        <?php if ($e->anriss && $e->art !== 'mitteilungsblatt'): ?><p><?= Html::encode($e->anriss) ?></p><?php endif ?>
                        <div class="nb-links">
                            <?php foreach ($dok as $i => $d): ?><a href="<?= Html::encode($d['url']) ?>" target="_blank" rel="noopener"><?= $e->art === 'mitteilungsblatt' && $i === 0 ? $t('Mitteilungsblatt öffnen (PDF)') : $t('Anhang (PDF)') ?></a><?php endforeach ?>
                            <a href="<?= Html::encode($e->originalUrl()) ?>" target="_blank" rel="noopener"><?= $t('Weiterlesen bei Heimat-Info') ?> ↗</a>
                        </div>
                    </article>
                <?php endif ?>
            <?php endforeach ?>
            <?php if ($weitere): ?>
                <a class="btn btn-default nb-mehr" href="<?= Html::encode($url(['seite' => $seite + 1])) ?>"><?= $art === 'termin' ? $t('Weitere Termine') : $t('Ältere Beiträge') ?></a>
            <?php endif ?>
        </div>

        <aside class="nb-seite">
            <section class="nb-kasten">
                <h2><?= $t('Termine in der Nachbarschaft') ?></h2>
                <?php if ($termine === []): ?><p class="nb-leer" style="margin:0"><?= $t('Keine kommenden Termine.') ?></p><?php endif ?>
                <?php foreach ($termine as $e): $b = $zeit($e->beginn); ?>
                    <div class="nb-tl"><span><?= Html::encode($f->asDate($b, 'EEE d.M.')) ?></span><span><strong><a href="<?= Html::encode($e->originalUrl()) ?>" target="_blank" rel="noopener"><?= Html::encode($e->titel) ?></a></strong><br><small><?= Html::encode($name($e->gemeinde) . ' · ' . $terminText($e)) ?></small></span></div>
                <?php endforeach ?>
                <a href="<?= Html::encode($url(['art' => 'termin'])) ?>" style="font-weight:700"><?= $t('Alle Termine') ?></a>
            </section>

            <section class="nb-kasten">
                <h2><?= $t('Die Gemeinden') ?></h2>
                <?php foreach ($modul->gemeinden as $slug => [$gName, $landkreis]): $info = $modul->gemeindeInfo($slug); ?>
                    <div class="nb-gem">
                        <strong><?= Html::encode($info['name'] ?? $gName) ?></strong>
                        <small><?= Html::encode($landkreis) ?></small>
                        <div class="nb-links" style="margin-top:4px">
                            <a href="<?= Html::encode($modul->basisUrl . '/gemeinden/' . rawurlencode($slug)) ?>" target="_blank" rel="noopener"><?= $t('Bei Heimat-Info') ?></a>
                            <?php if (!empty($info['website'])): ?><a href="<?= Html::encode($info['website']) ?>" target="_blank" rel="noopener"><?= $t('Website der Gemeinde') ?></a><?php endif ?>
                        </div>
                    </div>
                <?php endforeach ?>
            </section>

            <section class="nb-info">
                <h2><?= $t('Woher kommen die Inhalte?') ?></h2>
                <p><?= $t('Die Beiträge stellen die Gemeinden und ihre Vereine bei Heimat-Info ein. Die Uffi-App zeigt Titel, Datum und einen kurzen Anriss und verlinkt auf das Original.') ?>
                    <?php if ($letzterAbruf): ?><?= $t('Stand: {zeit}', ['zeit' => $f->asDatetime($letzterAbruf, 'dd.MM.yyyy HH:mm')]) ?><?php endif ?></p>
            </section>
        </aside>
    </div>
</div>
