<?php

namespace humhub\modules\ausflug\components;

use Yii;

/** Lesen der von scripts/bayerncloud.py geschriebenen Datei (im Cache, solange sie sich nicht ändert) */
class Daten
{
    private static ?array $daten = null;

    public static function alle(): array
    {
        if (self::$daten !== null) {
            return self::$daten;
        }
        $datei = Yii::$app->getModule('ausflug')->datei;
        $mtime = @filemtime($datei);
        if (!$mtime) {
            return self::$daten = ['stand' => null, 'eintraege' => []];
        }
        $key = 'ausflug-daten-' . $mtime;
        $d = Yii::$app->cache->get($key);
        if (!is_array($d)) {
            $d = json_decode((string)@file_get_contents($datei), true);
            if (!is_array($d) || !isset($d['eintraege'])) {
                return self::$daten = ['stand' => null, 'eintraege' => []];
            }
            $nachId = [];
            foreach ($d['eintraege'] as $e) {
                $nachId[$e['id']] = $e;
            }
            $d['eintraege'] = $nachId;
            Yii::$app->cache->set($key, $d, 86400 * 3);
        }
        return self::$daten = $d;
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

    /** Einträge nach Rubrik, Suchwort und Höchstentfernung; Veranstaltungen nach Datum, sonst nach Entfernung */
    public static function filtern(string $rubrik, string $q = '', int $maxKm = 0): array
    {
        $q = mb_strtolower(trim($q));
        $out = [];
        foreach (self::alle()['eintraege'] as $e) {
            if ($rubrik !== '' && $e['rubrik'] !== $rubrik) {
                continue;
            }
            if ($maxKm > 0 && $e['km'] > $maxKm) {
                continue;
            }
            if ($q !== '' && !str_contains(mb_strtolower($e['name'] . ' ' . ($e['ort'] ?? '') . ' ' . ($e['ort_name'] ?? '') . ' ' . $e['text']), $q)) {
                continue;
            }
            if (($e['rubrik'] === 'veranstaltungen') && strtotime($e['ende']) < time()) {
                continue;
            }
            $out[] = $e;
        }
        usort($out, fn($a, $b) => $rubrik === 'veranstaltungen'
            ? [self::laufend($a), $a['start'], $a['km']] <=> [self::laufend($b), $b['start'], $b['km']]
            : $a['km'] <=> $b['km']);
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

    /** Anzahl je Rubrik (für die Reiter) */
    public static function anzahl(): array
    {
        $n = [];
        foreach (self::alle()['eintraege'] as $e) {
            if ($e['rubrik'] === 'veranstaltungen' && strtotime($e['ende']) < time()) {
                continue;
            }
            $n[$e['rubrik']] = ($n[$e['rubrik']] ?? 0) + 1;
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
