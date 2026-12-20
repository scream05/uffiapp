<?php

namespace humhub\modules\designwahl\components;

use Yii;

/**
 * Gemeinde-Profil dieser Instanz: alles, was die App an einen Ort bindet (Name, Mittelpunkt, Gemeindegrenze,
 * Kartenbereiche, Spaces, Systemkonten, Betreiber). Eine Instanz = eine Gemeinde = eigene Datenbank.
 *
 * Profil: modules/designwahl/gemeinden/<slug>/gemeinde.json (+ gebiet.json), Auswahl über die Umgebungsvariable
 * GEMEINDE (Vorgabe „uffenheim“). Python-Skripte auf dem Host lesen dieselbe Datei über scripts/gemeinde.py.
 *
 * Texte mit Ortsnamen: Gemeinde::t('Kategorie', 'Wetter in {ort}') oder Yii::t(…, $p + Gemeinde::platzhalter()).
 * Platzhalter: {ort} (Name), {ort_gen}/{ort_pre} (Beugung für ru/uk, sonst wie {ort}), {ort_art} (Stadt/Gemeinde/Markt),
 * {ort_voll} („Stadt Uffenheim“, je Sprache aus „namen.<sprache>.voll“), {ort_adj} („Uffenheimer“), {plattform},
 * {betreiber} (Vereinsname), {betreiber_voll} (mit Zusatz „in Gründung“), {betreiber_ort} (PLZ und Ort des Vereins).
 */
class Gemeinde
{
    private static ?array $profil = null;
    private static ?array $gebiet = null;

    public static function slug(): string
    {
        $s = (string)(getenv('GEMEINDE') ?: 'uffenheim');
        return preg_match('/^[a-z0-9-]{2,40}$/', $s) ? $s : 'uffenheim';
    }

    /** Ordner des Profils (gemeinde.json, gebiet.json, später Wappen usw.) */
    public static function ordner(): string
    {
        return dirname(__DIR__) . '/gemeinden/' . self::slug();
    }

    public static function profil(): array
    {
        if (self::$profil === null) {
            $p = json_decode((string)@file_get_contents(self::ordner() . '/gemeinde.json'), true);
            if (!is_array($p) || empty($p['name'])) {
                throw new \RuntimeException('Gemeinde-Profil fehlt oder ist ungültig: ' . self::ordner() . '/gemeinde.json');
            }
            self::$profil = $p;
        }
        return self::$profil;
    }

    /** Wert per Pfad, z. B. get('plattform.mail') oder get('spaces.rathaus') */
    public static function get(string $pfad, $vorgabe = null)
    {
        $w = self::profil();
        foreach (explode('.', $pfad) as $teil) {
            if (!is_array($w) || !array_key_exists($teil, $w)) {
                return $vorgabe;
            }
            $w = $w[$teil];
        }
        return $w;
    }

    public static function name(): string
    {
        return self::profil()['name'];
    }

    /** „Stadt“, „Gemeinde“ oder „Markt“ */
    public static function art(): string
    {
        return self::get('art', 'Gemeinde');
    }

    /** „Stadt Uffenheim“ */
    public static function nameVoll(): string
    {
        return self::art() . ' ' . self::name();
    }

    public static function adjektiv(): string
    {
        return self::get('adjektiv', self::name() . 'er');
    }

    /** Ortsmitte (für Entfernungen, Wetter, Suche im Umkreis): ['lat' => …, 'lng' => …, 'name' => …] */
    public static function mitte(): array
    {
        return self::get('mitte');
    }

    /** Mitte der Karte des Gemeindegebiets (kann von der Ortsmitte abweichen) */
    public static function karteMitte(): array
    {
        return self::get('karte_mitte', self::mitte());
    }

    public static function ortsteile(): array
    {
        return self::get('ortsteile', []);
    }

    /** Gemeindegrenze als Liste [lat, lng] */
    public static function gebiet(): array
    {
        return self::$gebiet ??= json_decode((string)file_get_contents(self::ordner() . '/' . self::get('gebiet.datei', 'gebiet.json')), true)['ring'];
    }

    /** Rechteck um die Gemeindegrenze (Vorprüfung, Kartenausschnitt) */
    public static function gebietRechteck(): array
    {
        return self::get('gebiet.rechteck');
    }

    /** Liegt der Punkt in der Gemeinde (Gemeindegrenze mit allen Ortsteilen)? */
    public static function enthaelt(float $lat, float $lng): bool
    {
        $r = self::gebietRechteck();
        if ($lat < $r['south'] || $lat > $r['north'] || $lng < $r['west'] || $lng > $r['east']) {
            return false;
        }
        $ring = self::gebiet();
        $innen = false;
        for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
            [$aLat, $aLng] = $ring[$i];
            [$bLat, $bLng] = $ring[$j];
            if (($aLat > $lat) !== ($bLat > $lat) && $lng < ($bLng - $aLng) * ($lat - $aLat) / ($bLat - $aLat) + $aLng) {
                $innen = !$innen;
            }
        }
        return $innen;
    }

    /** Erlaubter Bereich für Kartenkacheln: nah (ab Zoom 15), mittel (13–14), weit (9–12) */
    public static function kacheln(string $stufe): array
    {
        return self::get("kacheln.$stufe");
    }

    public static function umkreisKm(): int
    {
        return (int)self::get('umkreis_km', 50);
    }

    /** URL eines Spaces nach Rolle (z. B. „rathaus“) */
    public static function space(string $rolle, ?string $vorgabe = null): ?string
    {
        return self::get("spaces.$rolle", $vorgabe);
    }

    /** „@rathaus“ → URL des Spaces mit dieser Rolle; alles andere unverändert (für Tabellen im Code) */
    public static function spaceUrl(?string $url): ?string
    {
        return $url !== null && str_starts_with($url, '@') ? self::space(substr($url, 1)) : $url;
    }

    /** Benutzername eines Systemkontos nach Rolle (z. B. „stadt“) */
    public static function konto(string $rolle, ?string $vorgabe = null): ?string
    {
        return self::get("konten.$rolle", $vorgabe);
    }

    public static function plattform(string $feld): string
    {
        return (string)self::get("plattform.$feld", '');
    }

    /** Verwaltung: wer („der Stadt“), stelle („Stadtverwaltung“), telefon, formulare_url, termin_url, termin_aemter */
    public static function verwaltung(string $feld)
    {
        return self::get("verwaltung.$feld", $feld === 'termin_aemter' ? [] : '');
    }

    /** Website ohne Protokoll, z. B. www.uffenheim.de */
    public static function websiteHost(): string
    {
        return (string)parse_url((string)self::get('website', ''), PHP_URL_HOST);
    }

    /** Ortsmitten [Name => [lat, lng]] für die Zuordnung zu Ortsteilen; erster Eintrag = Hauptort */
    public static function ortsteilMitten(): array
    {
        $m = array_filter((array)self::get('ortsteil_mitten', []), fn($v, $k) => $k[0] !== '_' && is_array($v), ARRAY_FILTER_USE_BOTH);
        return $m ?: [self::name() => [self::mitte()['lat'], self::mitte()['lng']]];
    }

    /** Website ohne „www.“, z. B. uffenheim.de (für Hinweise wie „von uffenheim.de“) */
    public static function webName(): string
    {
        return preg_replace('/^www\./', '', self::websiteHost());
    }

    /** Kennung der Website für Datensätze aus ihrem Import, z. B. „uffenheim-de-“ (uid der Veranstaltungen) */
    public static function websiteKennung(): string
    {
        return str_replace('.', '-', preg_replace('/^www\./', '', self::websiteHost())) . '-';
    }

    /** Ortsteile und Hauptort als Suchmuster (für „steht der Ort schon in der Adresse?“) */
    public static function ortsMuster(): string
    {
        $namen = array_map(fn($n) => preg_quote(mb_strtolower($n), '/'), array_merge([self::name()], self::ortsteile()));
        return '/' . implode('|', $namen) . '/iu';
    }

    /** Ortsspezifische Regeln für Uffis Systemprompt (leer, wenn das Profil keine hat) */
    public static function uffiRegeln(): string
    {
        $datei = self::get('uffi.regeln');
        if (!$datei || !is_file($pfad = self::ordner() . '/' . basename((string)$datei))) {
            return '';
        }
        return rtrim((string)file_get_contents($pfad)) . "\n";
    }

    /** Ortsname in einer Sprache und Beugung (nom/gen/pre, voll = „Stadt Uffenheim“); ohne Eintrag die deutsche Form */
    public static function nameIn(?string $sprache = null, string $fall = 'nom'): string
    {
        $sprache = substr($sprache ?? (Yii::$app->language ?? 'de'), 0, 2);
        $n = self::get("namen.$sprache");
        $deutsch = $fall === 'voll' ? self::nameVoll() : self::name();
        if (!is_array($n)) {
            return $deutsch;
        }
        return $n[$fall] ?? ($fall === 'voll' ? $deutsch : ($n['nom'] ?? $deutsch));
    }

    /** Name des KI-Assistenten (Uffenheim: „Uffi“) in einer Sprache; ohne Eintrag der deutsche/lateinische Name */
    public static function assistent(?string $sprache = null): string
    {
        $sprache = substr($sprache ?? (Yii::$app->language ?? 'de'), 0, 2);
        return (string)(self::get("assistent.namen.$sprache") ?: self::get('assistent.name', 'Uffi'));
    }

    /** Bezeichnung des Rats je Gemeindeart (Profil „rat“ überschreibt: name, personen, namen.<sprache>) */
    private const RAT = [
        'Stadt' => ['name' => 'Stadtrat', 'personen' => 'Stadträtinnen und Stadträten',
            'namen' => ['en' => 'City council', 'ru' => 'Городской совет', 'uk' => 'Міська рада', 'ar' => 'مجلس المدينة', 'tr' => 'Belediye meclisi']],
        'Gemeinde' => ['name' => 'Gemeinderat', 'personen' => 'Gemeinderätinnen und Gemeinderäten',
            'namen' => ['en' => 'Municipal council', 'ru' => 'Совет общины', 'uk' => 'Рада громади', 'ar' => 'المجلس البلدي', 'tr' => 'Belediye meclisi']],
        'Markt' => ['name' => 'Marktgemeinderat', 'personen' => 'Marktgemeinderätinnen und Marktgemeinderäten',
            'namen' => ['en' => 'Municipal council', 'ru' => 'Совет общины', 'uk' => 'Рада громади', 'ar' => 'المجلس البلدي', 'tr' => 'Belediye meclisi']],
    ];

    /** „Stadtrat“ / „Gemeinderat“ in der Sprache (Anfang groß, wie in Überschriften); $teil = 'personen' für „Stadträtinnen und Stadträten“ */
    public static function rat(?string $sprache = null, string $teil = 'name'): string
    {
        $sprache = substr($sprache ?? (Yii::$app->language ?? 'de'), 0, 2);
        $vorgabe = self::RAT[self::art()] ?? self::RAT['Gemeinde'];
        if ($teil === 'name' && $sprache !== 'de') {
            $wert = self::get("rat.namen.$sprache") ?: ($vorgabe['namen'][$sprache] ?? null);
            if ($wert) {
                return (string)$wert;
            }
        }
        return (string)(self::get("rat.$teil") ?: $vorgabe[$teil]);
    }

    /** Eigenes Bild des Assistenten (gemeinden/<slug>/assistent.svg) oder null = Standardbild des Moduls */
    public static function assistentBild(): ?string
    {
        $pfad = self::ordner() . '/assistent.svg';
        return is_file($pfad) ? $pfad : null;
    }

    /** „Rund um Uffni e. V. (in Gründung)“ */
    public static function betreiberVoll(): string
    {
        $z = self::plattform('betreiber_zusatz');
        return self::plattform('betreiber') . ($z !== '' ? " ($z)" : '');
    }

    /**
     * Längere Texte (Rechtstexte in legal/, Hilfeseiten) mit {{schlüssel}}-Platzhaltern füllen: alle Schlüssel aus
     * platzhalter() (ort, ort_de, ort_gen, ort_pre, ort_voll, ort_adj, plz, website, plattform, betreiber, betreiber_voll,
     * betreiber_ort …) und zusätzlich plattform_url, plattform_host, betreiber_strasse, betreiber_zusatz, mail, website_host.
     * Andere {{…}} (z. B. {{url:…}} der Hilfeseiten) bleiben stehen.
     */
    public static function vorlage(string $text, ?string $sprache = null): string
    {
        $werte = self::platzhalter($sprache) + [
            'plattform_url' => self::plattform('url'),
            'plattform_host' => (string)parse_url(self::plattform('url'), PHP_URL_HOST),
            'betreiber_strasse' => self::plattform('strasse'),
            'betreiber_zusatz' => self::plattform('betreiber_zusatz'),
            'mail' => self::plattform('mail'),
            'website_host' => self::websiteHost(),
            'farbe_primaer' => (string)self::get('design.primaer', '#446e88'),
            'farbe_akzent' => (string)self::get('design.akzent', '#7c1922'),
        ] + self::farbtoene();
        return preg_replace_callback('/\{\{([a-z_]+)\}\}/', fn($m) => array_key_exists($m[1], $werte) ? (string)$werte[$m[1]] : $m[0], $text);
    }

    /**
     * Abgeleitete Farbtöne für design/ios.scss (CSS-Variablen --g-…, genutzt von „Uffi frisch“ und Barrierefreiheit).
     * Vorgaben = Uffenheimer Stahlblau/Bordeaux; ein Profil setzt sie unter design.* als Hex-Wert, *_rgb wird daraus berechnet.
     */
    public static function farbtoene(): array
    {
        $vorgaben = [
            'tief' => '#2b4a5f', 'zart' => '#e3edf3', 'hell' => '#5d8aa6', 'schatten' => null,
            'nacht' => '#9cc3dc', 'nacht_text' => '#cfe1ec', 'nacht_rand' => '#7fa9c4', 'nacht_zart' => '#78a5c3',
            'akzent_zart' => '#f6e4e5', 'akzent_nacht' => '#f08a93', 'akzent_nacht_zart' => '#dc5a64',
            'hauch' => '#f0f5f8', 'nacht_leiste' => '#1f3647',
            // Seitenhintergrund, Eingabefelder, Zweitflächen und die zweite Farbwolke (Uffenheim: Sand und Plattform-Grün)
            'sand' => '#f5f1ea', 'feld' => '#f3efe7', 'flaeche' => '#faf8f4', 'wolke' => '#91b80f',
            // Verlaufsenden von Kopfleiste und Knöpfen: in Uffenheim zwei fast gleiche Blautöne, sonst design.hell
            'hell_leiste' => self::get('design.hell') ? null : '#55819c',
            'hell_knopf' => self::get('design.hell') ? null : '#5583a0',
        ];
        $rgb = static function (string $hex): string {
            $h = ltrim($hex, '#');
            if (!preg_match('/^[0-9a-fA-F]{6}$/', $h)) {
                return '0, 0, 0';
            }
            return implode(', ', array_map('hexdec', str_split($h, 2)));
        };
        $w = [];
        foreach ($vorgaben as $k => $v) {
            $w[$k] = (string)self::get('design.' . $k, $v ?? '');
        }
        foreach (['schatten' => 'tief', 'hell_leiste' => 'hell', 'hell_knopf' => 'hell'] as $k => $ersatz) {
            if ($w[$k] === '') {
                $w[$k] = $w[$ersatz];
            }
        }
        $aus = [];
        foreach (['tief', 'zart', 'hell', 'hell_leiste', 'hell_knopf', 'hauch', 'nacht', 'nacht_text', 'nacht_rand', 'nacht_leiste', 'akzent_zart', 'akzent_nacht', 'sand', 'feld', 'flaeche'] as $k) {
            $aus['farbe_' . $k] = $w[$k];
        }
        $aus['farbe_rgb'] = $rgb((string)self::get('design.primaer', '#446e88'));
        $aus['farbe_akzent_rgb'] = $rgb((string)self::get('design.akzent', '#7c1922'));
        $aus['farbe_schatten_rgb'] = $rgb($w['schatten']);
        $aus['farbe_nacht_zart_rgb'] = $rgb($w['nacht_zart']);
        $aus['farbe_akzent_nacht_zart_rgb'] = $rgb($w['akzent_nacht_zart']);
        $aus['farbe_wolke_rgb'] = $rgb($w['wolke']);
        return $aus;
    }

    /**
     * Rechtstext aus der Vorlage: gemeinden/<slug>/legal/<datei> (falls vorhanden, eigener Text der Instanz),
     * sonst $standardOrdner/<datei>, mit vorlage() gefüllt.
     */
    public static function rechtstext(string $datei, string $standardOrdner, string $sprache = 'de'): string
    {
        $eigen = self::ordner() . '/legal/' . basename($datei);
        $pfad = is_file($eigen) ? $eigen : rtrim($standardOrdner, '/') . '/' . basename($datei);
        return self::vorlage((string)file_get_contents($pfad), $sprache);
    }

    /** Platzhalter für Texte mit Ortsbezug (siehe Klassenkommentar) */
    public static function platzhalter(?string $sprache = null): array
    {
        return [
            'ort' => self::nameIn($sprache),
            'ort_de' => self::name(), // deutscher Name, z. B. in Adressen
            'ort_gen' => self::nameIn($sprache, 'gen'),
            'ort_pre' => self::nameIn($sprache, 'pre'),
            'ort_art' => self::art(),
            'ort_voll' => self::nameIn($sprache, 'voll'),
            'ort_adj' => self::adjektiv(),
            'plz' => (string)self::get('plz', ''),
            'website' => preg_replace('/^www\./', '', self::websiteHost()), // z. B. uffenheim.de
            'plattform' => self::plattform('name'),
            'betreiber' => self::plattform('betreiber'),
            'betreiber_voll' => self::betreiberVoll(),
            'betreiber_ort' => self::plattform('ort'),
            'assistent' => self::assistent($sprache),
            'assistent_de' => self::assistent('de'), // lateinischer Name (manche Übersetzungen und die Hilfeseiten schreiben ihn so)
            'rat' => self::rat($sprache), // „Stadtrat“ / „Gemeinderat“, in der Zielsprache
            'rat_de' => self::rat('de'),
            'rat_personen' => self::rat('de', 'personen'),
        ];
    }

    /**
     * Yii::t mit den Orts-Platzhaltern. Ohne Übersetzung erscheint der deutsche Text – dann auch der deutsche Ortsname
     * (sonst stünde „Wichtiges für ganz Уффенхайм“ in der russischen Oberfläche).
     */
    public static function t(string $kategorie, string $text, array $p = [], ?string $sprache = null): string
    {
        $sprache ??= Yii::$app->language;
        $namen = $sprache;
        if (!str_starts_with((string)$sprache, 'de') && Yii::t($kategorie, $text, [], $sprache) === $text) {
            $namen = 'de'; // keine Übersetzung vorhanden
        }
        return Yii::t($kategorie, $text, $p + self::platzhalter($namen), $sprache);
    }
}
