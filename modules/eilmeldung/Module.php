<?php

namespace humhub\modules\eilmeldung;

use humhub\modules\eilmeldung\notifications\EilmeldungNeu;
use humhub\modules\user\models\Group;
use humhub\modules\user\models\User;

class Module extends \humhub\components\Module
{
    /** Leere Vorgaben (Space, Konto) kommen aus dem Gemeinde-Profil (modules/designwahl/gemeinden) */
    public function init()
    {
        parent::init();
        $this->spaceUrl = $this->spaceUrl ?: \humhub\modules\designwahl\components\Gemeinde::space('rathaus');
        $this->ars = $this->ars ?: (string)\humhub\modules\designwahl\components\Gemeinde::get('ars_kreis', '');
    }

    /** /eilmeldung zeigt die Liste */
    public $defaultRoute = 'index';

    /**
     * Wer die Push-Nachricht bekommt (Benutzernamen); null = alle aktiven Konten (abbestellbar unter
     * Benachrichtigungen → „Eilmeldungen“). Bis 01.11.2026 nur ['admin'], seitdem alle.
     * Der Hinweis auf der Startseite gilt immer für alle, auch Gäste.
     */
    public ?array $empfaenger = null;

    /**
     * Wer Eilmeldungen von Hand schreiben darf: nur Mitglieder dieser Gruppe (seit 14.12.2026, vorher Admins + Bauhof).
     * Anlegen/Mitglieder: scripts/run-setup.sh eilmeldung-gruppe <benutzernamen>
     */
    public string $gruppe = 'Eilmeldungen';

    /** Space, in dessen Menü „Eilmeldungen“ steht (URL bleibt beim Umbenennen gleich) */
    public string $spaceUrl = '';

    /** Amtlicher Regionalschlüssel des Landkreises Neustadt a.d.Aisch-Bad Windsheim (NINA, Kreisebene) */
    public string $ars = ''; // leer = „ars_kreis“ aus dem Gemeinde-Profil

    /**
     * Ab welcher Schwere eine NINA-Warnung als Eilmeldung kommt: Wetterwarnungen des DWD erst ab „Severe“
     * (Unwetter), alle anderen (Bevölkerungsschutz, Polizei, Hochwasser) ab „Moderate“.
     */
    public array $ninaSchwere = ['DWD' => ['Severe', 'Extreme'], '*' => ['Moderate', 'Severe', 'Extreme']];

    /** Arten: Schlüssel => [Bezeichnung, Symbol (Font Awesome)] */
    public const ARTEN = [
        'sperrung' => ['Straßensperrung', 'road'],
        'wasser' => ['Wasser', 'tint'],
        'strom' => ['Strom', 'bolt'],
        'unwetter' => ['Unwetter', 'cloud'],
        'warnung' => ['Amtliche Warnung', 'exclamation-triangle'],
        'sonstiges' => ['Hinweis', 'info-circle'],
    ];

    /** Arten, die man von Hand wählen kann (ohne „Amtliche Warnung“, die kommt nur aus NINA) */
    public static function artenVonHand(): array
    {
        return array_values(array_diff(array_keys(self::ARTEN), ['warnung']));
    }

    public function artName(string $art): string
    {
        return \Yii::t('EilmeldungModule.base', self::ARTEN[$art][0] ?? 'Hinweis');
    }

    public function darfSchreiben(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        $g = Group::findOne(['name' => $this->gruppe]);
        return $g !== null && $g->isMember($user);
    }

    public function getNotifications()
    {
        return [EilmeldungNeu::class];
    }
}
