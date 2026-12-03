<?php
/**
 * Vier-Augen-Freigabe (components/Freigabe.php): wartende und zuletzt entschiedene Beiträge im Space.
 * Nur Mitarbeitenden-Seite, daher wie der Rathaus-Chat für Mitarbeitende nur auf Deutsch.
 *
 * @var \humhub\modules\space\models\Space $space
 * @var bool $freigeber
 * @var bool $strikt
 * @var bool $aktiv
 * @var \humhub\modules\stadtrat\models\Freigabe[] $offen
 * @var \humhub\modules\stadtrat\models\Freigabe[] $erledigt
 */

use humhub\helpers\Html;
use humhub\modules\content\models\Content;
use humhub\modules\content\widgets\richtext\RichText;
use humhub\modules\post\models\Post;
use humhub\modules\stadtrat\components\Freigabe;
use yii\helpers\Url;

$me = Yii::$app->user->getIdentity();
$zeit = fn(?string $t) => $t ? Yii::$app->formatter->asDatetime($t, 'short') : '';           // wie created_at (App-Zeitzone)
$zeitUtc = fn(?string $t) => $t ? Yii::$app->formatter->asDatetime(new DateTime($t, new DateTimeZone('UTC')), 'short') : ''; // wie scheduled_at
$vorschau = function (Content $c): string {
    $r = $c->getModel();
    if ($r instanceof Post) {
        $html = RichText::output($r->message, ['record' => $r]);
    } else {
        $html = Html::tag('p', Html::tag('strong', Html::encode($r->getContentName())) . ' ' . Html::encode((string)$r->getContentDescription()));
    }
    $dateien = $r->fileManager->find()->count();
    if ($dateien) {
        $html .= Html::tag('p', Html::tag('i', '', ['class' => 'fa fa-paperclip']) . ' ' . $dateien . ($dateien === 1 ? ' Anhang' : ' Anhänge'), ['class' => 'text-muted small']);
    }
    return $html;
};
$sicht = fn(int $v) => $v === Content::VISIBILITY_PUBLIC ? 'öffentlich' : 'nur für Mitglieder';
?>
<div class="panel panel-default">
    <div class="panel-heading"><strong>Freigaben</strong> <span class="text-muted">· Vier-Augen-Prinzip</span></div>
    <div class="panel-body">
        <?php if (!$aktiv): ?>
            <div class="alert alert-warning">Die Vier-Augen-Freigabe ist ausgeschaltet. Beiträge erscheinen sofort.</div>
        <?php endif ?>
        <p class="text-muted small">
            In diesem Space erscheinen neue und geänderte Beiträge erst, wenn eine zweite Person sie freigegeben hat.
            <?= $strikt ? 'Strenger Modus: Das gilt für alle, auch für Freigebende.' : 'Wer selbst freigeben darf, veröffentlicht direkt.' ?>
            Bis zur Freigabe sehen nur Verfasser und Freigebende den Beitrag, mit dem Hinweis „Wartet auf Freigabe“.
            Automatische Übernahmen (Website, Mitteilungsblatt, Facebook) sind ausgenommen.
        </p>

        <h4>Wartet auf Freigabe <span class="badge"><?= count($offen) ?></span></h4>
        <?php if (!$offen): ?>
            <p class="text-muted">Nichts offen.</p>
        <?php endif ?>
        <?php foreach ($offen as $z):
            $c = $z->content;
            $darf = Freigabe::darfEntscheiden($me, $z); ?>
            <div class="panel panel-default sr-freigabe" style="border-left:4px solid #f0ad4e">
                <div class="panel-body">
                    <div class="small text-muted" style="margin-bottom:6px">
                        <strong><?= Html::encode($z->einreicher->displayName ?? '?') ?></strong>
                        · <?= $z->art === 'aenderung' ? 'Änderung eines veröffentlichten Beitrags' : 'neuer Beitrag' ?>
                        · eingereicht <?= $zeit($z->eingereicht_at) ?>
                        · danach <?= $sicht((int)$z->sichtbarkeit) ?>
                        <?php if ($z->geplant_at): ?> · geplant für <?= $zeitUtc($z->geplant_at) ?><?php endif ?>
                    </div>
                    <div class="sr-vorschau" style="max-height:22em;overflow:auto;border:1px solid #eee;border-radius:4px;padding:8px 10px;margin-bottom:8px"><?= $vorschau($c) ?></div>
                    <?= Html::a('<i class="fa fa-external-link"></i> Im Stream ansehen', Url::to($c->getUrl()), ['class' => 'btn btn-light btn-sm']) ?>
                    <?php if ($darf): ?>
                        <?= Html::beginForm($space->createUrl('/stadtrat/freigabe/entscheiden'), 'post', ['style' => 'display:inline']) ?>
                            <?= Html::hiddenInput('id', $z->content_id) ?>
                            <?= Html::hiddenInput('aktion', 'freigeben') ?>
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-check"></i> Freigeben und veröffentlichen</button>
                        <?= Html::endForm() ?>
                        <details style="margin-top:8px">
                            <summary class="small" style="cursor:pointer">Zurückgeben mit Hinweis …</summary>
                            <?= Html::beginForm($space->createUrl('/stadtrat/freigabe/entscheiden'), 'post', ['style' => 'margin-top:6px']) ?>
                                <?= Html::hiddenInput('id', $z->content_id) ?>
                                <?= Html::hiddenInput('aktion', 'zurueck') ?>
                                <textarea name="hinweis" class="form-control" rows="2" maxlength="2000" required placeholder="Was soll geändert werden?" aria-label="Hinweis an den Verfasser"></textarea>
                                <button type="submit" class="btn btn-light btn-sm" style="margin-top:6px"><i class="fa fa-undo"></i> Zurückgeben</button>
                            <?= Html::endForm() ?>
                        </details>
                    <?php elseif ($freigeber): ?>
                        <span class="small text-muted">Eigener Beitrag: Die Freigabe übernimmt eine zweite Person.</span>
                    <?php else: ?>
                        <span class="small text-muted">Wartet auf Freigabe durch eine zweite Person.</span>
                    <?php endif ?>
                </div>
            </div>
        <?php endforeach ?>

        <h4 style="margin-top:20px">Zuletzt entschieden</h4>
        <?php if (!$erledigt): ?>
            <p class="text-muted">Noch nichts.</p>
        <?php else: ?>
            <table class="table table-condensed small">
                <thead><tr><th>Beitrag</th><th>Eingereicht von</th><th>Entscheidung</th><th>Von</th><th>Wann</th></tr></thead>
                <tbody>
                <?php foreach ($erledigt as $z):
                    $r = $z->content->getModel(); ?>
                    <tr>
                        <td><?= Html::a(Html::encode(mb_strimwidth(strip_tags((string)$r?->getContentDescription()), 0, 70, '…')), Url::to($z->content->getUrl())) ?></td>
                        <td><?= Html::encode($z->einreicher->displayName ?? '?') ?></td>
                        <td><?= $z->status === 'freigegeben' ? '<span class="text-success">freigegeben</span>'
                                : '<span class="text-warning">zurückgegeben</span>' . ($z->hinweis ? ': „' . Html::encode($z->hinweis) . '“' : '') ?></td>
                        <td><?= Html::encode($z->pruefer->displayName ?? '?') ?></td>
                        <td><?= $zeit($z->geprueft_at) ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </div>
</div>
