<?php

namespace humhub\modules\ausflug\components;

use humhub\modules\designwahl\components\Gemeinde;
use Yii;

/**
 * Lesen der von scripts/bayerncloud.py (BayernCloud) und scripts/ausflugsziele.py (Blog „Ausflugsziele Uffenheim“)
 * geschriebenen Dateien (im Cache, solange sie sich nicht ändern) sowie der Sehenswürdigkeiten der eigenen Gemeinde
 * (designwahl/gemeinden/<slug>/sehenswert.json, optional, quelle „stadt“; stehen in den Listen zuerst). „stand“ = Stand der BayernCloud.
 */
class Daten
{
    private static ?array $daten = null;

    public static function alle(): array
    {
        if (self::$daten !== null) {
            return self::$daten;
        }
        $modul = Yii::$app->getModule('ausflug');
        $mtime = @filemtime($modul->datei);
        $mtimeWp = (int)@filemtime($modul->dateiBlog);
        $dateiStadt = Gemeinde::ordner() . '/sehenswert.json';
        $mtimeStadt = (int)@filemtime($dateiStadt);
        if (!$mtime && !$mtimeWp && !$mtimeStadt) {
            return self::$daten = ['stand' => null, 'eintraege' => [], 'versteckt' => []];
        }
        $key = 'ausflug-daten-' . (int)$mtime . '-' . $mtimeWp . '-' . $mtimeStadt;
        $d = Yii::$app->cache->get($key);
        if (!is_array($d)) {
            $bc = $mtime ? json_decode((string)@file_get_contents($modul->datei), true) : null;
            $wp = $mtimeWp ? json_decode((string)@file_get_contents($modul->dateiBlog), true) : null;
            $d = ['stand' => $bc['stand'] ?? ($wp['stand'] ?? null), 'stand_blog' => $wp['stand'] ?? null,
                'eintraege' => [], 'versteckt' => []];
            foreach ($bc['eintraege'] ?? [] as $e) {
                $d['eintraege'][$e['id']] = $e;
            }
            // Blog-Einträge (Familien-Ausflugsziele); gleicher Ort aus der BayernCloud wird in den Listen ausgeblendet
            foreach ($wp['eintraege'] ?? [] as $e) {
                $d['eintraege'][$e['id']] = $e;
                if (!empty($e['bc'])) {
                    $d['versteckt'][$e['bc']] = $e['id'];
                }
            }
            // Sehenswürdigkeiten der eigenen Gemeinde und ihrer Ortsteile, von Hand gepflegt; „rang“ = Reihenfolge der Datei
            $stadt = $mtimeStadt ? json_decode((string)@file_get_contents($dateiStadt), true) : null;
            foreach (array_values($stadt['eintraege'] ?? []) as $rang => $e) {
                $d['eintraege'][$e['id']] = $e + ['quelle' => 'stadt', 'rang' => $rang, 'kurz' => self::kurz($e['text']),
                    'km' => self::entfernung((float)$e['lat'], (float)$e['lng'])];
                if (!empty($e['bc'])) {
                    $d['versteckt'][$e['bc']] = $e['id'];
                }
            }
            Yii::$app->cache->set($key, $d, 86400 * 3);
        }
        return self::$daten = $d;
    }

    /** Anriss: ganze Wörter bis 220 Zeichen */
    private static function kurz(string $text): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($t) <= 220 ? $t : preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, 219)) . ' …';
    }

    /** Luftlinie in km ab der Ortsmitte */
    private static function entfernung(float $lat, float $lng): float
    {
        $m = Gemeinde::mitte();
        return round(hypot(($lat - $m['lat']) * 111.3, ($lng - $m['lng']) * 111.3 * cos(deg2rad($m['lat']))), 1);
    }

    /** Sehenswürdigkeit der eigenen Gemeinde (steht in den Listen zuerst) */
    public static function ausDerStadt(array $e): bool
    {
        return ($e['quelle'] ?? '') === 'stadt';
    }

    /** Blog-Eintrag, der denselben Ort wie dieser BayernCloud-Eintrag beschreibt (oder null) */
    public static function blogZu(string $bcId): ?array
    {
        $id = self::alle()['versteckt'][$bcId] ?? null;
        return $id ? self::eintrag($id) : null;
    }

    public static function eintrag(string $id): ?array
    {
        return self::alle()['eintraege'][$id] ?? null;
    }

    public static function stand(): ?int
    {
        $s = self::alle()['stand'] ?? null;
        return $s ? strtotime($s) : null;
    }

    public static function veraltet(): bool
    {
        $s = self::stand();
        return $s === null || $s < time() - Yii::$app->getModule('ausflug')->veraltetNachStunden * 3600;
    }

    /** Einträge nach Rubrik, Suchwort und Höchstentfernung; Veranstaltungen nach Datum, sonst zuerst die eigene Gemeinde, dann nach Entfernung */
    public static function filtern(string $rubrik, string $q = '', int $maxKm = 0): array
    {
        $q = mb_strtolower(trim($q));
        $out = [];
        $versteckt = self::alle()['versteckt'];
        foreach (self::alle()['eintraege'] as $e) {
            if (isset($versteckt[$e['id']])) {
                continue;
            }
            if ($rubrik !== '' && $e['rubrik'] !== $rubrik) {
                continue;
            }
            if ($maxKm > 0 && $e['km'] > $maxKm) {
                continue;
            }
            if ($q !== '' && !str_contains(mb_strtolower($e['name'] . ' ' . ($e['ort'] ?? '') . ' ' . ($e['ort_name'] ?? '') . ' ' . implode(' ', $e['merkmale'] ?? []) . ' ' . $e['text']), $q)) {
                continue;
            }
            if (($e['rubrik'] === 'veranstaltungen') && strtotime($e['ende']) < time()) {
                continue;
            }
            $out[] = $e;
        }
        usort($out, fn($a, $b) => $rubrik === 'veranstaltungen'
            ? [self::laufend($a), $a['start'], $a['km']] <=> [self::laufend($b), $b['start'], $b['km']]
            : [$a['rang'] ?? PHP_INT_MAX, $a['km']] <=> [$b['rang'] ?? PHP_INT_MAX, $b['km']]);
        return $out;
    }

    /** Hat schon begonnen und dauert mehrere Tage (Ausstellung, Markt) → in der Liste nach den kommenden Terminen */
    public static function laufend(array $e): bool
    {
        if (!isset($e['start'])) {
            return false;
        }
        $a = strtotime($e['start']);
        return $a <= time() && strtotime($e['ende']) - $a > 2 * 86400;
    }

    /** Anzahl je Rubrik bis zur Höchstentfernung (für die Reiter); Rubriken ohne Treffer in der Nähe stehen mit 0 darin */
    public static function anzahl(int $maxKm = 0): array
    {
        $n = [];
        $versteckt = self::alle()['versteckt'];
        foreach (self::alle()['eintraege'] as $e) {
            if (isset($versteckt[$e['id']])) {
                continue;
            }
            if ($e['rubrik'] === 'veranstaltungen' && strtotime($e['ende']) < time()) {
                continue;
            }
            $n[$e['rubrik']] = ($n[$e['rubrik']] ?? 0) + ($maxKm > 0 && $e['km'] > $maxKm ? 0 : 1);
        }
        return $n;
    }

    /** „Sa., 20.03.2027, 20:00 Uhr“ bzw. Zeitraum „bis 17.01.2027“ bei mehrtägigen Ausstellungen */
    public static function terminText(string $start, string $ende): string
    {
        $a = strtotime($start);
        $b = strtotime($ende);
        $fmt = Yii::$app->formatter;
        $tag = fn($t) => $fmt->asDate($t, 'EEE, dd.MM.yyyy');
        $zeit = fn($t) => date('H:i', $t) === '00:00' ? '' : ', ' . $fmt->asTime($t, 'HH:mm');
        if (date('Y-m-d', $a) === date('Y-m-d', $b) || $b - $a < 86400 && date('H', $b) < 6) {
            return $tag($a) . $zeit($a);
        }
        if ($a <= time()) {
            return Yii::t('AusflugModule.base', 'läuft bis {datum}', ['datum' => $fmt->asDate($b, 'dd.MM.yyyy')]);
        }
        return $fmt->asDate($a, 'dd.MM.') . ' – ' . $fmt->asDate($b, 'dd.MM.yyyy');
    }
}
