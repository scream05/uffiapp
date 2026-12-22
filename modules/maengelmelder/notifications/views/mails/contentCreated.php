<?php

/** Mail-Ansicht des Kerns (InhaltErstellt erbt von ContentCreated, HumHub sucht die Ansicht aber neben der Klasse) */

/* @var $this yii\web\View */
/* @var $viewable humhub\modules\maengelmelder\notifications\InhaltErstellt */

$dnVars = get_defined_vars();
unset($dnVars['_file_'], $dnVars['_params_'], $dnVars['_obInitialLevel_'], $dnVars['this']);
echo $this->renderFile('@humhub/modules/content/notifications/views/mails/contentCreated.php', $dnVars, $viewable);
