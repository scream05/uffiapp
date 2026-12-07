<?php

namespace humhub\modules\vereinsverwaltung\components;

use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use humhub\modules\vereinsverwaltung\models\Rolle;

/**
 * Wer darf was (Rollen aus der Satzung, § 10 und § 14). Daten nur über Rollen – das Prinzip „nur so viel wie nötig“:
 * Kassenprüfung sieht Kasse und Beiträge, aber keine Bankdaten; Schriftführung Mitglieder ohne Bankdaten;
 * Bankdaten (IBAN) nur Schatzmeister und Vorsitz. Space-Besitzer/-Admins und System-Admins vergeben nur die Rollen.
 */
class Rechte
{
    public const ROLLEN = [
        'vorsitz' => 'Vorsitz / Stellvertretung',
        'schatzmeister' => 'Schatzmeister/in',
        'schriftfuehrung' => 'Schriftführung',
        'beisitz' => 'Beisitzer/in',
        'kassenpruefung' => 'Kassenprüfer/in',
    ];

    private const MATRIX = [
        'uebersicht' => ['vorsitz', 'schatzmeister', 'schriftfuehrung', 'beisitz', 'kassenpruefung'],
        'mitglieder.lesen' => ['vorsitz', 'schatzmeister', 'schriftfuehrung', 'beisitz'],
        'mitglieder.schreiben' => ['vorsitz', 'schatzmeister', 'schriftfuehrung'],
        'bank' => ['vorsitz', 'schatzmeister'],
        'beitraege.lesen' => ['vorsitz', 'schatzmeister', 'kassenpruefung'],
        'beitraege.schreiben' => ['schatzmeister'],
        'kasse.lesen' => ['vorsitz', 'schatzmeister', 'schriftfuehrung', 'beisitz', 'kassenpruefung'],
        'kasse.schreiben' => ['schatzmeister'],
        'kasse.pruefen' => ['kassenpruefung'],
        'versammlung.lesen' => ['vorsitz', 'schatzmeister', 'schriftfuehrung', 'beisitz', 'kassenpruefung'],
        'versammlung.schreiben' => ['vorsitz', 'schriftfuehrung'],
        'einstellungen' => ['vorsitz', 'schatzmeister'],
    ];

    /** @var string[] */
    public array $rollen = [];

    public function __construct(public Space $space, public ?User $user)
    {
        if ($user !== null) {
            $this->rollen = Rolle::find()->select('rolle')->where(['space_id' => $space->id, 'user_id' => $user->id])->column();
        }
    }

    public function darf(string $recht): bool
    {
        return (bool)array_intersect($this->rollen, self::MATRIX[$recht] ?? []);
    }

    /** Rollen vergeben: Space-Besitzer/-Admins, System-Admins und der Vorsitz */
    public function rollenVergeben(): bool
    {
        if ($this->user === null) {
            return false;
        }
        return $this->user->isSystemAdmin() || $this->space->isAdmin($this->user) || in_array('vorsitz', $this->rollen, true);
    }

    public function sichtbar(): bool
    {
        return $this->rollen !== [] || $this->rollenVergeben();
    }

    public function rollenText(): string
    {
        return implode(', ', array_map(fn($r) => self::ROLLEN[$r] ?? $r, $this->rollen));
    }
}
