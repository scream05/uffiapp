<?php

namespace humhub\modules\verzeichnis;

/** Gemeinsamer Code der Verzeichnisse (Gewerbe, Vereine): Beiträge, Verwalter, Bilder */
class Module extends \humhub\components\Module
{
    /** Gemeinsames Aussehen der Listen (per renderFile, das Modul ist nicht aktiviert und hat daher keinen Alias) */
    public const LISTE_STIL = __DIR__ . '/views/_liste_stil.php';
}
