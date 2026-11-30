<?php

namespace humhub\modules\audioguide;

use Yii;

/**
 * Kinder-Audioguide „Uffi und der Schatz des Türmers“ (Leitfigur: Uffi als Löwe aus dem Stadtwappen, wie der Chat-Bot) (Probestation, Stand 30.11.2026).
 *
 * Jede Station hat einen QR-Code mit der Adresse /audioguide/<nr>. Die Seite ist eigenständig (kein Plattform-Layout,
 * keine Anmeldung, kein Tracking über die normale Seitenstatistik hinaus). Inhalte stehen in data/stationen.json,
 * die Hörstücke in resources/audio/<nr>-<stufe>.mp3 (erzeugt mit audioguide/vertonen.sh).
 * Gesammelte Ziffern und die gewählte Altersstufe merkt sich nur der Browser (localStorage).
 */
class Module extends \humhub\components\Module
{
    private ?array $daten = null;

    public function getDaten(): array
    {
        return $this->daten ??= json_decode(file_get_contents(__DIR__ . '/data/stationen.json'), true, 32, JSON_THROW_ON_ERROR);
    }

    public function getStation(string $nr): ?array
    {
        return $this->getDaten()['stationen'][$nr] ?? null;
    }

    /** URL-Basis der veröffentlichten Ressourcen (Audio, Bilder) */
    public function getRessourcen(): string
    {
        return Yii::$app->assetManager->publish(__DIR__ . '/resources')[1];
    }
}
