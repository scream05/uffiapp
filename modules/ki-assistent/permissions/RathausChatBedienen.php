<?php

namespace humhub\modules\kiAssistent\permissions;

use humhub\libs\BasePermission;

/**
 * Rathaus-Chat bedienen: Anfragen von Bürgern annehmen und beantworten. Globales Recht der Gruppe „RathausChat“
 * (einrichten mit /app/yii rathauschat/einrichten, Mitarbeitende mit rathauschat/mitarbeiter <benutzer>).
 */
class RathausChatBedienen extends BasePermission
{
    protected $moduleId = 'ki-assistent';
    protected $id = 'ki_rathauschat';
    public $title = 'Rathaus-Chat bedienen';
    public $description = 'Darf Chat-Anfragen von Bürgern im Rathaus-Chat annehmen und beantworten (Mitarbeitende der Stadt).';
    protected $defaultState = self::STATE_DENY;
}
