<?php

namespace humhub\modules\kurse\components;

use Yii;
use yii\web\UploadedFile;

/**
 * Dateianhänge der Rundmail. Die Dateien gehen nur mit der Mail raus und werden nicht auf der Plattform gespeichert
 * (die hochgeladene Zwischendatei löscht PHP nach der Anfrage).
 */
class Anhang
{
    public const MAX_ANZAHL = 5;
    /** Alle Dateien zusammen; Mailanbieter lehnen größere Mails oft ab (Mails wachsen beim Versand um ein Drittel) */
    public const MAX_MB = 10;

    /** Erlaubte Endungen => erkannte Dateitypen; der erste geht in die Mail. Keine Programme, Archive oder Office-Dateien mit Makros */
    public const TYPEN = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
    ];

    /**
     * Hochgeladene Dateien prüfen.
     * @param UploadedFile[] $dateien
     * @return array{0: array[], 1: string|null} Anhänge für Dienst::senden und Fehlertext (dann keine Anhänge)
     */
    public static function pruefen(array $dateien): array
    {
        $t = fn($s, $p = []) => Yii::t('KurseModule.base', $s, $p);
        $dateien = array_filter($dateien, fn($d) => $d->error !== UPLOAD_ERR_NO_FILE);
        if (count($dateien) > self::MAX_ANZAHL) {
            return [[], $t('Höchstens {n} Dateien je Mail.', ['n' => self::MAX_ANZAHL])];
        }
        $zuGross = $t('Die Dateien sind zusammen zu groß. Erlaubt sind {mb} MB.', ['mb' => self::MAX_MB]);
        $anhaenge = [];
        $summe = 0;
        foreach ($dateien as $d) {
            // Name ohne Pfad und Steuerzeichen (steht in der Kopfzeile der Mail)
            $name = trim(preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', '_', (string)$d->name));
            if (in_array($d->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return [[], $zuGross];
            }
            if ($d->error !== UPLOAD_ERR_OK || !is_file($d->tempName) || $d->size < 1 || $name === '') {
                return [[], $t('Die Datei „{datei}“ konnte nicht hochgeladen werden.', ['datei' => $name])];
            }
            $summe += $d->size;
            if ($summe > self::MAX_MB * 1024 * 1024) {
                return [[], $zuGross];
            }
            $typen = self::TYPEN[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
            if ($typen === null || !in_array(mime_content_type($d->tempName), $typen, true)) {
                return [[], $t('Die Datei „{datei}“ kann nicht angehängt werden. Erlaubt sind PDF, Bilder (JPG, PNG) sowie Word-, Excel- und OpenDocument-Dateien ohne Makros.', ['datei' => $name])];
            }
            $anhaenge[] = ['name' => $name, 'typ' => $typen[0], 'inhalt' => file_get_contents($d->tempName)];
        }
        return [$anhaenge, null];
    }
}
