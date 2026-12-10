<?php

/**
 * Kopie der Kern-Ansicht (content/widgets/stream/views), eingebunden über Events::ANSICHTEN.
 * Geändert: Space-Bild statt Typ-Symbol/Platzhalter (components/Kopfbild), dann ohne Space-Namen in der Kopfzeile.
 * Mängelmelder (seit 10.12.2026): ohne Bauhof-/Admin-Recht statt Name und Profilbild „Bürgermeldung“ bzw. „Deine Meldung“
 * mit dem Mängelmelder-Symbol, ohne Link zum Profil (maengelmelder/components/Anonym).
 */

use humhub\components\View;
use humhub\helpers\Html;
use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\widgets\ArchivedIcon;
use humhub\modules\content\widgets\HiddenIcon;
use humhub\modules\content\widgets\LockCommentsIcon;
use humhub\modules\content\widgets\StateBadge;
use humhub\modules\content\widgets\stream\WallStreamEntryOptions;
use humhub\modules\content\widgets\UpdatedIcon;
use humhub\modules\content\widgets\VisibilityIcon;
use humhub\modules\designwahl\components\Kopfbild;
use humhub\modules\maengelmelder\components\Anonym;
use humhub\modules\space\widgets\Image as SpaceImage;
use humhub\modules\content\widgets\WallEntryControls;
use humhub\modules\space\models\Space;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\widgets\TimeAgo;

/* @var $this View */
/* @var $model ContentActiveRecord */
/* @var $headImage string */
/* @var $permaLink string */
/* @var $title string */
/* @var $renderOptions WallStreamEntryOptions */

$container = $model->content->container;
$kopfSpace = Kopfbild::space($model, $this->context);
if ($kopfSpace !== null) {
    $headImage = SpaceImage::widget(['space' => $kopfSpace, 'width' => 40, 'link' => true, 'showTooltip' => true]);
}
$anonym = class_exists(Anonym::class) && Anonym::verbergen($model->content);
if ($anonym) {
    $kopfSpace = $container;
    $headImage = SpaceImage::widget(['space' => $container, 'width' => 40, 'link' => true, 'showTooltip' => true]);
    $title = Html::tag('span', Html::encode(Anonym::titel($model->content)), ['class' => 'mm-buergermeldung']);
}
$zeigeAutor = !$anonym && $renderOptions->isShowAuthorInformationInSubHeadLine($model);
$zeigeSpace = $kopfSpace === null; // Space-Name nur ohne Space-Bild
$zeigeSpaceUnten = $zeigeSpace && $renderOptions->isShowContainerInformationInSubTitle($model);
?>

<div class="stream-entry-icon-list">
    <?php if ($model->content->isArchived()) : ?>
        <?= ArchivedIcon::getByModel($model) ?>
    <?php elseif ($renderOptions->isPinned($model)) : ?>
        <?= Icon::get('map-pin', ['htmlOptions' => ['class' => 'icon-pin tt', 'title' => Yii::t('ContentModule.base', 'Pinned')]]) ?>
    <?php endif; ?>
    <?= StateBadge::widget(['model' => $model]); ?>
</div>

<!-- since v1.2 -->
<div class="stream-entry-loader"></div>

<!-- start: show wall entry options -->
<?php if (!$renderOptions->isControlsMenuDisabled()) : ?>
    <?= WallEntryControls::widget(['renderOptions' => $renderOptions, 'object' => $model, 'wallEntryWidget' => $this->context]) ?>
<?php endif; ?>
<!-- end: show wall entry options -->


<div class="wall-entry-header-image flex-shrink-0">
    <?= $headImage ?>
</div>

<div class="wall-entry-header-info flex-grow-1">

    <h4 class="mt-0">
        <?= $title ?>

        <?php if ($zeigeSpace && $renderOptions->isShowContainerInformationInTitle($model)) : ?>
            <span class="viaLink">
                <?= Icon::get('caret-right') ?>
                <?= Html::containerLink($model->content->container) ?>
            </span>
        <?php endif; ?>
    </h4>

    <h5>
        <?php $containerLinkOptions = ['class' => 'wall-entry-container-link link-accent']; ?>
        <?php if ($zeigeAutor) : ?>
            <?= Html::containerLink($model->content->createdBy, $containerLinkOptions) ?>
        <?php endif ?>
        <?php if ($zeigeSpaceUnten) : ?>
            <?php if ($zeigeAutor) : ?>
                <?= Icon::get('caret-right') ?>
                <?= Html::containerLink($model->content->container, $containerLinkOptions) ?>
            <?php elseif ($model->content->container instanceof Space) : ?>
                <?= Html::containerLink($model->content->container, $containerLinkOptions) ?>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($zeigeAutor || $zeigeSpaceUnten) : ?>
            &middot;
        <?php endif; ?>

        <a href="<?= $permaLink ?>">
            <?= TimeAgo::widget(['timestamp' => $model->content->created_at, 'titlePrefixInfo' => Yii::t('ContentModule.base', 'Created at:') . ' ']) ?>
        </a>

        &middot;

        <div class="wall-entry-icons">
            <?php if ($model->content->isUpdated()) : ?>
                <?= UpdatedIcon::getByDated($model->content->updated_at) ?>
            <?php endif; ?>

            <?= VisibilityIcon::getByModel($model) ?>
            <?= HiddenIcon::getByModel($model) ?>
            <?= \humhub\modules\designwahl\Module::kommentareAus() ? '' : LockCommentsIcon::getByModel($model) ?>
        </div>
    </h5>
</div>
