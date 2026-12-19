<?php

namespace humhub\modules\oeffnungszeiten;

class Module extends \humhub\components\Module
{
    /** Leere Vorgaben (Space, Konto) kommen aus dem Gemeinde-Profil (modules/designwahl/gemeinden) */
    public function init()
    {
        parent::init();
        $this->spaceUrl = $this->spaceUrl ?: \humhub\modules\designwahl\components\Gemeinde::space('rathaus');
    }

    /** Space, in dessen Menü die Seite verlinkt wird und in dem sie läuft */
    public string $spaceUrl = '';

    /** @return array<string, array> Einrichtungen aus data/orte.php, Schlüssel = feste ID */
    public function orte(): array
    {
        static $orte = null;
        return $orte ??= require __DIR__ . '/data/orte.php';
    }
}
