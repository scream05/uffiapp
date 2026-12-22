<?php

use humhub\modules\dashboard\widgets\Sidebar;
use humhub\modules\space\widgets\Menu;
use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\content\services\ContentStateService;
use humhub\modules\content\widgets\StateBadge;
use humhub\modules\stadtrat\components\Freigabe;
use humhub\modules\stadtrat\Events;
use humhub\modules\stream\models\StreamQuery;

return [
    'id' => 'stadtrat',
    'class' => 'humhub\modules\stadtrat\Module',
    'namespace' => 'humhub\modules\stadtrat',
    'consoleControllerMap' => [
        'stadtrat' => 'humhub\modules\stadtrat\commands\StadtratController',
    ],
    'events' => [
        ['class' => Sidebar::class, 'event' => Sidebar::EVENT_INIT, 'callback' => [Events::class, 'onDashboardSidebarInit']],
        ['class' => Menu::class, 'event' => Menu::EVENT_INIT, 'callback' => [Events::class, 'onSpaceMenuInit']],
        // Vier-Augen-Freigabe im Space „Rathaus Uffenheim“ (components/Freigabe.php)
        ['class' => ContentStateService::class, 'event' => ContentStateService::EVENT_INIT, 'callback' => [Freigabe::class, 'onStateInit']],
        ['class' => ContentActiveRecord::class, 'event' => ContentActiveRecord::EVENT_BEFORE_UPDATE, 'callback' => [Freigabe::class, 'onRecordBeforeUpdate']],
        ['class' => Content::class, 'event' => Content::EVENT_BEFORE_INSERT, 'callback' => [Freigabe::class, 'onContentBeforeSave']],
        ['class' => Content::class, 'event' => Content::EVENT_BEFORE_UPDATE, 'callback' => [Freigabe::class, 'onContentBeforeSave']],
        ['class' => Content::class, 'event' => Content::EVENT_AFTER_INSERT, 'callback' => [Freigabe::class, 'onContentAfterSave']],
        ['class' => Content::class, 'event' => Content::EVENT_AFTER_UPDATE, 'callback' => [Freigabe::class, 'onContentAfterSave']],
        ['class' => \humhub\modules\content\models\forms\MoveContentForm::class, 'event' => \yii\base\Model::EVENT_AFTER_VALIDATE, 'callback' => [Freigabe::class, 'onVerschieben']],
        ['class' => StreamQuery::class, 'event' => StreamQuery::EVENT_AFTER_FILTER, 'callback' => [Freigabe::class, 'onStreamAfterFilter']],
        ['class' => StateBadge::class, 'event' => StateBadge::EVENT_AFTER_RUN, 'callback' => [Freigabe::class, 'onStateBadge']],
    ],
];
