<?php
/**
 * @var \humhub\modules\space\models\Space $space
 * @var \humhub\modules\nachbarnhelfen\Module $modul
 * @var string $art
 * @var string $kategorie
 * @var string $ortsteil
 * @var \humhub\modules\nachbarnhelfen\models\Eintrag[] $eintraege
 * @var \humhub\modules\nachbarnhelfen\models\Eintrag[] $meine
 * @var bool $koordination
 * @var \humhub\modules\nachbarnhelfen\models\Meldung[] $meldungen
 * @var int[] $gemeldet
 */

use humhub\helpers\Html;
use humhub\modules\mail\permissions\SendMail;
use humhub\modules\nachbarnhelfen\Module;
use humhub\modules\ui\icon\widgets\Icon;
use yii\helpers\Url;

$t = fn(string $text, array $p = []) => \humhub\modules\designwahl\components\Gemeinde::t('NachbarnhelfenModule.base', $text, $p);
$f = Yii::$app->formatter;
$basis = '/nachbarnhelfen/index/';
$liste = fn(array $p = []) => $space->createUrl($basis . 'index', array_filter($p + ['art' => $art, 'kategorie' => $kategorie, 'ortsteil' => $ortsteil]));
$hier = $liste();
$ich = (int)Yii::$app->user->id;
$gemeldet = array_map('intval', $gemeldet);

$knopf = function (string $aktion, int $id, string $label, string $klasse = 'btn btn-default', string $frage = '') use ($space, $basis, $hier) {
    $opt = ['class' => $klasse];
    if ($frage !== '') {
        $opt['data-confirm'] = $frage;
    }
    return Html::beginForm($space->createUrl($basis . $aktion, ['id' => $id]), 'post')
        . Html::hiddenInput('zurueck', $hier)
        . Html::submitButton($label, $opt)
        . Html::endForm();
};

$wannText = function ($e) use ($f, $t) {
    if ($e->wann === 'einmalig' && $e->datum) {
        return $t('am {datum}', ['datum' => $f->asDate($e->datum, 'php:D d.m.')]);
    }
    return Module::wannText($e->wann);
};

$kontaktErlaubt = function ($user) {
    if ($user === null || !Yii::$app->hasModule('mail')) {
        return false;
    }
    return Yii::$app->user->isAdmin() || $user->getPermissionManager()->can(SendMail::class);
};
?>
<?= $this->render('_stil') ?>
<div class="nh">
    <div class="nh-kopf">
        <h1><?= Html::encode($t('Nachbarn helfen')) ?><span class="nh-probe"><?= Html::encode($t('Probebetrieb')) ?></span></h1>
        <p><?= Html::encode($t('Du brauchst eine Hand beim Einkauf, eine Fahrt zum Arzt oder jemanden, der dein Handy einrichtet? Oder du hast Zeit und hilfst gern? Hier finden sich Nachbarn – kostenlos und unkompliziert.')) ?></p>
    </div>

    <div class="nh-knoepfe">
        <?= Html::a(Icon::get('hand-paper-o') . '<span>' . Html::encode($t('Ich suche Hilfe')) . '<small>' . Html::encode($t('Gesuch einstellen')) . '</small></span>',
            $space->createUrl($basis . 'neu', ['art' => 'suche']), ['class' => 'nh-gross suche']) ?>
        <?= Html::a(Icon::get('heart') . '<span>' . Html::encode($t('Ich biete Hilfe')) . '<small>' . Html::encode($t('Angebot einstellen')) . '</small></span>',
            $space->createUrl($basis . 'neu', ['art' => 'biete']), ['class' => 'nh-gross biete']) ?>
    </div>

    <div class="nh-raster">
        <div class="nh-strom">
            <?php if ($koordination && $meldungen): ?>
                <div class="nh-karte nh-hinweis">
                    <h2><?= Html::encode($t('Gemeldete Einträge ({n})', ['n' => count($meldungen)])) ?></h2>
                    <ul class="nh-liste">
                        <?php foreach ($meldungen as $m): ?>
                            <li>
                                <p><strong><?= Html::encode($m->eintrag->text ?? '') ?></strong></p>
                                <p class="nh-klein"><?= Html::encode($t('Eingestellt von {von} · gemeldet von {melder} am {datum}: „{grund}“', [
                                        'von' => $m->eintrag->user->displayName ?? '?',
                                        'melder' => $m->user->displayName ?? '?',
                                        'datum' => $f->asDate($m->created_at, 'php:d.m.Y'),
                                        'grund' => $m->grund,
                                    ])) ?></p>
                                <div class="nh-aktionen">
                                    <?= $knopf('loeschen', $m->eintrag_id, $t('Eintrag löschen'), 'btn btn-danger btn-sm', $t('Eintrag wirklich löschen?')) ?>
                                    <?= $knopf('meldung-verwerfen', $m->id, $t('Meldung erledigt'), 'btn btn-default btn-sm') ?>
                                </div>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </div>
            <?php endif ?>

            <form class="nh-filter" method="get" action="<?= Html::encode($space->createUrl($basis . 'index')) ?>">
                <div class="nh-reiter" role="group" aria-label="<?= Html::encode($t('Art')) ?>">
                    <?php foreach (['' => $t('Alle'), 'suche' => $t('Gesuche'), 'biete' => $t('Angebote')] as $wert => $label): ?>
                        <?= Html::a(Html::encode($label), $liste(['art' => $wert ?: null]), ['class' => $art === $wert ? 'aktiv' : '']) ?>
                    <?php endforeach ?>
                </div>
                <?php if ($art !== ''): ?><?= Html::hiddenInput('art', $art) ?><?php endif ?>
                <?= Html::dropDownList('kategorie', $kategorie,
                    ['' => $t('Alle Kategorien')] + array_combine(Module::KATEGORIEN, array_map([Module::class, 'kategorieText'], Module::KATEGORIEN)),
                    ['aria-label' => $t('Kategorie')]) ?>
                <?= Html::dropDownList('ortsteil', $ortsteil, ['' => $t('Alle Ortsteile')] + array_combine(Module::ortsteile(), Module::ortsteile()),
                    ['aria-label' => $t('Ortsteil')]) ?>
                <button type="submit" class="btn btn-default"><?= Html::encode($t('Anzeigen')) ?></button>
            </form>

            <?php if (!$eintraege): ?>
                <div class="nh-karte nh-leer">
                    <p><strong><?= Html::encode($art || $kategorie || $ortsteil ? $t('Hierzu gibt es gerade keine Einträge.') : $t('Noch keine Einträge.')) ?></strong></p>
                    <p><?= Html::encode($t('Mach den Anfang: Was brauchst du, oder wobei kannst du helfen?')) ?></p>
                </div>
            <?php endif ?>

            <?php foreach ($eintraege as $e):
                $eigen = $e->created_by === $ich;
                $user = $e->user; ?>
                <article class="nh-karte nh-eintrag <?= $e->art ?>" id="eintrag-<?= $e->id ?>">
                    <div class="nh-marken">
                        <span class="nh-marke <?= $e->art ?>"><?= Html::encode($e->art === 'suche' ? $t('Gesucht') : $t('Angeboten')) ?></span>
                        <span class="nh-marke"><?= Icon::get(Module::kategorieSymbol($e->kategorie)) ?> <?= Html::encode(Module::kategorieText($e->kategorie)) ?></span>
                    </div>
                    <p class="nh-text"><?= Html::encode($e->text) ?></p>
                    <div class="nh-meta">
                        <span><?= Icon::get('map-marker') ?> <?= Html::encode($e->ortsteil) ?></span>
                        <span><?= Icon::get('clock-o') ?> <?= Html::encode($wannText($e)) ?></span>
                        <span><?= Icon::get('user') ?> <?= $user ? Html::a(Html::encode($user->displayName), $user->getUrl()) : '?' ?><?=
                            $e->fuer_andere ? ' ' . Html::encode($t('(für jemand anderen)')) : '' ?></span>
                        <span><?= Html::encode($t('eingestellt {wann}', ['wann' => $f->asRelativeTime($e->created_at)])) ?></span>
                    </div>
                    <div class="nh-aktionen">
                        <?php if ($eigen): ?>
                            <?= $knopf('erledigt', $e->id, $t('Erledigt'), 'btn btn-primary') ?>
                            <?= $knopf('loeschen', $e->id, $t('Löschen'), 'btn btn-default', $t('Eintrag wirklich löschen?')) ?>
                        <?php else: ?>
                            <?php if ($kontaktErlaubt($user)): ?>
                                <a href="#" class="btn btn-primary" data-action-click="ui.modal.load"
                                   data-action-url="<?= Html::encode(Url::to(['/mail/mail/create', 'userGuid' => $user->guid,
                                       'title' => $t('Nachbarn helfen: {text}', ['text' => mb_strimwidth($e->text, 0, 60, '…')])])) ?>">
                                    <?= Icon::get('envelope') ?> <?= Html::encode($e->art === 'suche' ? $t('Ich kann helfen') : $t('Ich habe Interesse')) ?>
                                </a>
                            <?php elseif ($user): ?>
                                <?= Html::a(Html::encode($t('Zum Profil')), $user->getUrl(), ['class' => 'btn btn-default']) ?>
                            <?php endif ?>
                            <?php if ($koordination): ?>
                                <?= $knopf('loeschen', $e->id, $t('Löschen'), 'btn btn-default', $t('Eintrag wirklich löschen?')) ?>
                            <?php endif ?>
                            <?php if (in_array($e->id, $gemeldet, true)): ?>
                                <span class="nh-klein"><?= Html::encode($t('Von dir gemeldet')) ?></span>
                            <?php else: ?>
                                <details class="nh-melden">
                                    <summary><?= Icon::get('flag-o') ?> <?= Html::encode($t('Melden')) ?></summary>
                                    <?= Html::beginForm($space->createUrl($basis . 'melden', ['id' => $e->id]), 'post') ?>
                                    <?= Html::hiddenInput('zurueck', $hier) ?>
                                    <?= Html::textInput('grund', '', ['maxlength' => 300, 'placeholder' => $t('Was stimmt nicht? (z. B. Werbung, unpassend)'),
                                        'aria-label' => $t('Grund der Meldung')]) ?>
                                    <?= Html::submitButton($t('Melden'), ['class' => 'btn btn-default btn-sm']) ?>
                                    <?= Html::endForm() ?>
                                </details>
                            <?php endif ?>
                        <?php endif ?>
                    </div>
                </article>
            <?php endforeach ?>
        </div>

        <aside class="nh-seite">
            <?php if ($meine): ?>
                <div class="nh-karte">
                    <h2><?= Html::encode($t('Meine Einträge')) ?></h2>
                    <ul class="nh-liste">
                        <?php foreach ($meine as $e): ?>
                            <li>
                                <p><?= Html::encode(mb_strimwidth($e->text, 0, 90, '…')) ?></p>
                                <p class="nh-klein"><?php
                                    if ($e->status === 'erledigt') {
                                        echo Html::encode($t('erledigt am {datum}', ['datum' => $f->asDate($e->erledigt_am, 'php:d.m.')]));
                                    } elseif ($e->istAbgelaufen()) {
                                        echo Html::encode($t('abgelaufen – nicht mehr sichtbar'));
                                    } else {
                                        echo Html::encode($t('sichtbar bis {datum}', ['datum' => $f->asDate($e->laeuft_bis, 'php:d.m.')]));
                                    } ?></p>
                                <div class="nh-aktionen">
                                    <?php if ($e->status === 'erledigt' || $e->istAbgelaufen() || $e->laeuft_bis <= date('Y-m-d', strtotime('+3 days'))): ?>
                                        <?= $knopf('verlaengern', $e->id, $e->status === 'erledigt' ? $t('Wieder öffnen') : $t('Verlängern'), 'btn btn-default btn-sm') ?>
                                    <?php endif ?>
                                    <?php if ($e->status === 'offen' && !$e->istAbgelaufen()): ?>
                                        <?= $knopf('erledigt', $e->id, $t('Erledigt'), 'btn btn-default btn-sm') ?>
                                    <?php endif ?>
                                    <?= $knopf('loeschen', $e->id, $t('Löschen'), 'btn btn-default btn-sm', $t('Eintrag wirklich löschen?')) ?>
                                </div>
                            </li>
                        <?php endforeach ?>
                    </ul>
                    <p class="nh-klein"><?= Html::encode($t('Einträge laufen nach {n} Tagen ab und werden {m} Tage danach gelöscht.',
                        ['n' => $modul->laufzeitTage, 'm' => $modul->loeschenNachTagen])) ?></p>
                </div>
            <?php endif ?>

            <?php if (Module::nbh('telefon') !== ''): ?>
            <div class="nh-karte nh-nbh">
                <h2><?= Html::encode($t('Organisierte Hilfe: {nbh}', ['nbh' => Module::nbh('name')])) ?></h2>
                <p><?= Html::encode($t('Die Nachbarschaftshilfe der {ort_art} vermittelt geprüfte, versicherte Helferinnen und Helfer – zum Beispiel für begleitete Fahrten oder Einkäufe. Bitte 2–3 Tage Vorlauf einplanen.')) ?></p>
                <a class="nh-tel" href="tel:<?= Html::encode(str_replace(' ', '', Module::nbh('telefon'))) ?>"><?= Icon::get('phone') ?> <?= Html::encode(Module::nbh('telefon')) ?></a>
                <p class="nh-klein"><?= Html::encode($t('auch per WhatsApp')) ?> · <?= Html::mailto(Html::encode(Module::nbh('mail')), Module::nbh('mail')) ?> ·
                    <?= Html::a(Html::encode($t('mehr auf {website}')), Module::nbh('url'), ['target' => '_blank', 'rel' => 'noopener']) ?></p>
            </div>
            <?php endif ?>

            <div class="nh-karte">
                <h2><?= Html::encode($t('So funktioniert’s')) ?></h2>
                <ul class="nh-liste">
                    <li><?= Html::encode($t('Eintrag in 30 Sekunden: Kategorie, ein Satz, Ortsteil.')) ?></li>
                    <li><?= Html::encode($t('Kontakt per persönlicher Nachricht – Adresse und Telefonnummer erst dort.')) ?></li>
                    <li><?= Html::encode($t('Hilfe ist kostenlos. Höchstens Auslagen erstatten, bei Fahrten bis 30 Cent pro Kilometer.')) ?></li>
                    <li><?= Html::a(Html::encode($t('Gut zu wissen: Sicherheit und Versicherung')), $space->createUrl($basis . 'hinweise')) ?></li>
                </ul>
            </div>
        </aside>
    </div>
</div>
