<?php

namespace humhub\modules\nachbarn\components;

use humhub\modules\nachbarn\models\Eintrag;
use humhub\modules\nachbarn\Module;
use Yii;

/**
 * Liest die öffentlichen Gemeindeseiten von Heimat-Info. Die Seiten sind mit Nuxt gebaut und enthalten die Daten
 * als JSON im Element __NUXT_DATA__ (Format „devalue“: ein flaches Array, Werte verweisen per Index aufeinander).
 * Je Gemeinde: Neuigkeiten Seite 1+2 (je 10 Einträge) und Veranstaltungen Seite 1 (nächste Termine).
 */
class Abruf
{
    public const AGENT = 'Mozilla/5.0 (compatible; UffiApp-Nachbargemeinden; +https://uffni.app)';

    /** @var string[] Protokollzeilen */
    public array $protokoll = [];

    public function __construct(private Module $modul, private bool $probelauf = false)
    {
    }

    /** @return array{neu: int, geaendert: int, fehler: int} */
    public function alle(): array
    {
        $summe = ['neu' => 0, 'geaendert' => 0, 'fehler' => 0];
        foreach (array_keys($this->modul->gemeinden) as $slug) {
            try {
                $r = $this->gemeinde($slug);
                $summe['neu'] += $r['neu'];
                $summe['geaendert'] += $r['geaendert'];
            } catch (\Throwable $e) {
                $summe['fehler']++;
                $this->protokoll[] = "! $slug: " . $e->getMessage();
                Yii::warning("Nachbargemeinde $slug: " . $e->getMessage(), 'nachbarn');
            }
        }
        if (!$this->probelauf) {
            if ($summe['fehler'] === 0) {
                $this->modul->settings->set('letzterAbruf', time());
            }
            $this->aufraeumen();
        }
        return $summe;
    }

    /** @return array{neu: int, geaendert: int} */
    public function gemeinde(string $slug): array
    {
        $pfad = '/gemeinden/' . rawurlencode($slug);
        $eintraege = [];
        $orgs = [];
        $kategorien = [];
        $gemeinde = null;
        foreach ([$pfad, $pfad . '?page=2', $pfad . '/veranstaltungen'] as $i => $url) {
            if ($i > 0) {
                sleep(1);
            }
            $daten = self::nuxtDaten($this->laden($this->modul->basisUrl . $url))['data'] ?? [];
            foreach ($daten as $schluessel => $wert) {
                if (!is_array($wert)) {
                    continue;
                }
                if (str_ends_with($schluessel, 'organizations')) {
                    foreach ($wert as $o) {
                        $orgs[$o['id'] ?? ''] = $o;
                    }
                } elseif (str_ends_with($schluessel, 'categories')) {
                    foreach ($wert as $k) {
                        $kategorien[$k['id'] ?? ''] = $k['name'] ?? '';
                    }
                } elseif (str_ends_with($schluessel, 'commune' . $slug) && isset($wert['slug'])) {
                    $gemeinde = $wert;
                } elseif (isset($wert['data'], $wert['header']) && is_array($wert['data'])) {
                    foreach ($wert['data'] as $e) {
                        if (is_array($e) && isset($e['id'], $e['title'])) {
                            $eintraege[$e['id']] = $e;
                        }
                    }
                }
            }
        }
        if ($eintraege === []) {
            throw new \RuntimeException('keine Einträge gefunden (Seitenaufbau geändert?)');
        }
        if ($gemeinde !== null && !$this->probelauf) {
            $website = null;
            foreach ($orgs as $o) {
                if (trim($o['name'] ?? '') === trim($gemeinde['name'] ?? '') && !empty($o['websiteUrl'])) {
                    $website = $o['websiteUrl'];
                }
            }
            $this->modul->settings->set('gemeinde.' . $slug, json_encode([
                'name' => $gemeinde['name'] ?? null,
                'website' => is_string($website) && str_starts_with($website, 'http') ? $website : null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $neu = $geaendert = 0;
        foreach ($eintraege as $e) {
            if (($e['status'] ?? 'Published') !== 'Published'
                || (!empty($e['visibleUntil']) && strtotime($e['visibleUntil']) < time())) {
                // Von der Gemeinde zurückgezogen oder abgelaufen: auch bei uns nicht mehr zeigen
                if (!$this->probelauf && Eintrag::deleteAll(['hi_id' => $e['id'], 'gemeinde' => $slug])) {
                    $this->protokoll[] = "- $slug: " . self::text($e['title'] ?? '') . ' (zurückgezogen)';
                }
                continue;
            }
            $org = $orgs[$e['organizationId'] ?? ''] ?? [];
            $kategorie = $kategorien[$org['categoryId'] ?? ''] ?? null;
            $werte = [
                'gemeinde' => $slug,
                'typ' => ($e['type'] ?? '') === 'Event' ? 'Event' : 'Default',
                'titel' => mb_substr(self::text($e['title']), 0, 255),
                'anriss' => self::anriss($e['contentPreview'] ?? ''),
                'absender' => mb_substr(self::text($org['name'] ?? ''), 0, 255) ?: null,
                'kategorie' => $kategorie ? mb_substr($kategorie, 0, 100) : null,
                'ort' => mb_substr(self::text($e['location'] ?? ''), 0, 255) ?: null,
                'beginn' => self::lokal($e['startDate'] ?? null),
                'ende' => self::lokal($e['endDate'] ?? null),
                'anhaenge' => json_encode(self::dokumente($e['attachments'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'erstellt' => self::lokal($e['createdOn'] ?? null) ?? date('Y-m-d H:i:s'),
            ];
            $werte['art'] = self::art($werte, $org['name'] ?? '');
            $eintrag = Eintrag::findOne(['hi_id' => $e['id']]) ?? new Eintrag(['hi_id' => $e['id']]);
            $war = $eintrag->isNewRecord;
            $eintrag->setAttributes($werte, false);
            $dirty = $eintrag->getDirtyAttributes();
            if ($war) {
                $neu++;
                $this->protokoll[] = "+ $slug: {$werte['titel']}";
            } elseif ($dirty !== []) {
                $geaendert++;
                $this->protokoll[] = "~ $slug: {$werte['titel']} (" . implode(', ', array_keys($dirty)) . ')';
            }
            if (!$this->probelauf) {
                $eintrag->abgerufen = date('Y-m-d H:i:s');
                $eintrag->save(false);
            }
        }
        return ['neu' => $neu, 'geaendert' => $geaendert];
    }

    private function aufraeumen(): void
    {
        $grenze = date('Y-m-d H:i:s', strtotime('-' . $this->modul->aufbewahrenTage . ' days'));
        $gestern = date('Y-m-d H:i:s', strtotime('-1 day'));
        Eintrag::deleteAll(['and', ['<', 'erstellt', $grenze],
            ['or', ['beginn' => null], ['<', 'COALESCE(ende, beginn)', $gestern]]]);
        // Gemeinden, die aus der Liste genommen wurden
        Eintrag::deleteAll(['not in', 'gemeinde', array_keys($this->modul->gemeinden)]);
    }

    public static function art(array $w, string $orgName): string
    {
        $titel = $w['titel'];
        if (stripos($orgName, 'Warnmeldung') !== false || preg_match('/\b(Sirene|Probealarm|Unwetter|Warnung|Hochwasser|Trinkwasser|Abkochgebot)/iu', $titel)) {
            return 'warnung';
        }
        if ($w['typ'] === 'Event') {
            return 'termin';
        }
        if (preg_match('/(Mitteilungsblatt|Amtsblatt|Gemeindeblatt|Gemeindebote)/iu', $titel)) {
            return 'mitteilungsblatt';
        }
        if ($w['kategorie'] === 'Die Rathaus-Infos') {
            return 'rathaus';
        }
        if ($w['kategorie'] === 'Vereine') {
            return 'verein';
        }
        return 'sonstiges';
    }

    private function laden(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => self::AGENT,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $html = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $fehler = curl_error($ch);
        curl_close($ch);
        if (!is_string($html) || $code !== 200) {
            throw new \RuntimeException("$url: HTTP $code $fehler");
        }
        return $html;
    }

    /** __NUXT_DATA__ (devalue) in ein normales Array verwandeln */
    public static function nuxtDaten(string $html): array
    {
        if (!preg_match('~<script[^>]*id="__NUXT_DATA__"[^>]*>(.*?)</script>~s', $html, $m)) {
            throw new \RuntimeException('__NUXT_DATA__ fehlt');
        }
        $flach = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $fertig = [];
        $tiefe = 0;
        $los = function ($i) use (&$los, &$fertig, &$tiefe, $flach) {
            if (!is_int($i) || $i < 0 || !array_key_exists($i, $flach)) {
                return null;
            }
            if (array_key_exists($i, $fertig)) {
                return $fertig[$i];
            }
            if (++$tiefe > 200) {
                throw new \RuntimeException('__NUXT_DATA__ zu tief verschachtelt');
            }
            $fertig[$i] = null; // gegen Zyklen
            $v = $flach[$i];
            if (is_array($v) && array_is_list($v)) {
                $typ = $v[0] ?? null;
                if (is_string($typ) && in_array($typ, ['ShallowReactive', 'Reactive', 'Ref', 'ShallowRef'], true)) {
                    $r = $los($v[1] ?? -1);
                } elseif (is_string($typ) && in_array($typ, ['EmptyRef', 'EmptyShallowRef'], true)) {
                    $r = null;
                } elseif ($typ === 'Date') {
                    $r = $v[1] ?? null;
                } elseif ($typ === 'Set') {
                    $r = array_map($los, array_slice($v, 1));
                } else {
                    $r = array_map($los, $v);
                }
            } elseif (is_array($v)) {
                $r = [];
                foreach ($v as $k => $x) {
                    $r[$k] = $los($x);
                }
            } else {
                $r = $v;
            }
            $tiefe--;
            return $fertig[$i] = $r;
        };
        $r = $los(0);
        return is_array($r) ? $r : [];
    }

    public static function text($s): string
    {
        $s = html_entity_decode(strip_tags((string)$s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** Kurzer Anriss (Heimat-Info kürzt schon auf ca. 200 Zeichen mit „…“): auf ganze Wörter, max. 180 Zeichen */
    public static function anriss($s): ?string
    {
        $s = rtrim(self::text($s), '…. ');
        if ($s === '') {
            return null;
        }
        if (mb_strlen($s) > 180) {
            $s = mb_substr($s, 0, 180);
            $s = preg_replace('/\s+\S*$/u', '', $s) ?: $s;
        }
        return $s . ' …';
    }

    /** UTC-Zeitstempel von Heimat-Info → Ortszeit (Europe/Berlin) als Y-m-d H:i:s */
    public static function lokal($iso): ?string
    {
        if (!is_string($iso) || $iso === '') {
            return null;
        }
        try {
            $d = new \DateTimeImmutable($iso);
        } catch (\Exception) {
            return null;
        }
        return $d->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i:s');
    }

    /** Nur Dokumente (PDF), keine Bilder */
    public static function dokumente($liste): array
    {
        $r = [];
        foreach (is_array($liste) ? $liste : [] as $a) {
            $url = (string)($a['url'] ?? '');
            if (($a['type'] ?? '') === 'Document' && preg_match('~^https://[a-z0-9.-]+\.(blob\.core\.windows\.net|heimat-info\.de)/~i', $url)) {
                $r[] = ['url' => $url, 'name' => mb_substr(self::text($a['filename'] ?? ''), 0, 120) ?: 'Dokument'];
            }
        }
        return $r;
    }
}
