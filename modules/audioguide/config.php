<?php

use humhub\modules\audioguide\Events;
use yii\web\Application;

return [
    'id' => 'audioguide',
    'class' => 'humhub\modules\audioguide\Module',
    'namespace' => 'humhub\modules\audioguide',
    'events' => [
        // Kurze Adressen für die QR-Codes: /audioguide/<nr>
        ['class' => Application::class, 'event' => Application::EVENT_BEFORE_REQUEST, 'callback' => [Events::class, 'onBeforeRequest']],
    ],
];
