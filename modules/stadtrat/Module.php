<?php

namespace humhub\modules\stadtrat;

use humhub\modules\user\models\User;

class Module extends \humhub\components\Module
{
    /** Leere Vorgaben (Space, Konto) kommen aus dem Gemeinde-Profil (modules/designwahl/gemeinden) */
    public function init()
    {
        parent::init();
        $this->spaceUrl = $this->spaceUrl ?: \humhub\modules\designwahl\components\Gemeinde::space('rathaus');
        $this->freigabeSpaces = $this->freigabeSpaces ?: [\humhub\modules\designwahl\components\Gemeinde::space('rathaus')];
        $g = \humhub\modules\designwahl\components\Gemeinde::class;
        $this->orgKey = $this->orgKey ?: (string)$g::get('ris.org_key', '');
        $this->risUrl = $this->risUrl ?: (string)$g::get('ris.url', '');
        $this->mandant = $this->mandant ?: (int)$g::get('ris.mandant_id', 0);
    }

    /** /stadtrat leitet in den Space weiter */
    public $defaultRoute = 'index';

    /** Space, in dem die Seite „Stadtrat“ läuft (URL bleibt beim Umbenennen gleich) */
    public string $spaceUrl = '';

    /**
     * Wer Seite und Kasten sieht (Benutzernamen); null = alle, auch Gäste.
     * 31.10.2026 nur ['admin'] zum Ausprobieren, seit 01.11.2026 für alle freigegeben.
     */
    public ?array $freigabe = null;

    /**
     * Vier-Augen-Freigabe (components/Freigabe.php) für Beiträge in diesen Spaces (URLs).
     * Ein-/Ausschalten und strenger Modus: /app/yii stadtrat/vieraugen [an|aus|strikt|normal]. Seit 03.12.2026.
     */
    public array $freigabeSpaces = []; // leer = Rathaus-Space der Gemeinde (init); nicht [''], das gilt als gesetzt und schaltet die Freigabe ab

    /** Ratsinformationssystem der VG Uffenheim (komuna/KIC): öffentliche Gast-Schnittstelle */
    public string $api = 'https://risapi3.komuna.net/';
    public string $orgKey = ''; // leer = ris.org_key aus dem Gemeinde-Profil
    public string $risUrl = ''; // leer = ris.url aus dem Gemeinde-Profil

    /** Mandant der Gemeinde im RIS (die VG führt dort auch ihre Mitgliedsgemeinden); 0 = ris.mandant_id aus dem Profil */
    public int $mandant = 0;

    /** Abgerufener Zeitraum: so viele Tage zurück und voraus */
    public int $tageZurueck = 400;
    public int $tageVoraus = 180;

    /** „Stadtrat kurz erklärt“: Niederschriften (PDF) und Aufnahmen, nicht öffentlich erreichbar (humhub-data/stadtrat) */
    public string $verzeichnis = '/data/stadtrat';

    /** Claude-Modell für den Entwurf (Genauigkeit vor Preis) und für den Abgleich der Aufnahme */
    public string $modellEntwurf = 'claude-opus-5-5';
    public string $modellPruefung = 'claude-sonnet-5-5';

    /**
     * Vorleser-Dienst (vorleser/server.py in compose.yml), auch für die Gemeinde-Instanzen über das Docker-Netz der
     * Uffni.App: spricht den Vorlesetext, Whisper schreibt die Aufnahme zur Prüfung lokal ab.
     */
    public string $vorleserUrl = 'http://vorleser:5000/';

    /**
     * Wer spricht: 'gemini' (Google, seit 23.12.2026 auf Wunsch des Nutzers; nur der Vorlesetext geht an Google) oder
     * 'piper' (lokal, 21.–23.12.2026). Beim Umstellen auch legal/datenschutz.md anpassen.
     */
    public string $sprecher = 'gemini';
    public string $ttsModell = 'gemini-3.8-flash-tts';
    public string $stimme = 'Kore';

    /**
     * Aussprachehilfen nur für Piper (Regex => Ersatz, der Vorlesetext selbst bleibt unverändert);
     * [[…]] sind Lautschrift (IPA wie espeak-ng). „Uffni“ spricht Piper ohne Hilfe richtig.
     */
    public array $aussprache = [
        '/(?<![\p{L}])App(?![\p{L}])/iu' => 'Äpp',
        '/(?<![\p{L}])Johannis(?![\p{L}])/u' => '[[joːhˈanɪs]]',
        // „zweitausendsechsundzwanzig“ in einem Wort klang wie „2021“ (Abschrift 21.12.2026): nach „tausend“ trennen
        '/tausend(?=\p{Ll})/u' => 'tausend ',
        // Abstimmungen: „acht zu null“ klang wie „achtzehn null“ – kurze Pause nach der ersten Zahl („acht, zu null“)
        '/(?<![\p{L}])((?:null|eins?|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|elf|zwölf|[a-zäöüß]*(?:zehn|zig)))\s+zu\s+(?=(?:null|eins?|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|elf|zwölf|[a-zäöüß]*(?:zehn|zig))(?![\p{L}]))/iu' => '$1, zu ',
        // s + sch an der Wortfuge („Bauausschuss“, „Verkehrsschilder“) las Piper als s + ch („Bauaus-chuss“)
        '/(?<=\p{Ll})ssch/u' => 's-sch',
        // „KI“ allein sprach Piper „Ki“
        '/(?<![\p{L}])KI(?![\p{L}])/u' => 'Ka-I',
        '/ennutzung/u' => 'en-nutzung',
        '/(?<![\p{L}])Gülchsheim(?![\p{L}])/u' => '[[ɡˈʏlçshaɪm]]',
    ];

    /** Kurzfassungen schreiben und freigeben: System-Admins (und nur, solange das Modul für sie freigegeben ist) */
    public function darfBearbeiten(?User $user): bool
    {
        return $user !== null && $user->isSystemAdmin() && $this->istFreigegeben($user);
    }

    public function istFreigegeben(?User $user): bool
    {
        if ($this->freigabe === null) {
            return true;
        }
        return $user !== null && in_array($user->username, $this->freigabe, true);
    }

    /** Recht „Beiträge freigeben“ in den geschützten Spaces */
    public function getPermissions($contentContainer = null)
    {
        if ($contentContainer instanceof \humhub\modules\space\models\Space && in_array($contentContainer->url, $this->freigabeSpaces, true)) {
            return [new permissions\FreigabeErteilen()];
        }
        return [];
    }

    public function getNotifications()
    {
        return [notifications\FreigabeAngefragt::class, notifications\FreigabeEntschieden::class];
    }

    public function sitzungUrl(int $risId): string
    {
        return $this->risUrl . '/app/sitzungen/' . $risId;
    }
}
