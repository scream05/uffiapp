<?php

namespace humhub\modules\kiAssistent\widgets;

use humhub\components\Widget;
use humhub\modules\kiAssistent\assets\RathauschatAsset;
use humhub\modules\kiAssistent\components\Rathauschat;
use Yii;
use yii\helpers\Url;

/**
 * Rathaus-Chat für Bürger einbinden (über LayoutAddons, nur beim vollen Seitenaufbau): Skript, Adressen und
 * übersetzte Texte für rathauschat.js. Nur wenn der Chat sichtbar ist (freigegeben bzw. Systemadmin).
 */
class RathauschatConfig extends Widget
{
    /** Texte in rathauschat.js (Schlüssel = deutscher Text, Platzhalter in geschweiften Klammern) */
    public const TEXTE = [
            'ca. {m} Min.',
            'Chat beenden',
            'Chat starten',
            'Chat wirklich beenden?',
            'Das Gespräch ist beendet.',
            'Das Gespräch wird 30 Tage gespeichert. Bitte keine Ausweisnummern, Gesundheits- oder Bankdaten senden – Auskünfte aus dem Melderegister gibt es nur nach Identitätsnachweis.',
            'Das Gespräch wurde beendet.',
            'Das Rathaus hat geantwortet. Du kannst weiterschreiben.',
            'Datenschutz',
            'Dein Anliegen',
            'Deine Nachricht',
            'Deine Nachricht …',
            'Deine Nachricht liegt beim Rathaus. Die Antwort kommt hierher – auch wenn du später wiederkommst.',
            'Du bist Nr. {p} in der Warteschlange · ca. {m} Min.',
            'Einen Moment …',
            'E-Mail für die Antwort (optional)',
            'Erneut versuchen',
            'Gerade ist niemand im Chat',
            'Gerade ist niemand mehr im Chat. Deine Nachricht bleibt beim Rathaus.',
            'Hinterlass deine Nachricht – das Rathaus antwortet zu den Öffnungszeiten.',
            'Jemand',
            'Jetzt besetzt',
            'Mitarbeitende können sich Antwortvorschläge von der KI erstellen lassen.',
            'Mit dem Rathaus chatten',
            'Nachricht senden',
            '{name} hat das Gespräch übernommen.',
            '{name} vom Rathaus ist für dich da.',
            'Neues Gespräch',
            'niemand wartet',
            '{n} warten vor dir',
            'Rathaus',
            'Rathaus-Chat',
            'Schreib direkt mit Mitarbeitenden der {ort_art}verwaltung {ort}.',
            'Sende …',
            'Senden',
            '{assistent} antwortet dir sofort automatisch, soweit er kann.',
            '{assistent} (KI, automatische Antwort)',
            '{assistent} schaut nach …',
            'Verbinde …',
            'Verbindungsfehler',
            'Wie dürfen wir dich ansprechen?',
            'Worum geht es?',
            'Zum Rathaus-Chat',
            'Zurück zu {assistent}',
    ];

    public function run()
    {
        try {
            if (!Rathauschat::sichtbar()) {
                return '';
            }
            RathauschatAsset::register($this->view);
            $urls = [];
            foreach (['lage', 'starten', 'abrufen', 'senden', 'beenden'] as $a) {
                $urls[$a] = Url::to(['/ki-assistent/rathauschat/' . $a]);
            }
            $texte = [];
            foreach (self::TEXTE as $k) {
                $texte[$k] = \humhub\modules\designwahl\components\Gemeinde::t('KiAssistentModule.base', $k);
            }
            $cfg = ['urls' => $urls, 'texte' => $texte, 'datenschutz' => Url::to(['/legal/page/view', 'pageKey' => 'privacy'])];
            $this->view->registerJs('window.rathauschatConfig = ' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';',
                \yii\web\View::POS_HEAD, 'rathauschat-config');
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
        return '';
    }
}
