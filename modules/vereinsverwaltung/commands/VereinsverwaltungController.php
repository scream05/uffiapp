<?php

namespace humhub\modules\vereinsverwaltung\commands;

use humhub\modules\space\models\Space;
use humhub\modules\vereinsverwaltung\components\Geld;
use humhub\modules\vereinsverwaltung\components\Kasse;
use humhub\modules\vereinsverwaltung\components\Sepa;
use humhub\modules\vereinsverwaltung\components\Verein;
use humhub\modules\vereinsverwaltung\models\Anmeldung;
use humhub\modules\vereinsverwaltung\models\Buchung;
use humhub\modules\vereinsverwaltung\models\Forderung;
use humhub\modules\vereinsverwaltung\models\Lastschrift;
use humhub\modules\vereinsverwaltung\models\Mitglied;
use humhub\modules\vereinsverwaltung\models\Versammlung;
use Yii;
use yii\console\Controller;

class VereinsverwaltungController extends Controller
{
    private int $ok = 0;
    private int $fehler = 0;

    private function pruef(string $was, bool $bedingung): void
    {
        $bedingung ? $this->ok++ : $this->fehler++;
        $this->stdout(($bedingung ? '  ok   ' : '  FEHLER ') . $was . "\n");
    }

    /**
     * Selbsttest mit Rollback (keine Mails, keine bleibenden Daten): /app/yii vereinsverwaltung/selbsttest [spaceId]
     */
    public function actionSelbsttest($spaceId = 14)
    {
        $space = Space::findOne((int)$spaceId);
        if (!$space) {
            $this->stderr("Space $spaceId fehlt\n");
            return 1;
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            $this->pruef('IBAN gültig (DE89 3704 0044 0532 0130 00)', Sepa::ibanGueltig('DE89 3704 0044 0532 0130 00'));
            $this->pruef('IBAN Prüfziffer falsch erkannt', !Sepa::ibanGueltig('DE89370400440532013001'));
            $this->pruef('Gläubiger-ID gültig (DE98ZZZ09999999999)', Sepa::glaeubigerGueltig('DE98ZZZ09999999999'));
            $this->pruef('Gläubiger-ID falsch erkannt', !Sepa::glaeubigerGueltig('DE97ZZZ09999999999'));
            $this->pruef('Geld 1.234,50 → 123450', Geld::parse('1.234,50') === 123450);
            $this->pruef('Geld 24 → 2400', Geld::parse('24') === 2400);
            $this->pruef('Geld Unsinn → null', Geld::parse('abc') === null);

            $v = new Verein($space);
            $v->set('iban', 'DE02120300000000202051');
            $v->set('glaeubiger_id', 'DE98ZZZ09999999999');
            $saetze = $v->saetze();
            $this->pruef('Beitragssätze vorhanden', count($saetze) >= 6);
            $k = new Kasse($v);
            $jahr = (int)date('Y');
            $vorher = $k->bericht($jahr);

            $m1 = new Mitglied(['space_id' => $space->id, 'status' => 'aktiv', 'art' => 'ordentlich', 'vorname' => 'Test', 'nachname' => 'Eins',
                'zahlweise' => 'lastschrift', 'kontoinhaber' => 'Test Eins', 'iban' => 'DE89 3704 0044 0532 0130 00', 'mandat_datum' => "$jahr-01-02",
                'eintritt' => ($jahr - 1) . '-05-01', 'email' => 'test@example.invalid']);
            $this->pruef('Mitglied mit Lastschrift gültig', $m1->validate() && $m1->save(false));
            $this->pruef('Mandatsreferenz automatisch', $m1->mandat_ref === 'MITGLIED-' . $m1->nr);
            $m2 = new Mitglied(['space_id' => $space->id, 'status' => 'aktiv', 'art' => 'ordentlich', 'nachname' => 'Zwei', 'zahlweise' => 'ueberweisung', 'eintritt' => "$jahr-09-01"]);
            $this->pruef('Mitglied Überweisung gültig', $m2->validate() && $m2->save(false));
            $m3 = new Mitglied(['space_id' => $space->id, 'status' => 'aktiv', 'art' => 'ehren', 'nachname' => 'Ehre', 'zahlweise' => 'ueberweisung', 'eintritt' => '2020-01-01']);
            $m3->save(false);
            $falsch = new Mitglied(['space_id' => $space->id, 'status' => 'aktiv', 'art' => 'ordentlich', 'nachname' => 'X', 'zahlweise' => 'lastschrift', 'iban' => 'DE00123', 'eintritt' => '2020-01-01']);
            $this->pruef('Lastschrift ohne gültige IBAN abgelehnt', !$falsch->validate());
            $ohneBank = new Mitglied(['space_id' => $space->id, 'status' => 'aktiv', 'art' => 'ordentlich', 'nachname' => 'OhneBank', 'zahlweise' => 'lastschrift', 'eintritt' => '2020-01-01']);
            $this->pruef('Lastschrift ohne Bankdaten speicherbar, aber nicht einzugsfähig', $ohneBank->validate() && !$ohneBank->lastschriftFaehig());

            $neu = $k->beitraegeAnlegen($jahr);
            $nachId = array_column(array_map(fn($n) => ['id' => $n['mitglied']->id, 'b' => $n['betrag'], 'f' => $n['faellig']], $neu), null, 'id');
            $this->pruef('Beitrag voll für Mitglied 1 (24 €)', ($nachId[$m1->id]['b'] ?? 0) === (int)$saetze['ordentlich']->betrag);
            $this->pruef('Halber Beitrag bei Eintritt nach 30.06.', ($nachId[$m2->id]['b'] ?? 0) === (int)round($saetze['ordentlich']->betrag / 2));
            $this->pruef('Fälligkeit Eintrittsjahr = Eintritt + 1 Monat', ($nachId[$m2->id]['f'] ?? '') === "$jahr-10-01");
            $ehren = (int)($saetze['ehren']->betrag ?? 0);
            $this->pruef($ehren > 0 ? 'Ehrenmitglied zahlt eingestellten Satz' : 'Ehrenmitglied beitragsfrei',
                $ehren > 0 ? ($nachId[$m3->id]['b'] ?? 0) === $ehren : !isset($nachId[$m3->id]));
            $this->pruef('Zweiter Lauf legt nichts doppelt an', count($k->beitraegeAnlegen($jahr)) === 0);

            $f1 = Forderung::findOne(['mitglied_id' => $m1->id, 'jahr' => $jahr]);
            $l = new Lastschrift(['space_id' => $space->id, 'msg_id' => 'VVTEST-1', 'einzug_am' => "$jahr-04-01", 'anzahl' => 1, 'summe' => $f1->betrag, 'status' => 'vorbereitet', 'created_at' => date('Y-m-d H:i:s')]);
            $l->save(false);
            $f1->status = 'lastschrift';
            $f1->lastschrift_id = $l->id;
            $f1->save(false);
            $xml = Sepa::pain008($l, [Forderung::findOne($f1->id)], $v->sepaDaten());
            $dom = new \DOMDocument();
            $this->pruef('pain.008 wohlgeformt', @$dom->loadXML($xml) === true);
            $this->pruef('pain.008 Erstlastschrift FRST', str_contains($xml, '<SeqTp>FRST</SeqTp>'));
            $this->pruef('pain.008 Betrag + IBAN', str_contains($xml, '<InstdAmt Ccy="EUR">' . number_format($f1->betrag / 100, 2, '.', '') . '</InstdAmt>') && str_contains($xml, 'DE89370400440532013000'));
            $xsd = '/tmp/pain.008.001.08.xsd';
            if (is_file($xsd)) {
                $this->pruef('pain.008 gegen XSD gültig', @$dom->schemaValidate($xsd));
            }

            $e = $k->buchen(['datum' => "$jahr-01-01", 'konto' => 'bank', 'betrag' => 10000, 'text' => 'Eröffnung', 'sphaere' => 'transit', 'kategorie' => 'eroeffnung']);
            $this->pruef('Eröffnungsbuchung mit Belegnummer', $e instanceof Buchung && str_starts_with($e->beleg_nr, "$jahr-"));
            $g = $k->lastschriftGebucht(Lastschrift::findOne($l->id), "$jahr-04-03");
            $this->pruef('Lastschrift gebucht', $g instanceof Buchung && Forderung::findOne($f1->id)->status === 'bezahlt');
            $this->pruef('Mandat jetzt Folgelastschrift', (bool)Mitglied::findOne($m1->id)->mandat_genutzt);
            $this->pruef('Rücklastschrift öffnet Beitrag', $k->ruecklastschrift(Forderung::findOne($f1->id), "$jahr-04-10", 350) === null && Forderung::findOne($f1->id)->status === 'offen');
            $f2 = Forderung::findOne(['mitglied_id' => $m2->id, 'jahr' => $jahr]);
            $z = $k->zahlungErfassen($f2, "$jahr-10-05", 'bar');
            $this->pruef('Barzahlung gebucht', $z instanceof Buchung && $z->konto === 'bar');
            $a = $k->buchen(['datum' => "$jahr-05-01", 'konto' => 'bank', 'betrag' => -1700, 'text' => 'Server Mai', 'sphaere' => 'ideell', 'kategorie' => 'betrieb']);
            $s = $k->stornieren($a, 'Test');
            $this->pruef('Storno erzeugt Gegenbuchung', $s instanceof Buchung && $s->betrag === 1700 && Buchung::findOne($a->id)->storniert_durch === $s->id);
            $unveraenderlich = false;
            try {
                $x = Buchung::findOne($a->id);
                $x->betrag = 1;
                $x->save(false);
            } catch (\LogicException) {
                $unveraenderlich = true;
            }
            $this->pruef('Buchung unveränderlich', $unveraenderlich);
            $this->pruef('Buchung nicht löschbar', Buchung::findOne($a->id)->delete() === false);
            $b = $k->bericht($jahr);
            $erwartet = $f1->betrag - $f1->betrag - 350 + $f2->betrag; // Einzug − Rücklastschrift − Gebühr + bar (Storno neutral)
            $this->pruef('Kassenbericht Ergebnis', $b['ein'] + $b['aus'] - ($vorher['ein'] + $vorher['aus']) === $erwartet);
            $this->pruef('Kassenbericht Endbestand', array_sum($b['ende']) - array_sum($vorher['ende']) === 10000 + $erwartet);

            $v->abschliessen($jahr - 1);
            $this->pruef('Abgeschlossenes Jahr gesperrt', is_string($k->buchen(['datum' => ($jahr - 1) . '-12-31', 'konto' => 'bank', 'betrag' => 1, 'text' => 'x', 'sphaere' => 'ideell', 'kategorie' => 'spenden'])));

            $vs = new Versammlung(['space_id' => $space->id, 'art' => 'mv', 'titel' => 'Test-MV', 'beginn' => "$jahr-03-20 19:00", 'form' => 'praesenz', 'ort' => 'Uffenheim', 'tagesordnung' => "1. Begrüßung\nTOP 2: Wahlen\n\nVerschiedenes"]);
            $this->pruef('Versammlung gültig', $vs->validate());
            $vs->save(false);
            $this->pruef('Tagesordnung erkannt', $vs->tops() === ['Begrüßung', 'Wahlen', 'Verschiedenes']);
            $this->pruef('Kalenderanhang', str_contains($vs->ics('Testverein'), 'DTSTART;TZID=Europe/Berlin:' . $jahr . '0320T190000'));

            $anm = fn(array $x) => new Anmeldung($x + ['versammlung_id' => $vs->id, 'space_id' => $space->id, 'vorname' => 'Test', 'nachname' => 'Gleich', 'begleitung' => 1, 'quelle' => 'link']);
            $a1 = $anm(['email' => 'test@example.invalid']);
            $this->pruef('Anmeldung: neu ist nicht vorhanden', $a1->vorhandene() === null && $a1->save(false));
            $this->pruef('Anmeldung: gleicher Name + E-Mail erkannt', $anm(['nachname' => 'GLEICH', 'email' => 'Test@example.invalid'])->vorhandene()?->id === $a1->id);
            $this->pruef('Anmeldung: gleicher Name, andere E-Mail = weitere Person', $anm(['email' => 'zwei@example.invalid'])->vorhandene() === null);
            $a2 = $anm([]);
            $this->pruef('Anmeldung: gleicher Name ohne E-Mail = weitere Person', $a2->vorhandene() === null && $a2->save(false));
            $this->pruef('Anmeldung: Doppelklick ohne E-Mail erkannt', $anm([])->vorhandene()?->id === $a2->id);
            $a2->updateAttributes(['created_at' => date('Y-m-d H:i:s', time() - 3600)]);
            $this->pruef('Anmeldung: ohne E-Mail später = weitere Person', $anm([])->vorhandene() === null);

            Mitglied::findOne($m2->id)->updateAttributes(['status' => 'ausgetreten', 'austritt' => "$jahr-12-31"]);
            $m = Mitglied::findOne($m2->id);
            $m->anonymisieren();
            $m = Mitglied::findOne($m2->id);
            $this->pruef('Löschen entfernt Personendaten', $m->status === 'geloescht' && $m->vorname === null && $m->iban === null && Forderung::find()->where(['mitglied_id' => $m->id])->exists());
        } catch (\Throwable $e) {
            $this->pruef('Ausnahme: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false);
        } finally {
            $tx->rollBack();
            // Einstellungen liegen im Cache – zurücksetzen
            Yii::$app->getModule('vereinsverwaltung')->settings->contentContainer($space)->reload();
        }
        $this->stdout("\n{$this->ok} ok, {$this->fehler} Fehler (alles zurückgerollt)\n");
        return $this->fehler ? 1 : 0;
    }
}
