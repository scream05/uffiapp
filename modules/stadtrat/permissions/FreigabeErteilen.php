<?php

namespace humhub\modules\stadtrat\permissions;

use humhub\libs\BasePermission;
use humhub\modules\space\models\Space;

/**
 * Vier-Augen-Freigabe (components/Freigabe.php): Beiträge anderer im Space freigeben oder zurückgeben.
 * Standard: Space-Besitzer und -Administratoren; Moderatoren schreiben, brauchen aber eine Freigabe.
 * System-Admins dürfen immer freigeben. Einstellbar unter Space → Verwalten → Berechtigungen.
 */
class FreigabeErteilen extends BasePermission
{
    protected $moduleId = 'stadtrat';
    protected $id = 'stadtrat_freigabe';
    public $title = 'Beiträge freigeben (Vier-Augen-Prinzip)';
    public $description = 'Darf Beiträge anderer prüfen und veröffentlichen oder mit Hinweis zurückgeben. Wer das nicht darf, braucht für neue und geänderte Beiträge eine Freigabe.';

    protected $defaultAllowedGroups = [
        Space::USERGROUP_OWNER,
        Space::USERGROUP_ADMIN,
    ];

    protected $fixedGroups = [
        Space::USERGROUP_GUEST,
        Space::USERGROUP_USER,
    ];
}
