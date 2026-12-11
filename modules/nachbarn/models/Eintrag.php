<?php

namespace humhub\modules\nachbarn\models;

use humhub\components\ActiveRecord;
use humhub\modules\nachbarn\Module;
use Yii;

/**
 * @property int $id
 * @property string $hi_id
 * @property string $gemeinde
 * @property string $typ Event|Default
 * @property string $art rathaus|termin|verein|warnung|mitteilungsblatt|sonstiges
 * @property string $titel
 * @property string|null $anriss
 * @property string|null $absender
 * @property string|null $kategorie
 * @property string|null $ort
 * @property string|null $beginn
 * @property string|null $ende
 * @property string|null $anhaenge JSON [{url, name}]
 * @property string $erstellt
 * @property string $abgerufen
 */
class Eintrag extends ActiveRecord
{
    public static function tableName()
    {
        return 'nachbar_eintrag';
    }

    public function istTermin(): bool
    {
        return $this->typ === 'Event' && $this->beginn !== null;
    }

    public function originalUrl(): string
    {
        /** @var Module $m */
        $m = Yii::$app->getModule('nachbarn');
        return $m->basisUrl . ($this->typ === 'Event' ? '/veranstaltungen/' : '/beitraege/') . rawurlencode($this->hi_id);
    }

    /** @return array<array{url: string, name: string}> nur https-Links auf PDFs/Dokumente */
    public function dokumente(): array
    {
        $liste = json_decode((string)$this->anhaenge, true) ?: [];
        return array_values(array_filter($liste, fn($a) => is_array($a) && str_starts_with((string)($a['url'] ?? ''), 'https://')));
    }
}
