<?php

namespace humhub\modules\vereinsverwaltung\components;

use humhub\modules\vereinsverwaltung\models\Forderung;
use humhub\modules\vereinsverwaltung\models\Lastschrift;

/**
 * IBAN-/Gläubiger-ID-Prüfung und SEPA-Basislastschrift als pain.008.001.08 (Datenformat der Deutschen Kreditwirtschaft,
 * Anlage 3 DFÜ-Abkommen, gültig seit Nov. 2023). Eine Datei je Sammler; Erst- und Folgelastschriften in getrennten PmtInf-Blöcken.
 */
class Sepa
{
    public static function ibanNormal(?string $iban): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$iban));
    }

    public static function ibanGueltig(?string $iban): bool
    {
        $i = self::ibanNormal($iban);
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $i)) {
            return false;
        }
        if (str_starts_with($i, 'DE') && strlen($i) !== 22) {
            return false;
        }
        return self::mod97(substr($i, 4) . substr($i, 0, 4)) === 1;
    }

    /** Gläubiger-ID, z. B. DE98ZZZ09999999999 (Prüfziffer ohne Geschäftsbereichskennung) */
    public static function glaeubigerGueltig(?string $id): bool
    {
        $g = self::ibanNormal($id);
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{3}[A-Z0-9]{1,28}$/', $g)) {
            return false;
        }
        return self::mod97(substr($g, 7) . substr($g, 0, 4)) === 1;
    }

    private static function mod97(string $s): int
    {
        $zahl = '';
        foreach (str_split($s) as $c) {
            $zahl .= ctype_alpha($c) ? (string)(ord($c) - 55) : $c;
        }
        $rest = 0;
        foreach (str_split($zahl, 7) as $teil) {
            $rest = (int)(($rest . $teil) % 97);
        }
        return $rest;
    }

    public static function maskiert(?string $iban): string
    {
        $i = self::ibanNormal($iban);
        if ($i === '') {
            return '';
        }
        return substr($i, 0, 4) . ' •••• •••• ' . substr($i, -4);
    }

    public static function lesbar(?string $iban): string
    {
        return trim(chunk_split(self::ibanNormal($iban), 4, ' '));
    }

    /** Nur Zeichen des SEPA-Zeichensatzes (Umlaute umschreiben) */
    public static function text(string $s, int $max): string
    {
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '&' => '+', '„' => '', '“' => '', '–' => '-']);
        // Andere Buchstaben (é, ł, ş, kyrillisch …) umschreiben statt weglassen – sonst fehlen Teile des Namens
        $s = (class_exists(\Transliterator::class) ? \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($s) : null) ?: $s;
        $s = preg_replace("/[^A-Za-z0-9 \\/\\-?:().,'+]/", '', $s);
        return mb_substr(trim(preg_replace('/\s+/', ' ', $s)), 0, $max);
    }

    /**
     * @param Forderung[] $forderungen (mit Mitglied, alle Lastschrift-fähig)
     * @param array $verein ['name','iban','bic','glaeubiger_id']
     */
    public static function pain008(Lastschrift $l, array $forderungen, array $verein): string
    {
        $x = new \XMLWriter();
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'UTF-8');
        $x->startElement('Document');
        $x->writeAttribute('xmlns', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08');
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $x->startElement('CstmrDrctDbtInitn');

        $x->startElement('GrpHdr');
        $x->writeElement('MsgId', $l->msg_id);
        $x->writeElement('CreDtTm', gmdate('Y-m-d\TH:i:s\Z', strtotime($l->created_at)));
        $x->writeElement('NbOfTxs', (string)count($forderungen));
        $x->writeElement('CtrlSum', self::betrag(array_sum(array_map(fn($f) => $f->betrag, $forderungen))));
        $x->startElement('InitgPty');
        $x->writeElement('Nm', self::text($verein['name'], 70));
        $x->endElement();
        $x->endElement();

        $gruppen = ['FRST' => [], 'RCUR' => []];
        foreach ($forderungen as $f) {
            // Datei nach der Buchung noch einmal geladen: Dieser Einzug selbst zählt nicht als frühere Nutzung des Mandats
            $frueher = $f->mitglied->mandat_genutzt && ($l->status !== 'eingezogen' || Forderung::find()->alias('f')
                    ->innerJoin(Lastschrift::tableName() . ' l', 'l.id = f.lastschrift_id')
                    ->where(['f.mitglied_id' => $f->mitglied_id, 'l.status' => 'eingezogen'])->andWhere(['<', 'l.id', $l->id])->exists());
            $gruppen[$frueher ? 'RCUR' : 'FRST'][] = $f;
        }
        $n = 0;
        foreach ($gruppen as $seq => $liste) {
            if (!$liste) {
                continue;
            }
            $n++;
            $x->startElement('PmtInf');
            $x->writeElement('PmtInfId', $l->msg_id . '-' . $n);
            $x->writeElement('PmtMtd', 'DD');
            $x->writeElement('NbOfTxs', (string)count($liste));
            $x->writeElement('CtrlSum', self::betrag(array_sum(array_map(fn($f) => $f->betrag, $liste))));
            $x->startElement('PmtTpInf');
            $x->startElement('SvcLvl');
            $x->writeElement('Cd', 'SEPA');
            $x->endElement();
            $x->startElement('LclInstrm');
            $x->writeElement('Cd', 'CORE');
            $x->endElement();
            $x->writeElement('SeqTp', $seq);
            $x->endElement();
            $x->writeElement('ReqdColltnDt', $l->einzug_am);
            $x->startElement('Cdtr');
            $x->writeElement('Nm', self::text($verein['name'], 70));
            $x->endElement();
            $x->startElement('CdtrAcct');
            $x->startElement('Id');
            $x->writeElement('IBAN', self::ibanNormal($verein['iban']));
            $x->endElement();
            $x->endElement();
            $x->startElement('CdtrAgt');
            $x->startElement('FinInstnId');
            if (!empty($verein['bic'])) {
                $x->writeElement('BICFI', strtoupper(trim($verein['bic'])));
            } else {
                $x->startElement('Othr');
                $x->writeElement('Id', 'NOTPROVIDED');
                $x->endElement();
            }
            $x->endElement();
            $x->endElement();
            $x->writeElement('ChrgBr', 'SLEV');
            $x->startElement('CdtrSchmeId');
            $x->startElement('Id');
            $x->startElement('PrvtId');
            $x->startElement('Othr');
            $x->writeElement('Id', self::ibanNormal($verein['glaeubiger_id']));
            $x->startElement('SchmeNm');
            $x->writeElement('Prtry', 'SEPA');
            $x->endElement();
            $x->endElement();
            $x->endElement();
            $x->endElement();
            $x->endElement();

            foreach ($liste as $f) {
                $m = $f->mitglied;
                $x->startElement('DrctDbtTxInf');
                $x->startElement('PmtId');
                $x->writeElement('EndToEndId', self::text('BEITRAG-' . $f->jahr . '-' . $m->nr, 35));
                $x->endElement();
                $x->startElement('InstdAmt');
                $x->writeAttribute('Ccy', 'EUR');
                $x->text(self::betrag($f->betrag));
                $x->endElement();
                $x->startElement('DrctDbtTx');
                $x->startElement('MndtRltdInf');
                $x->writeElement('MndtId', self::text($m->mandat_ref, 35));
                $x->writeElement('DtOfSgntr', $m->mandat_datum);
                $x->endElement();
                $x->endElement();
                $x->startElement('DbtrAgt');
                $x->startElement('FinInstnId');
                if ($m->bic) {
                    $x->writeElement('BICFI', strtoupper(trim($m->bic)));
                } else {
                    $x->startElement('Othr');
                    $x->writeElement('Id', 'NOTPROVIDED');
                    $x->endElement();
                }
                $x->endElement();
                $x->endElement();
                $x->startElement('Dbtr');
                $x->writeElement('Nm', self::text($m->kontoinhaber ?: $m->getName(), 70) ?: 'Mitglied ' . $m->nr); // leerer Name macht die ganze Datei ungültig
                $x->endElement();
                $x->startElement('DbtrAcct');
                $x->startElement('Id');
                $x->writeElement('IBAN', self::ibanNormal($m->iban));
                $x->endElement();
                $x->endElement();
                $x->startElement('RmtInf');
                $x->writeElement('Ustrd', self::text('Mitgliedsbeitrag ' . $f->jahr . ' Mitglied ' . $m->nr . ' ' . $verein['name'], 140));
                $x->endElement();
                $x->endElement();
            }
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
        $x->endDocument();
        return $x->outputMemory();
    }

    private static function betrag(int $cent): string
    {
        return number_format($cent / 100, 2, '.', '');
    }
}
