<?php

namespace humhub\modules\notdienst;

class Module extends \humhub\components\Module
{
    /** Leere Vorgaben (Space, Konto) kommen aus dem Gemeinde-Profil (modules/designwahl/gemeinden) */
    public function init()
    {
        parent::init();
        $this->spaceUrl = $this->spaceUrl ?: \humhub\modules\designwahl\components\Gemeinde::space('rathaus');
        // Online-Dienste der eigenen Gemeinde (Profil notdienst.bayernportal), sonst Stadt Uffenheim
        $this->bayernportalUrl = (string)\humhub\modules\designwahl\components\Gemeinde::get('notdienst.bayernportal', $this->bayernportalUrl);
    }

    /** Space, in dessen Menü die Notdienst-Seite verlinkt wird */
    public string $spaceUrl = ''; // URL des Space, bleibt beim Umbenennen gleich

    /** Notrufnummern oben auf der Seite und für den KI-Assistenten: [Bezeichnung, Nummer, Hinweis] */
    public array $notrufe = [
        ['Notruf (Rettungsdienst, Feuerwehr)', '112', 'Lebensgefahr, Unfall, Brand – auch ohne Guthaben/SIM'],
        ['Polizei', '110', ''],
        ['Ärztlicher Bereitschaftsdienst', '116 117', 'außerhalb der Sprechzeiten, wenn es nicht lebensbedrohlich ist'],
        ['Giftnotruf München', '089 19240', 'bei Vergiftungen, rund um die Uhr'],
    ];

    /** Online-Dienste der Stadt im BayernPortal (Behörde Stadt Uffenheim, geprüft 03.12.2026) */
    public string $bayernportalUrl = 'https://www.bayernportal.de/dokumente/behoerde/67664443479?plz=97215&behoerde=67664443479&gemeinde=623412197695';

    /** true = Menüpunkt „Online-Dienste (BayernPortal)“ nur für Systemadmins (seit 03.12.2026 für alle freigegeben) */
    public bool $bayernportalNurAdmins = false;

    /** Zahnärztlicher Notdienst (Link von der Seite „Im Notfall“ der Stadt) */
    public string $zahnarztUrl = 'https://www.zahnarzt-notdienst.de';

    /** Öffentliche Notdienstsuche der Kammer, falls unsere Daten fehlen */
    public string $suchUrl = 'https://www.blak.de/notdienst/oeffentliche-notdienstsuche/';

    /** Schnittstellen-Link der BLAK (Docker-Secret, an unsere Registrierung gebunden, nicht veröffentlichen) */
    public function getFeedUrl(): ?string
    {
        $url = @file_get_contents('/run/secrets/blak_notdienst_url');
        return $url !== false && trim($url) !== '' ? trim($url) : null;
    }
}
