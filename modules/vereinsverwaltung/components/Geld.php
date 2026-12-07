<?php

namespace humhub\modules\vereinsverwaltung\components;

/** Beträge in Cent; Eingabe deutsch („24,50“, „1.234,00“, „24“) */
class Geld
{
    public static function format(?int $cent, bool $vorzeichen = false): string
    {
        if ($cent === null) {
            return '';
        }
        $s = number_format(abs($cent) / 100, 2, ',', '.') . ' €';
        if ($cent < 0) {
            return '−' . $s;
        }
        return ($vorzeichen && $cent > 0 ? '+' : '') . $s;
    }

    /** null bei leer oder ungültig */
    public static function parse($eingabe): ?int
    {
        $s = trim(str_replace(['€', ' ', "\u{00A0}"], '', (string)$eingabe));
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        }
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $s)) {
            return null;
        }
        return (int)round(((float)$s) * 100);
    }

    /** Für Formularfelder: 2450 → „24,50“ */
    public static function feld(?int $cent): string
    {
        return $cent === null ? '' : number_format($cent / 100, 2, ',', '');
    }
}
