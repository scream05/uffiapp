<?php

namespace humhub\modules\stadtrat\commands;

use humhub\modules\content\models\Content;
use humhub\modules\space\models\Space;
use humhub\modules\stadtrat\components\Erklaert;
use humhub\modules\stadtrat\components\Freigabe;
use humhub\modules\stadtrat\models\Freigabe as FreigabeZeile;
use humhub\modules\user\models\User;
use humhub\modules\stadtrat\components\Ris;
use humhub\modules\stadtrat\models\Sitzung;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * /app/yii stadtrat/abrufen [1 = Probelauf]   mit dem Ratsinformationssystem abgleichen (Crontab stündlich)
 * /app/yii stadtrat/liste                     kommende Sitzungen
 * /app/yii stadtrat/uffi                      Text, den Uffi bekommt
 * /app/yii stadtrat/entwurf <sitzung>         Kurzfassung aus /data/stadtrat/<sitzung>.pdf entwerfen (sonst über die Seite)
 * /app/yii stadtrat/audio <sitzung>           Aufnahme erzeugen und prüfen
 * /app/yii stadtrat/beitraege-erneuern [1]    Text geteilter Beiträge neu erzeugen (z. B. Link nach Freigabe); 1 = nur zeigen
 */
class StadtratController extends Controller
{
    public function actionAbrufen($dryRun = 0)
    {
        if (!Yii::$app->mutex->acquire('stadtrat-abruf', 0)) {
            return ExitCode::OK;
        }
        try {
            $log = Ris::abgleich((bool)$dryRun);
        } catch (\Throwable $e) {
            $this->stderr(date('Y-m-d H:i') . ' Fehler: ' . $e->getMessage() . "\n");
            return ExitCode::UNAVAILABLE;
        } finally {
            Yii::$app->mutex->release('stadtrat-abruf');
        }
        foreach ($log as $zeile) {
            $this->stdout(date('Y-m-d H:i') . " $zeile\n");
        }
        return ExitCode::OK;
    }

    public function actionListe()
    {
        foreach (Sitzung::kommende()->all() as $s) {
            $this->stdout("{$s->datum} {$s->beginn} {$s->gremium} ({$s->id}): " . count($s->getPunkte()) . ' TOP' . "\n");
        }
        return ExitCode::OK;
    }

    public function actionEntwurf($id)
    {
        Erklaert::entwurf((int)$id);
        $k = Erklaert::fassung((int)$id);
        $this->stdout(($k->fehler ?: "kurz:\n{$k->kurz}\n\nlang:\n{$k->lang}\n\nvorlese:\n{$k->vorlese}") . "\n");
        return $k->fehler ? ExitCode::UNAVAILABLE : ExitCode::OK;
    }

    public function actionAudio($id)
    {
        Erklaert::audio((int)$id);
        $k = Erklaert::fassung((int)$id);
        $this->stdout(($k->fehler ?: $k->audio_pruefung) . "\n");
        return $k->fehler ? ExitCode::UNAVAILABLE : ExitCode::OK;
    }

    /** Text des Beitrags für die Übersicht (nur anzeigen; geteilt wird auf der Seite „Kurz erklärt“) */
    public function actionBeitrag($id)
    {
        $k = \humhub\modules\stadtrat\models\Kurzfassung::findOne((int)$id);
        if ($k === null || !$k->kurz) {
            $this->stderr("Keine Kurzfassung zu Sitzung $id\n");
            return ExitCode::DATAERR;
        }
        $this->stdout(\humhub\modules\stadtrat\components\Erklaert::beitragText($k) . "\n");
        return ExitCode::OK;
    }

    public function actionUffi()
    {
        $this->stdout(Ris::forAssistant() . "\n");
        return ExitCode::OK;
    }

    public function actionBeitraegeErneuern($probe = 0)
    {
        foreach (\humhub\modules\stadtrat\models\Kurzfassung::find()->where(['not', ['beitrag_id' => null]])->all() as $k) {
            $post = \humhub\modules\post\models\Post::findOne($k->beitrag_id);
            $neu = Erklaert::beitragText($k);
            if ($post === null || $post->message === $neu) {
                $this->stdout("Sitzung {$k->sitzung_id}: " . ($post === null ? 'Beitrag fehlt' : 'unverändert') . "\n");
                continue;
            }
            if (!$probe) {
                // nur den Text: ohne save(), damit weder „bearbeitet“-Hinweis noch Benachrichtigungen entstehen
                $post->updateAttributes(['message' => $neu]);
                Yii::$app->cache->flush();
            }
            $this->stdout("Sitzung {$k->sitzung_id}: Beitrag {$post->id} " . ($probe ? 'würde erneuert' : 'erneuert') . "\n");
        }
        return ExitCode::OK;
    }

    /**
     * Vier-Augen-Freigabe (components/Freigabe.php): Stand anzeigen oder ändern.
     * an | aus: Freigabe ein-/ausschalten; strikt: auch Freigebende brauchen eine zweite Person; normal: Freigebende veröffentlichen direkt.
     */
    public function actionVieraugen($modus = '')
    {
        $settings = Yii::$app->getModule('stadtrat')->settings;
        $werte = ['an' => ['freigabe_aktiv', '1'], 'aus' => ['freigabe_aktiv', '0'], 'strikt' => ['freigabe_strikt', '1'], 'normal' => ['freigabe_strikt', '0']];
        if ($modus !== '') {
            if (!isset($werte[$modus])) {
                $this->stderr("Unbekannt: $modus (an|aus|strikt|normal)\n");
                return ExitCode::USAGE;
            }
            $settings->set(...$werte[$modus]);
        }
        $this->stdout('Vier-Augen-Freigabe: ' . (Freigabe::aktiv() ? 'an' : 'aus') . ', Modus ' . (Freigabe::strikt() ? 'strikt' : 'normal')
            . ', Spaces: ' . implode(', ', Yii::$app->getModule('stadtrat')->freigabeSpaces) . "\n");
        foreach (Yii::$app->getModule('stadtrat')->freigabeSpaces as $url) {
            if ($space = Space::findOne(['url' => $url])) {
                $this->stdout("  $url: " . Freigabe::offene($space)->count() . ' offen, Freigebende: '
                    . implode(', ', array_map(fn($id) => User::findOne($id)->username, Freigabe::freigebende($space))) . "\n");
            }
        }
        return ExitCode::OK;
    }

    /**
     * Selbsttest der Vier-Augen-Freigabe mit einem Konto ohne Freigaberecht ($verfasser) und einem mit ($pruefer),
     * alles in einer Transaktion, die am Ende zurückgerollt wird; ohne Benachrichtigungen und Mails.
     */
    public function actionVieraugenTest($verfasser, $pruefer = 'admin')
    {
        $space = Space::findOne(['url' => Yii::$app->getModule('stadtrat')->freigabeSpaces[0]]);
        $autor = User::findOne(['username' => $verfasser]) ?? User::findOne(['email' => $verfasser]);
        $chef = User::findOne(['username' => $pruefer]) ?? User::findOne(['email' => $pruefer]);
        if (!$space || !$autor || !$chef) {
            $this->stderr("Space, Verfasser oder Prüfer nicht gefunden\n");
            return ExitCode::DATAERR;
        }
        if (!Freigabe::aktiv() || Freigabe::strikt()) {
            $this->stderr("Test erwartet Modus „an, normal“\n");
            return ExitCode::CONFIG;
        }
        $ok = 0;
        $fehler = 0;
        $pruefe = function (string $was, bool $bed) use (&$ok, &$fehler) {
            $bed ? $ok++ : $fehler++;
            $this->stdout(($bed ? '  ok    ' : '  FEHLER') . " $was\n");
        };
        Yii::$app->language = 'de'; // Texte unten auf Deutsch prüfen
        Yii::$app->mailer->useFileTransport = true;
        Freigabe::$stumm = true;
        $tx = Yii::$app->db->beginTransaction();
        try {
            $pruefe('Verfasser braucht Freigabe', Freigabe::brauchtFreigabe($autor, $space));
            $pruefe('Prüfer darf freigeben', Freigabe::kannFreigeben($chef, $space));

            // 1. neuer öffentlicher Beitrag des Verfassers
            Freigabe::$testNutzer = $autor;
            $post = new \humhub\modules\post\models\Post($space);
            $post->silentContentCreation = true;
            $post->message = 'Vier-Augen-Test ' . date('H:i:s');
            $post->content->visibility = Content::VISIBILITY_PUBLIC;
            $post->content->created_by = $autor->id;
            $post->save();
            $c = Content::findOne($post->content->id);
            $z = FreigabeZeile::findOne($c->id);
            $pruefe('neuer Beitrag wartet (Zustand 40)', (int)$c->state === Freigabe::STATE_FREIGABE);
            $pruefe('wartender Beitrag ist privat', (int)$c->visibility === Content::VISIBILITY_PRIVATE);
            $pruefe('Gast sieht ihn nicht', !$c->checkGuestAccess());
            $pruefe('Einreichung gespeichert (neu, öffentlich gewünscht)', $z && $z->status === 'offen' && $z->art === 'neu' && (int)$z->sichtbarkeit === 1);
            $pruefe('Verfasser kann nicht selbst freigeben', Freigabe::freigeben($z, $autor) !== null);
            $n = \humhub\modules\stadtrat\notifications\FreigabeAngefragt::instance()->from($autor)->about($post);
            $this->stdout('        Text an Freigebende: ' . strip_tags($n->html()) . ' → ' . $n->getUrl() . "\n");
            $pruefe('Benachrichtigung an Freigebende verweist auf die Freigabe-Seite', str_contains($n->getUrl(), '/stadtrat/freigabe/index') && str_contains($n->html(), 'neuen Beitrag'));

            // 2. Freigabe durch den Prüfer
            Freigabe::$testNutzer = $chef;
            $pruefe('Freigabe ohne Fehler', Freigabe::freigeben($z, $chef) === null);
            $c->refresh();
            $z->refresh();
            $pruefe('jetzt veröffentlicht und öffentlich', (int)$c->state === Content::STATE_PUBLISHED && (int)$c->visibility === 1);
            $pruefe('Entscheidung protokolliert', $z->status === 'freigegeben' && (int)$z->geprueft_by === $chef->id);
            $n = \humhub\modules\stadtrat\notifications\FreigabeEntschieden::instance()->from($chef)->about($post);
            $this->stdout('        Text an Verfasser: ' . strip_tags($n->html()) . ' / Betreff: ' . $n->getMailSubject() . "\n");
            $pruefe('Benachrichtigung „freigegeben“', str_contains($n->html(), 'freigegeben'));

            // 3. Änderung durch den Verfasser
            Freigabe::$testNutzer = $autor;
            $post = \humhub\modules\post\models\Post::findOne($post->id);
            $post->message .= ' (geändert)';
            $post->save();
            $c->refresh();
            $z->refresh();
            $pruefe('Änderung wartet erneut', (int)$c->state === Freigabe::STATE_FREIGABE && $z->art === 'aenderung' && $z->status === 'offen');

            // 4. Rückgabe mit Hinweis
            Freigabe::$testNutzer = $chef;
            $pruefe('Rückgabe ohne Hinweis abgelehnt', Freigabe::zurueckgeben($z, $chef, ' ') !== null);
            $pruefe('Rückgabe mit Hinweis', Freigabe::zurueckgeben($z, $chef, 'Bitte Datum ergänzen') === null);
            $c->refresh();
            $z->refresh();
            $pruefe('jetzt Entwurf, privat, Hinweis gespeichert', (int)$c->state === Content::STATE_DRAFT && (int)$c->visibility === 0 && $z->hinweis === 'Bitte Datum ergänzen');
            $n = \humhub\modules\stadtrat\notifications\FreigabeEntschieden::instance()->from($chef)->about(\humhub\modules\post\models\Post::findOne($post->id));
            $this->stdout('        Text an Verfasser: ' . strip_tags($n->html()) . "\n");
            $pruefe('Benachrichtigung „zurückgegeben“ mit Hinweis', str_contains($n->html(), 'Bitte Datum ergänzen'));

            // 5. Verfasser veröffentlicht den Entwurf erneut
            Freigabe::$testNutzer = $autor;
            $c->getStateService()->publish();
            $c->refresh();
            $z->refresh();
            $pruefe('erneut eingereicht, Wunsch „öffentlich“ bleibt', (int)$c->state === Freigabe::STATE_FREIGABE && $z->status === 'offen' && (int)$z->sichtbarkeit === 1);

            // 6. Sichtbarkeit umschalten, während er wartet
            $z->updateAttributes(['sichtbarkeit' => Content::VISIBILITY_PRIVATE]);
            $c->visibility = Content::VISIBILITY_PUBLIC;
            $c->save();
            $c->refresh();
            $z->refresh();
            $pruefe('Umschalten auf öffentlich wird nur vorgemerkt, Beitrag bleibt privat', (int)$z->sichtbarkeit === 1 && (int)$c->visibility === 0);

            // 7. geplanter Beitrag
            $geplant = new \humhub\modules\post\models\Post($space);
            $geplant->silentContentCreation = true;
            $geplant->message = 'Vier-Augen-Test geplant';
            $geplant->content->visibility = Content::VISIBILITY_PUBLIC;
            $geplant->content->created_by = $autor->id;
            $geplant->content->getStateService()->set(Content::STATE_SCHEDULED, ['scheduled_at' => gmdate('Y-m-d H:i:s', time() + 86400)]);
            $geplant->save();
            $gz = FreigabeZeile::findOne($geplant->content->id);
            $pruefe('geplanter Beitrag wartet, Termin vorgemerkt', (int)Content::findOne($geplant->content->id)->state === Freigabe::STATE_FREIGABE && $gz && $gz->geplant_at);
            Freigabe::$testNutzer = $chef;
            Freigabe::freigeben($gz, $chef);
            $pruefe('nach Freigabe geplant statt sofort', (int)Content::findOne($geplant->content->id)->state === Content::STATE_SCHEDULED);

            // 8. Prüfer veröffentlicht direkt, Konsole (Importe) auch
            $direkt = new \humhub\modules\post\models\Post($space);
            $direkt->silentContentCreation = true;
            $direkt->message = 'Vier-Augen-Test Prüfer';
            $direkt->content->created_by = $chef->id;
            $direkt->save();
            $pruefe('Beitrag des Prüfers sofort veröffentlicht', (int)Content::findOne($direkt->content->id)->state === Content::STATE_PUBLISHED);
            Freigabe::$testNutzer = null;
            $import = new \humhub\modules\post\models\Post($space);
            $import->silentContentCreation = true;
            $import->message = 'Vier-Augen-Test Import';
            $import->content->created_by = $autor->id;
            $import->save();
            $pruefe('Konsole/Import sofort veröffentlicht', (int)Content::findOne($import->content->id)->state === Content::STATE_PUBLISHED);
        } catch (\Throwable $e) {
            $fehler++;
            $this->stderr('Ausnahme: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n");
        } finally {
            $tx->rollBack();
            Freigabe::$testNutzer = null;
            Freigabe::$stumm = false;
        }
        $this->stdout("$ok ok, $fehler Fehler (alles zurückgerollt)\n");
        return $fehler ? ExitCode::SOFTWARE : ExitCode::OK;
    }
}
