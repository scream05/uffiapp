<?php

namespace humhub\modules\eilmeldung\components;

use humhub\modules\eilmeldung\models\Eilmeldung;
use Yii;

/**
 * Amtliche Warnungen aus NINA (https://warnung.bund.de/api31, Doku https://nina.api.bund.dev) für den Landkreis
 * als Eilmeldungen: neue Warnung (msgType Alert) ab der Schwere in Module::$ninaSchwere → Eilmeldung + Push;
 * Aktualisierungen (Update) nur als Eilmeldung ohne Push; verschwindet eine Warnung aus der Liste, endet ihre Eilmeldung.
 * Crontab alle 5 Minuten (eilmeldung/nina).
 */
class Nina
{
    private const API = 'https://warnung.bund.de/api31';

    /** @return string[] Meldungen fürs Log; null-Liste = Abruf gestört (dann nichts beenden) */
    public static function abgleich(bool $dryRun = false): array
    {
        $m = Versand::module();
        $liste = self::get(self::API . '/dashboard/' . $m->ars . '.json');
        if (!is_array($liste)) {
            return ['! NINA nicht abrufbar'];
        }
        $log = [];
        $ids = [];
        foreach ($liste as $w) {
            $idVoll = $id = (string)($w['id'] ?? '');
            $data = $w['payload']['data'] ?? [];
            if ($id === '' || ($data['msgType'] ?? '') === 'Cancel' || ($data['valid'] ?? true) === false) {
                continue;
            }
            $ids[] = $id = mb_substr($id, 0, 150); // so lang ist die Spalte quelle_id
            $anbieter = (string)($data['provider'] ?? '');
            $schwere = (string)($data['severity'] ?? '');
            $bekannt = Eilmeldung::findOne(['quelle_id' => $id]);
            if ($bekannt !== null) {
                // Gilt laut NINA weiter, läuft bei uns aber ab, oder der Text fehlt noch: nachladen
                $ohneText = str_starts_with((string)$bekannt->text, 'Quelle:');
                if ($bekannt->beendet_am === null && !$dryRun && ($ohneText || strtotime($bekannt->gueltig_bis) < time() + 600)) {
                    $info = self::get(self::API . '/warnings/' . rawurlencode($idVoll) . '.json')['info'][0] ?? null;
                    $bis = max(self::ablauf($info ?? []), time() + 3600); // solange sie gelistet ist, bleibt sie sichtbar
                    $werte = strtotime($bekannt->gueltig_bis) < $bis ? ['gueltig_bis' => date('Y-m-d H:i:s', $bis)] : [];
                    $bekannt->updateAttributes($werte + ($ohneText && $info ? ['text' => self::beschreibung($info, $anbieter)] : []));
                    $log[] = "~ $id: verlängert bis {$bekannt->gueltig_bis}" . ($ohneText ? ', Text nachgeladen' : '');
                }
                continue;
            }
            if (!self::relevant($data)) {
                continue;
            }
            $detail = self::get(self::API . '/warnings/' . rawurlencode($idVoll) . '.json');
            $info = $detail['info'][0] ?? [];
            $titel = (string)($w['i18nTitle']['de'] ?? $data['headline'] ?? $info['headline'] ?? 'Amtliche Warnung');
            $e = new Eilmeldung([
                'art' => $anbieter === 'DWD' ? 'unwetter' : 'warnung',
                'titel' => mb_substr($titel, 0, 150),
                'text' => self::beschreibung($info, $anbieter),
                'gueltig_bis' => date('Y-m-d H:i:s', self::ablauf($info)),
                'quelle' => 'nina',
                'quelle_id' => $id,
                'schwere' => $schwere,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            // Aktualisierung: Push nur, wenn sie schwerer ist als alles, was dazu in den letzten 24 Stunden schon gemeldet wurde
            $push = ($data['msgType'] ?? 'Alert') === 'Alert';
            if (!$push) {
                $rang = fn($s) => (int)array_search($s, ['', 'Minor', 'Moderate', 'Severe', 'Extreme'], true);
                $bisher = Eilmeldung::find()->select('schwere')->where(['quelle' => 'nina', 'art' => $e->art])
                    ->andWhere(['>=', 'created_at', date('Y-m-d H:i:s', time() - 86400)])->column();
                $push = $rang($schwere) > max(array_map($rang, $bisher) ?: [0]);
            }
            $log[] = "+ $id ($anbieter, $schwere, " . ($data['msgType'] ?? '?') . "): $titel" . ($push ? ' → Push' : ' (Aktualisierung, kein Push)');
            if ($dryRun) {
                continue;
            }
            if (!$e->save()) {
                $log[] = '! ' . json_encode($e->getErrors(), JSON_UNESCAPED_UNICODE);
                continue;
            }
            if ($push) {
                try {
                    Versand::senden($e);
                } catch (\Throwable $ex) { // die übrigen Warnungen trotzdem übernehmen
                    Yii::error($ex, 'eilmeldung');
                    $log[] = "! $id: Push fehlgeschlagen: " . $ex->getMessage();
                }
            }
        }
        // Nicht mehr gelistet: beendet
        foreach (Eilmeldung::find()->where(['quelle' => 'nina', 'beendet_am' => null])->andWhere(['not in', 'quelle_id', $ids ?: ['-']])->all() as $alt) {
            $log[] = "- {$alt->quelle_id}: nicht mehr gelistet, beendet";
            if (!$dryRun) {
                $alt->updateAttributes(['beendet_am' => date('Y-m-d H:i:s')]);
            }
        }
        if ($log && !$dryRun) {
            Versand::geaendert();
        }
        return $log;
    }

    private static function ablauf(array $info): int
    {
        return (!empty($info['expires']) ? strtotime($info['expires']) : 0) ?: strtotime('+12 hours');
    }

    private static function beschreibung(array $info, string $anbieter): string
    {
        return trim(self::text($info['description'] ?? '', 1200)
            . (!empty($info['instruction']) ? "\n\nEmpfehlung: " . self::text($info['instruction'], 600) : '')
            . "\n\nQuelle: " . ($anbieter ?: 'NINA') . ' über die Warn-App NINA (warnung.bund.de)');
    }

    /** Kommt diese Warnung (payload.data aus der NINA-Liste) als Eilmeldung? Schwere je Anbieter, siehe Module::$ninaSchwere */
    public static function relevant(array $data): bool
    {
        $m = Versand::module();
        if (($data['msgType'] ?? '') === 'Cancel' || ($data['valid'] ?? true) === false) {
            return false;
        }
        return in_array((string)($data['severity'] ?? ''), $m->ninaSchwere[(string)($data['provider'] ?? '')] ?? $m->ninaSchwere['*'], true);
    }

    private static function get(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'uffni.app Eilmeldungen']);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $status !== 200) {
            Yii::warning("NINA $url: HTTP $status", 'eilmeldung');
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private static function text(string $html, int $max): string
    {
        $text = trim(preg_replace('/[ \t]+/u', ' ', html_entity_decode(strip_tags(str_ireplace(['<br/>', '<br>', '<br />'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) . '…' : $text;
    }
}
