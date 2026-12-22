<?php

namespace humhub\modules\vereinsverwaltung\components;

use humhub\modules\vereinsverwaltung\models\Buchung;
use humhub\modules\vereinsverwaltung\models\Forderung;
use humhub\modules\vereinsverwaltung\models\Lastschrift;
use humhub\modules\vereinsverwaltung\models\Mitglied;
use Yii;
use yii\db\Expression;

/** Buchen, Stornieren, Beiträge erzeugen/bezahlen, Salden und Kassenbericht */
class Kasse
{
    public function __construct(public Verein $verein)
    {
    }

    private function sid(): int
    {
        return (int)$this->verein->space->id;
    }

    /**
     * Mehrere Schritte als Einheit: Kasse des Vereins sperren (auch gegen Doppelklick), bei Fehlertext alles zurücknehmen.
     * Der Stand der beteiligten Datensätze muss in $f neu gelesen werden (refresh).
     */
    private function alsEinheit(callable $f): mixed
    {
        $tx = Yii::$app->db->beginTransaction();
        try {
            Yii::$app->db->createCommand('SELECT id FROM space WHERE id = :s FOR UPDATE', [':s' => $this->sid()])->execute();
            $r = $f();
            is_string($r) ? $tx->rollBack() : $tx->commit();
            return $r;
        } catch (\Throwable $e) {
            $tx->rollBack();
            Yii::error($e, 'vereinsverwaltung');
            return 'Das konnte nicht gespeichert werden. Es wurde nichts geändert.';
        }
    }

    /** Geld zwischen Bank und Barkasse: beide Buchungen oder keine. @return Buchung[]|string */
    public function umbuchen(string $datum, string $von, int $betrag): array|string
    {
        return $this->alsEinheit(function () use ($datum, $von, $betrag) {
            $text = $von === 'bank' ? 'Barabhebung für die Kasse' : 'Bareinzahlung auf das Bankkonto';
            $d = ['datum' => $datum, 'sphaere' => 'transit', 'kategorie' => 'transit'];
            $a = $this->buchen($d + ['konto' => $von, 'betrag' => -$betrag, 'text' => $text]);
            if (!$a instanceof Buchung) {
                return $a;
            }
            $b = $this->buchen($d + ['konto' => $von === 'bank' ? 'bar' : 'bank', 'betrag' => $betrag, 'text' => $text . ' (Gegenbuchung ' . $a->beleg_nr . ')']);
            return $b instanceof Buchung ? [$a, $b] : $b;
        });
    }

    /** Neue Buchung (eigene Transaktion + Sperre für die laufende Belegnummer). Gibt Fehlertext oder Buchung zurück. */
    public function buchen(array $d): Buchung|string
    {
        $datum = (string)($d['datum'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || !strtotime($datum)) {
            return 'Bitte ein gültiges Datum angeben.';
        }
        if ($this->verein->istAbgeschlossen((int)substr($datum, 0, 4))) {
            return 'Das Geschäftsjahr ' . substr($datum, 0, 4) . ' ist abgeschlossen. Buchungen sind nur im offenen Jahr möglich.';
        }
        if ($datum > date('Y-m-d', strtotime('+31 days'))) {
            return 'Das Datum liegt zu weit in der Zukunft.';
        }
        if (!isset(Buchung::KONTEN[$d['konto'] ?? ''])) {
            return 'Bitte das Konto wählen.';
        }
        if (!isset(Buchung::KATEGORIEN[$d['kategorie'] ?? ''])) {
            return 'Bitte eine Kategorie wählen.';
        }
        if (!isset(Buchung::SPHAEREN[$d['sphaere'] ?? ''])) {
            return 'Bitte den Bereich (Sphäre) wählen.';
        }
        if (!is_int($d['betrag'] ?? null) || $d['betrag'] === 0) {
            return 'Bitte einen Betrag angeben.';
        }
        if (trim((string)($d['text'] ?? '')) === '') {
            return 'Bitte einen Buchungstext angeben.';
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            Yii::$app->db->createCommand('SELECT id FROM space WHERE id = :s FOR UPDATE', [':s' => $this->sid()])->execute();
            $b = new Buchung([
                'space_id' => $this->sid(),
                'beleg_nr' => Buchung::naechsteBelegNr($this->sid(), $datum),
                'datum' => $datum,
                'konto' => $d['konto'],
                'betrag' => $d['betrag'],
                'text' => mb_substr(trim($d['text']), 0, 255),
                'partner' => isset($d['partner']) && trim($d['partner']) !== '' ? mb_substr(trim($d['partner']), 0, 150) : null,
                'sphaere' => $d['sphaere'],
                'kategorie' => $d['kategorie'],
                'mitglied_id' => $d['mitglied_id'] ?? null,
                'storno_von' => $d['storno_von'] ?? null,
            ]);
            $b->save(false);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            Yii::error($e, 'vereinsverwaltung');
            return 'Die Buchung konnte nicht gespeichert werden.';
        }
        $this->verein->log('buchung', $b->beleg_nr . ' ' . Geld::format($b->betrag) . ' ' . $b->text);
        return $b;
    }

    public function stornieren(Buchung $b, string $grund): Buchung|string
    {
        return $this->alsEinheit(fn() => $b->refresh() ? $this->storno($b, $grund) : 'Diese Buchung gibt es nicht mehr.');
    }

    private function storno(Buchung $b, string $grund): Buchung|string
    {
        if ($b->storniert_durch || $b->storno_von) {
            return 'Diese Buchung ist schon storniert bzw. selbst ein Storno.';
        }
        $datum = date('Y-m-d');
        if ($this->verein->istAbgeschlossen((int)substr($datum, 0, 4))) {
            return 'Das laufende Geschäftsjahr ist abgeschlossen.';
        }
        $s = $this->buchen([
            'datum' => $datum, 'konto' => $b->konto, 'betrag' => -$b->betrag,
            'text' => 'Storno ' . $b->beleg_nr . ': ' . ($grund !== '' ? $grund : $b->text),
            'sphaere' => $b->sphaere, 'kategorie' => $b->kategorie, 'mitglied_id' => $b->mitglied_id, 'storno_von' => $b->id,
            'partner' => $b->partner,
        ]);
        if ($s instanceof Buchung) {
            $b->storniert_durch = $s->id;
            $b->save(false);
            // Sammelbuchung eines Einzugs: Der Einzug ist wieder „vorbereitet“ und kann richtig gebucht oder verworfen werden
            $einzug = Lastschrift::findOne(['buchung_id' => $b->id, 'space_id' => $this->sid()]);
            if ($einzug) {
                $einzug->status = 'vorbereitet';
                $einzug->buchung_id = null;
                $einzug->save(false);
            }
            // Beitrag, der an dieser Buchung hing, ist wieder offen
            foreach (Forderung::find()->where(['buchung_id' => $b->id])->all() as $f) {
                $f->status = $einzug ? 'lastschrift' : 'offen';
                $f->bezahlt_am = null;
                $f->buchung_id = null;
                $f->updated_at = date('Y-m-d H:i:s');
                $f->save(false);
            }
        }
        return $s;
    }

    /** Saldo je Konto bis einschließlich Datum */
    public function saldo(?string $bis = null): array
    {
        $q = Buchung::find()->select(['konto', 's' => new Expression('SUM(betrag)')])->where(['space_id' => $this->sid()])->groupBy('konto');
        if ($bis) {
            $q->andWhere(['<=', 'datum', $bis]);
        }
        $r = ['bank' => 0, 'bar' => 0];
        foreach ($q->asArray()->all() as $z) {
            $r[$z['konto']] = (int)$z['s'];
        }
        return $r;
    }

    /** Kassenbericht eines Jahres: Anfangs-/Endbestand, Summen nach Sphäre und Kategorie */
    public function bericht(int $jahr): array
    {
        $anfang = $this->saldo(($jahr - 1) . '-12-31');
        $ende = $this->saldo("$jahr-12-31");
        $zeilen = Buchung::find()->select(['sphaere', 'kategorie', 'ein' => new Expression('SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END)'),
            'aus' => new Expression('SUM(CASE WHEN betrag < 0 THEN betrag ELSE 0 END)')])
            ->where(['space_id' => $this->sid()])->andWhere(['between', 'datum', "$jahr-01-01", "$jahr-12-31"])
            ->andWhere(['not in', 'kategorie', ['transit', 'eroeffnung']])
            ->groupBy(['sphaere', 'kategorie'])->asArray()->all();
        $sph = [];
        foreach ($zeilen as $z) {
            $sph[$z['sphaere']][$z['kategorie']] = ['ein' => (int)$z['ein'], 'aus' => (int)$z['aus']];
        }
        // Eröffnungsbuchungen im Jahr zählen zum Anfangsbestand, nicht zum Ergebnis
        $eroeffnung = (int)Buchung::find()->where(['space_id' => $this->sid(), 'kategorie' => 'eroeffnung'])
            ->andWhere(['between', 'datum', "$jahr-01-01", "$jahr-12-31"])->sum('betrag');
        $ein = $aus = 0;
        foreach ($sph as $kats) {
            foreach ($kats as $w) {
                $ein += $w['ein'];
                $aus += $w['aus'];
            }
        }
        $offen = Forderung::find()->where(['space_id' => $this->sid(), 'status' => ['offen', 'lastschrift']])->andWhere(['<=', 'jahr', $jahr]);
        return [
            'jahr' => $jahr, 'anfang' => $anfang, 'ende' => $ende, 'eroeffnung' => $eroeffnung, 'sphaeren' => $sph,
            'ein' => $ein, 'aus' => $aus, 'offenAnzahl' => (int)$offen->count(), 'offenSumme' => (int)$offen->sum('betrag'),
        ];
    }

    /**
     * Sollstellung für ein Jahr: je aktivem Mitglied ein Beitrag (Beitragsordnung § 2: Fälligkeit, halber Beitrag
     * bei Eintritt nach dem Stichtag, im Eintrittsjahr frühestens einen Monat nach Aufnahme). Ehrenmitglieder und 0 € entfallen.
     */
    public function beitraegeAnlegen(int $jahr, bool $probe = false): array
    {
        $saetze = $this->verein->saetze();
        $faellig = $this->verein->stichtag('faellig', $jahr) ?? "$jahr-03-31";
        $halb = $this->verein->stichtag('halber_beitrag_ab', $jahr);
        $neu = [];
        $mitglieder = Mitglied::find()->where(['space_id' => $this->sid(), 'status' => ['aktiv', 'ausgetreten']])->all();
        foreach ($mitglieder as $m) {
            if (!$m->mitgliedIm($jahr) || Forderung::find()->where(['mitglied_id' => $m->id, 'jahr' => $jahr])->exists()) {
                continue;
            }
            // Wer vor der Fälligkeit des Jahres ausgeschieden ist, zahlt für dieses Jahr nicht mehr
            if ($m->austritt && $m->austritt < $faellig && substr($m->eintritt, 0, 4) != $jahr) {
                continue;
            }
            $betrag = $m->jahresbeitrag($saetze);
            if ($betrag <= 0) {
                continue;
            }
            $f = $faellig;
            if (substr($m->eintritt, 0, 4) == $jahr) {
                if ($halb && $m->eintritt > $halb && $m->beitrag_abweichend === null) {
                    $betrag = (int)round($betrag / 2);
                }
                $f = max($faellig, date('Y-m-d', strtotime($m->eintritt . ' +1 month')));
            }
            $neu[] = ['mitglied' => $m, 'betrag' => $betrag, 'faellig' => $f];
            if (!$probe) {
                $fo = new Forderung(['space_id' => $this->sid(), 'mitglied_id' => $m->id, 'jahr' => $jahr, 'betrag' => $betrag,
                    'faellig' => $f, 'status' => 'offen', 'created_at' => date('Y-m-d H:i:s'),
                    'created_by' => Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : null]);
                $fo->save(false);
            }
        }
        if (!$probe && $neu) {
            $this->verein->log('beitraege', count($neu) . " Beiträge $jahr angelegt, Summe " . Geld::format(array_sum(array_column($neu, 'betrag'))));
        }
        return $neu;
    }

    /** Zahlungseingang (Überweisung/bar) für einen Beitrag buchen */
    public function zahlungErfassen(Forderung $f, string $datum, string $konto): Buchung|string
    {
        return $this->alsEinheit(fn() => $f->refresh() ? $this->zahlung($f, $datum, $konto) : 'Diesen Beitrag gibt es nicht mehr.');
    }

    private function zahlung(Forderung $f, string $datum, string $konto): Buchung|string
    {
        if (!in_array($f->status, ['offen'], true)) {
            return 'Dieser Beitrag ist nicht offen.';
        }
        $m = $f->mitglied;
        $b = $this->buchen([
            'datum' => $datum, 'konto' => $konto, 'betrag' => (int)$f->betrag,
            'text' => 'Mitgliedsbeitrag ' . $f->jahr . ', Nr. ' . $m->nr, 'partner' => $m->getName(),
            'sphaere' => 'ideell', 'kategorie' => 'beitraege', 'mitglied_id' => $m->id,
        ]);
        if ($b instanceof Buchung) {
            $f->status = 'bezahlt';
            $f->bezahlt_am = $datum;
            $f->buchung_id = $b->id;
            $f->updated_at = date('Y-m-d H:i:s');
            $f->save(false);
        }
        return $b;
    }

    /** Lastschrift-Sammler nach Gutschrift auf dem Konto als eine Sammelbuchung erfassen */
    public function lastschriftGebucht(Lastschrift $l, string $datum): Buchung|string
    {
        return $this->alsEinheit(fn() => $l->refresh() ? $this->einzugBuchen($l, $datum) : 'Diesen Einzug gibt es nicht mehr.');
    }

    private function einzugBuchen(Lastschrift $l, string $datum): Buchung|string
    {
        if ($l->status !== 'vorbereitet') {
            return 'Dieser Einzug ist schon erledigt.';
        }
        $forderungen = Forderung::find()->where(['lastschrift_id' => $l->id, 'status' => 'lastschrift'])->with('mitglied')->all();
        if (!$forderungen) {
            return 'Im Einzug sind keine Beiträge mehr.';
        }
        $summe = array_sum(array_map(fn($f) => (int)$f->betrag, $forderungen));
        $b = $this->buchen([
            'datum' => $datum, 'konto' => 'bank', 'betrag' => $summe,
            'text' => 'Lastschrifteinzug Mitgliedsbeiträge (' . count($forderungen) . ' Mitglieder, ' . $l->msg_id . ')',
            'sphaere' => 'ideell', 'kategorie' => 'beitraege',
        ]);
        if (!$b instanceof Buchung) {
            return $b;
        }
        foreach ($forderungen as $f) {
            $f->status = 'bezahlt';
            $f->bezahlt_am = $datum;
            $f->buchung_id = $b->id;
            $f->updated_at = date('Y-m-d H:i:s');
            $f->save(false);
            if (!$f->mitglied->mandat_genutzt) {
                $f->mitglied->updateAttributes(['mandat_genutzt' => 1]);
            }
        }
        $l->status = 'eingezogen';
        $l->buchung_id = $b->id;
        $l->save(false);
        return $b;
    }

    /** Rücklastschrift: Beitrag wieder offen, Betrag (und Bankgebühr) als Ausgabe */
    public function ruecklastschrift(Forderung $f, string $datum, int $gebuehr): string|null
    {
        return $this->alsEinheit(fn() => $f->refresh() ? $this->ruecklauf($f, $datum, $gebuehr) : 'Diesen Beitrag gibt es nicht mehr.');
    }

    private function ruecklauf(Forderung $f, string $datum, int $gebuehr): string|null
    {
        if ($f->status !== 'bezahlt' || !$f->lastschrift_id) {
            return 'Nur bezahlte Beiträge aus einem Lastschrifteinzug können zurückgehen.';
        }
        $m = $f->mitglied;
        $b = $this->buchen([
            'datum' => $datum, 'konto' => 'bank', 'betrag' => -(int)$f->betrag,
            'text' => 'Rücklastschrift Beitrag ' . $f->jahr . ', Nr. ' . $m->nr, 'partner' => $m->getName(),
            'sphaere' => 'ideell', 'kategorie' => 'ruecklastschrift', 'mitglied_id' => $m->id,
        ]);
        if (!$b instanceof Buchung) {
            return $b;
        }
        if ($gebuehr > 0) {
            $g = $this->buchen([
                'datum' => $datum, 'konto' => 'bank', 'betrag' => -$gebuehr,
                'text' => 'Bankgebühr Rücklastschrift Nr. ' . $m->nr, 'sphaere' => 'ideell', 'kategorie' => 'gebuehren', 'mitglied_id' => $m->id,
            ]);
            if (!$g instanceof Buchung) {
                return $g;
            }
        }
        $f->status = 'offen';
        $f->bezahlt_am = null;
        $f->buchung_id = null;
        $f->notiz = 'Rücklastschrift am ' . date('d.m.Y', strtotime($datum));
        $f->updated_at = date('Y-m-d H:i:s');
        $f->save(false);
        return null;
    }
}
