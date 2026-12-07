<?php

namespace humhub\modules\vereinsverwaltung;

use humhub\modules\space\models\Space;

/**
 * Vereinsverwaltung im geschlossenen Space eines Vereins (seit 07.12.2026, zuerst „Rund um Uffni e.V.“, Space 14).
 * Zugriff nur über Vereinsrollen (components/Rechte.php), nicht über Space- oder System-Adminrechte:
 * Admins dürfen Rollen vergeben, sehen ohne Rolle aber keine Mitglieder- oder Kassendaten.
 */
class Module extends \humhub\components\Module
{
    public $defaultRoute = 'index';

    /** Spaces (IDs), in denen die Vereinsverwaltung läuft – IDs statt URLs, damit Umbenennen nichts bricht */
    public array $spaceIds = [14];

    /** Belege (PDF/Bilder) außerhalb des Webroots, in der täglichen Sicherung enthalten */
    public string $belegVerzeichnis = '/data/vereinsverwaltung/belege';

    /** Größte Belegdatei in Byte */
    public int $belegMax = 10 * 1024 * 1024;

    public function istVereinsSpace(?Space $space): bool
    {
        return $space !== null && in_array((int)$space->id, $this->spaceIds, true);
    }
}
