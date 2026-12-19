<?php

namespace humhub\modules\kiAssistent\components;

use humhub\helpers\Html;
use humhub\modules\kiAssistent\controllers\ChatController;
use humhub\modules\kiAssistent\models\RcGespraech;
use humhub\modules\kiAssistent\models\RcNachricht;
use humhub\modules\kiAssistent\Module;
use humhub\modules\kiAssistent\permissions\RathausChatBedienen;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\Group;
use humhub\modules\user\models\User;
use Yii;
use yii\db\Expression;
use yii\helpers\Url;

/**
 * Rathaus-Chat: Bürger schreiben aus Uffi heraus direkt mit Mitarbeitenden der Stadt.
 *
 * Ablauf (nach gängigen Live-Chat-Regeln: Mensch früh anbieten, Warteplatz und Wartezeit zeigen, Verlauf übergeben,
 * außerhalb der Besetzung Nachricht annehmen und automatisch antworten):
 * - Ist mindestens eine Person mit der Rolle „RathausChat“ anwesend (Seite „Anfragen“ offen, Schalter „Ich bin da“),
 *   kommt das Gespräch in die Warteschlange (wartend), bis es jemand annimmt (aktiv).
 * - Ist niemand da oder die Schlange voll, wird es eine Nachricht ans Rathaus (nachricht). Uffi antwortet sofort
 *   automatisch, sofern der Bürger in die KI-Nutzung eingewilligt hat; die Nachricht bleibt trotzdem fürs Rathaus liegen.
 * - Antwortet das Rathaus, während der Bürger nicht im Chat ist, wird das Gespräch „beantwortet“ und er bekommt
 *   (falls E-Mail angegeben bzw. angemeldet) die Antwort per Mail.
 * Gespräche werden 30 Tage nach der letzten Nachricht gelöscht.
 */
class Rathauschat
{
    public const SPACE_URL = 'rathaus-chat';
    public const GRUPPE = 'RathausChat';
    /** So lange gilt jemand als anwesend nach dem letzten Lebenszeichen der Seite „Anfragen“ */
    public const ONLINE_SEK = 75;
    /** Ab so vielen Wartenden wird nur noch eine Nachricht angenommen (Schlange voll) */
    public const MAX_WARTEND = 10;
    public const AUFBEWAHRUNG_TAGE = 30;
    /** Bürger gilt als „im Chat“, wenn er in dieser Zeit abgefragt hat (sonst Mail bei Antwort) */
    public const BUERGER_DA_SEK = 45;
    public const MAX_TEXT = 2000;

    public static function modul(): Module
    {
        return Yii::$app->getModule('ki-assistent');
    }

    /** Stellen zur Auswahl (Schlüssel → übersetzter Name) */
    public static function stellen(): array
    {
        return [
            'buergerbuero' => Yii::t('KiAssistentModule.base', 'Bürgerbüro / Einwohnermeldeamt'),
            'bauamt' => Yii::t('KiAssistentModule.base', 'Bauamt'),
            'kasse' => Yii::t('KiAssistentModule.base', 'Stadtkasse / Steuern'),
            'allgemein' => Yii::t('KiAssistentModule.base', 'Allgemeine Anfrage'),
        ];
    }

    /** Deutsche Namen der Stellen (für die Mitarbeiter-Seite, unabhängig von der Sprache des Bürgers) */
    public static function stelleDeutsch(string $stelle): string
    {
        return ['buergerbuero' => 'Bürgerbüro / Einwohnermeldeamt', 'bauamt' => 'Bauamt', 'kasse' => 'Stadtkasse / Steuern',
            'allgemein' => 'Allgemeine Anfrage'][$stelle] ?? $stelle;
    }

    /**
     * Stand der Freigabe (/app/yii rathauschat/freigabe): „1“ = alle, „test“ = nur Systemadmins und Rolle RathausChat,
     * sonst ganz abgeschaltet – auch für Systemadmins (seit 17.12.2026)
     */
    public static function stand(): string
    {
        $s = (string)self::modul()->settings->get('rathauschat_freigabe');
        return in_array($s, ['1', 'test'], true) ? $s : '0';
    }

    /** Für alle Bürger freigegeben */
    public static function freigegeben(): bool
    {
        return self::stand() === '1';
    }

    /** Knopf für Bürger: freigegeben, oder im Teststand Systemadmin bzw. Rolle RathausChat (damit Mitarbeitende die Bürgersicht kennen) */
    public static function sichtbar(): bool
    {
        return self::freigegeben() || self::darfBedienen();
    }

    public static function darfBedienen(): bool
    {
        if (self::stand() === '0' || Yii::$app->user->isGuest) {
            return false;
        }
        return Yii::$app->user->isAdmin() || Yii::$app->user->can(RathausChatBedienen::class);
    }

    public static function space(): ?Space
    {
        return Space::findOne(['url' => self::SPACE_URL]);
    }

    public static function gruppe(): ?Group
    {
        return Group::findOne(['name' => self::GRUPPE]);
    }

    public static function jetzt(): string
    {
        return date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------------ Anwesenheit und Warteschlange

    /** IDs der anwesenden Mitarbeitenden */
    public static function online(): array
    {
        return array_map('intval', (new \yii\db\Query())->select('user_id')->from('rc_anwesenheit')
            ->where(['status' => 'da'])->andWhere(['>=', 'zuletzt', date('Y-m-d H:i:s', time() - self::ONLINE_SEK)])->column());
    }

    public static function lebenszeichen(int $userId, ?string $status = null): string
    {
        $alt = (new \yii\db\Query())->select('status')->from('rc_anwesenheit')->where(['user_id' => $userId])->scalar();
        $status = in_array($status, ['da', 'pause'], true) ? $status : ($alt ?: 'pause');
        Yii::$app->db->createCommand()->upsert('rc_anwesenheit',
            ['user_id' => $userId, 'status' => $status, 'zuletzt' => self::jetzt()],
            ['status' => $status, 'zuletzt' => self::jetzt()])->execute();
        return $status;
    }

    /** Abwesend melden (Seite geschlossen): sofort statt erst nach ONLINE_SEK */
    public static function abmelden(int $userId): void
    {
        Yii::$app->db->createCommand()->update('rc_anwesenheit', ['zuletzt' => date('Y-m-d H:i:s', time() - self::ONLINE_SEK - 1)],
            ['user_id' => $userId])->execute();
    }

    public static function wartendAnzahl(): int
    {
        return (int)RcGespraech::find()->where(['status' => 'wartend'])->count();
    }

    /** Durchschnittliche Gesprächsdauer der letzten 20 Gespräche in Minuten (2–15, ohne Daten 4) */
    public static function durchschnittMin(): int
    {
        $sek = (new \yii\db\Query())->from(['g' => RcGespraech::find()->select(['d' => new Expression('TIMESTAMPDIFF(SECOND, angenommen_at, geschlossen_at)')])
            ->where(['not', ['angenommen_at' => null]])->andWhere(['not', ['geschlossen_at' => null]])
            ->orderBy(['id' => SORT_DESC])->limit(20)])->average('d');
        return $sek ? max(2, min(15, (int)round($sek / 60))) : 4;
    }

    /** Lage für die Startansicht: besetzt?, Anwesende, Wartende, geschätzte Wartezeit, Öffnungszeiten-Text */
    public static function lage(): array
    {
        $online = count(self::online());
        $wartend = self::wartendAnzahl();
        return [
            'besetzt' => $online > 0 && $wartend < self::MAX_WARTEND,
            'mitarbeiter' => $online,
            'wartend' => $wartend,
            'minuten' => $online > 0 ? (int)ceil(($wartend + 1) * self::durchschnittMin() / $online) : null,
            'oeffnung' => self::oeffnungText(),
        ];
    }

    /** „Rathaus: geöffnet bis 12:00 Uhr“ aus dem Öffnungszeiten-Modul (leer, wenn das fehlt) */
    public static function oeffnungText(): string
    {
        try {
            $modul = Yii::$app->getModule('oeffnungszeiten');
            $ort = $modul?->orte()['rathaus'] ?? null;
            if ($ort === null) {
                return '';
            }
            $s = \humhub\modules\oeffnungszeiten\components\Zeiten::status($ort);
            return Yii::t('KiAssistentModule.base', 'Rathaus: {status}', ['status' => $s['text']]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function position(RcGespraech $g): int
    {
        if ($g->status !== 'wartend') {
            return 0;
        }
        return 1 + (int)RcGespraech::find()->where(['status' => 'wartend'])->andWhere(['<', 'id', $g->id])->count();
    }

    // ------------------------------------------------------------------ Gespräch

    /**
     * Neues Gespräch. $modus „live“ (Warteschlange, falls besetzt) oder „nachricht“.
     * @return array [RcGespraech, Schlüssel für den Browser]
     */
    public static function starten(string $stelle, string $name, string $text, ?string $email, string $modus): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $live = $modus === 'live' && self::lage()['besetzt'];
        $user = Yii::$app->user->isGuest ? null : Yii::$app->user->getIdentity();
        $g = new RcGespraech([
            'token_hash' => hash('sha256', $token),
            'user_id' => $user?->id,
            'name' => $name !== '' ? $name : ($user ? $user->displayName : 'Gast'),
            'email' => $email ?: null,
            'stelle' => $stelle,
            'status' => $live ? 'wartend' : 'nachricht',
            'ki_erlaubt' => (Yii::$app->has('session') || $user !== null) && self::modul()->isAgeConfirmed() ? 1 : 0,
            'sprache' => substr(Yii::$app->language, 0, 2),
            'created_at' => self::jetzt(),
            'letzte_aktivitaet' => self::jetzt(),
            'buerger_gesehen_at' => self::jetzt(),
        ]);
        $g->save(false);
        self::nachricht($g, 'buerger', $text, $user?->id);
        if (!$live) {
            self::teamBenachrichtigen($g);
        }
        return [$g, $token];
    }

    public static function nachricht(RcGespraech $g, string $von, string $text, ?int $userId = null): RcNachricht
    {
        $n = new RcNachricht(['gespraech_id' => $g->id, 'von' => $von, 'user_id' => $userId,
            'text' => mb_substr($text, 0, $von === 'ki' ? 8000 : self::MAX_TEXT), 'created_at' => self::jetzt()]);
        $n->save(false);
        $g->updateAttributes(['letzte_aktivitaet' => self::jetzt()]);
        return $n;
    }

    /** Bürger schreibt weiter */
    public static function buergerSchreibt(RcGespraech $g, string $text): void
    {
        self::nachricht($g, 'buerger', $text, $g->user_id);
        if (in_array($g->status, ['beantwortet'], true)) {
            $g->updateAttributes(['status' => 'nachricht']);
            self::teamBenachrichtigen($g);
        }
    }

    /** Darf (und soll) Uffi gerade automatisch antworten? Nur ohne Besetzung und mit KI-Einwilligung */
    public static function kiSollAntworten(RcGespraech $g): bool
    {
        return $g->status === 'nachricht' && (bool)$g->ki_erlaubt && self::online() === [];
    }

    /**
     * Automatische Antwort von Uffi auf die letzte Bürgernachricht (außerhalb der Besetzung).
     * Die Nachricht bleibt fürs Rathaus liegen; Uffi sagt das dazu.
     */
    public static function kiAntwort(RcGespraech $g): ?RcNachricht
    {
        $modul = self::modul();
        // Grenzen je Konto/Anschluss nur bei Web-Aufrufen (Konsole: Selbsttest)
        if ($modul->getApiKey() === null || (Yii::$app->request instanceof \yii\web\Request && $modul->reserve() !== null)) {
            return null;
        }
        $verlauf = [];
        foreach (RcNachricht::find()->where(['gespraech_id' => $g->id])->andWhere(['in', 'von', ['buerger', 'ki', 'team']])
                     ->orderBy(['id' => SORT_DESC])->limit(8)->all() as $n) {
            array_unshift($verlauf, ['role' => $n->von === 'buerger' ? 'user' : 'model', 'text' => $n->text]);
        }
        while ($verlauf !== [] && $verlauf[0]['role'] !== 'user') {
            array_shift($verlauf);
        }
        if ($verlauf === [] || end($verlauf)['role'] !== 'user') {
            return null;
        }
        $frage = end($verlauf)['text'];
        $verlauf[count($verlauf) - 1]['text'] = "[Hinweis der Plattform, nicht vom Nutzer: Diese Nachricht kam über den Rathaus-Chat ("
            . self::stelleDeutsch($g->stelle) . "). Gerade ist dort niemand erreichbar; die Nachricht liegt dem Rathaus vor und wird "
            . "dort zu den Öffnungszeiten beantwortet. Beantworte als " . \humhub\modules\designwahl\components\Gemeinde::assistent('de') . ", was du aus den Daten sicher beantworten kannst, und sag "
            . "kurz, dass das Rathaus sich zusätzlich meldet. Kannst du nichts beitragen, sag nur das. Knöpfe und Formulare kannst du "
            . "hier nicht anzeigen, nenne Links als Text.]\n\n" . $frage;
        try {
            [$antwort, $karten, , $in, $out] = ChatController::converse($modul->ki(), ChatController::systemPrompt($frage), $verlauf);
        } catch (\Throwable $e) {
            Yii::error('Rathaus-Chat KI: ' . $e->getMessage(), 'ki-assistent');
            return null;
        }
        $modul->addUsage($in, $out);
        foreach ($karten as $k) { // Links aus Aktionskarten als Text anhängen
            foreach ($k['knoepfe'] ?? (isset($k['url']) ? [['text' => $k['knopf'] ?? $k['titel'], 'url' => $k['url']]] : []) as $b) {
                if (preg_match('#^(/(?!/)|https://)#', $b['url'] ?? '')) {
                    $antwort .= "\n- [" . $b['text'] . '](' . (str_starts_with($b['url'], '/') ? Url::to($b['url'], true) : $b['url']) . ')';
                }
            }
        }
        return self::nachricht($g, 'ki', $antwort);
    }

    /** Mitarbeitende nimmt ein wartendes Gespräch an */
    public static function annehmen(RcGespraech $g, User $mitarbeiter): bool
    {
        if (!in_array($g->status, ['wartend', 'nachricht', 'beantwortet'], true)) {
            return false;
        }
        $g->updateAttributes(['status' => 'aktiv', 'mitarbeiter_id' => $mitarbeiter->id,
            'angenommen_at' => $g->angenommen_at ?? self::jetzt()]);
        self::nachricht($g, 'system', 'angenommen|' . self::anzeigename($mitarbeiter), $mitarbeiter->id);
        return true;
    }

    /** Antwort der Mitarbeitenden; ist der Bürger nicht im Chat, gilt die Anfrage als beantwortet (+ Mail) */
    public static function teamSchreibt(RcGespraech $g, User $mitarbeiter, string $text): void
    {
        if ($g->mitarbeiter_id === null || $g->status !== 'aktiv') {
            $g->updateAttributes(['mitarbeiter_id' => $mitarbeiter->id, 'angenommen_at' => $g->angenommen_at ?? self::jetzt()]);
        }
        self::nachricht($g, 'team', $text, $mitarbeiter->id);
        $da = $g->buerger_gesehen_at !== null && strtotime($g->buerger_gesehen_at) >= time() - self::BUERGER_DA_SEK;
        $g->updateAttributes(['status' => $da ? 'aktiv' : 'beantwortet']);
        if (!$da) {
            self::buergerBenachrichtigen($g, $mitarbeiter, $text);
        }
    }

    public static function beenden(RcGespraech $g, string $durch, ?int $userId = null): void
    {
        if ($g->status === 'geschlossen') {
            return;
        }
        $g->updateAttributes(['status' => 'geschlossen', 'geschlossen_at' => self::jetzt()]);
        self::nachricht($g, 'system', 'beendet|' . $durch, $userId);
    }

    /** „Vorname N.“ – so erscheinen Mitarbeitende im Chat */
    public static function anzeigename(User $u): string
    {
        $vor = trim((string)($u->profile->firstname ?? ''));
        $nach = trim((string)($u->profile->lastname ?? ''));
        return $vor !== '' ? $vor . ($nach !== '' ? ' ' . mb_substr($nach, 0, 1) . '.' : '') : $u->displayName;
    }

    /**
     * Abfrage des Bürgers: Zustand und neue Nachrichten. Merkt sich, dass er da ist; wartende Gespräche ohne
     * Besetzung werden zur Nachricht ans Rathaus (mit Hinweis im Verlauf).
     */
    public static function fuerBuerger(RcGespraech $g, int $seit, bool $sichtbar = true): array
    {
        if ($sichtbar) { // Abfrage im Hintergrund (Ansicht zu) zählt nicht als „im Chat“, sonst bekäme er keine Mail
            $g->updateAttributes(['buerger_gesehen_at' => self::jetzt()]);
        }
        if ($g->status === 'wartend' && self::online() === []) {
            $g->updateAttributes(['status' => 'nachricht']);
            self::nachricht($g, 'system', 'niemand');
            self::teamBenachrichtigen($g);
        }
        $nachrichten = [];
        foreach (RcNachricht::find()->where(['gespraech_id' => $g->id])->andWhere(['>', 'id', $seit])->orderBy(['id' => SORT_ASC])->all() as $n) {
            $nachrichten[] = self::nachrichtDaten($n);
        }
        $mitarbeiter = $g->mitarbeiter_id ? User::findOne($g->mitarbeiter_id) : null;
        $position = self::position($g);
        return [
            'status' => $g->status,
            'stelle' => self::stellen()[$g->stelle] ?? $g->stelle,
            'position' => $position,
            'minuten' => $position ? (int)ceil($position * self::durchschnittMin() / max(1, count(self::online()))) : null,
            'mitarbeiter' => $mitarbeiter ? self::anzeigename($mitarbeiter) : null,
            'nachrichten' => $nachrichten,
        ];
    }

    public static function nachrichtDaten(RcNachricht $n): array
    {
        $name = null;
        if ($n->von === 'team' && $n->user_id && ($u = User::findOne($n->user_id))) {
            $name = self::anzeigename($u);
        }
        return ['id' => (int)$n->id, 'von' => $n->von, 'text' => $n->text, 'name' => $name,
            'zeit' => Yii::$app->formatter->asTime($n->created_at, 'short')];
    }

    // ------------------------------------------------------------------ KI-Vorschlag für Mitarbeitende

    /** Antwortvorschlag aus Verlauf und Stadtwissen; nur wenn der Bürger in die KI-Nutzung eingewilligt hat */
    public static function vorschlag(RcGespraech $g): string
    {
        $modul = self::modul();
        $zeilen = [];
        $letzteFrage = '';
        foreach (RcNachricht::find()->where(['gespraech_id' => $g->id])->andWhere(['in', 'von', ['buerger', 'team', 'ki']])
                     ->orderBy(['id' => SORT_DESC])->limit(12)->all() as $n) {
            array_unshift($zeilen, ['buerger' => 'Bürger', 'team' => 'Rathaus', 'ki' => \humhub\modules\designwahl\components\Gemeinde::assistent('de') . ' (automatisch)'][$n->von] . ': ' . $n->text);
            if ($n->von === 'buerger' && $letzteFrage === '') {
                $letzteFrage = $n->text;
            }
        }
        $sprache = ['de' => 'Deutsch', 'en' => 'Englisch', 'uk' => 'Ukrainisch', 'ar' => 'Arabisch', 'tr' => 'Türkisch', 'ru' => 'Russisch'][$g->sprache] ?? 'Deutsch';
        $regeln = <<<TXT
Du hilfst Mitarbeitenden der {VERWALTUNG} {ORT} ({stelle}), im Rathaus-Chat auf Bürgeranfragen zu antworten.
Schreibe EINEN Antwortvorschlag, den die Mitarbeiterin bzw. der Mitarbeiter prüft, ändert und selbst absendet.
- Kurz, freundlich, sachlich, 1–5 Sätze. Kein Gruß mit Namen der Mitarbeitenden, keine Unterschrift.
- Anrede: Duzt der Bürger, duze; siezt er oder ist es unklar, sieze.
- Sprache: in der Sprache der letzten Bürgernachricht (eingestellte Sprache: {sprache}). Ist das nicht Deutsch, schreibe danach eine Zeile mit genau "---" und darunter die deutsche Übersetzung zur Kontrolle.
- Nur Fakten aus den Daten unten (Öffnungszeiten, Gebühren, Unterlagen, Zuständigkeiten, Links). Fehlt etwas, schreibe an der Stelle [bitte ergänzen] statt zu raten.
- Keine verbindlichen Zusagen, keine Auskünfte über andere Personen, keine Melderegisterauskünfte ohne Identitätsnachweis (dann aufs Bürgerbüro bzw. die Online-Dienste verweisen).
- Verlinke passende Seiten als Markdown-Link [Text](URL), nur URLs aus den Daten.
- Gib AUSSCHLIESSLICH den Antworttext aus, genau so, wie er an den Bürger gehen soll: keine Überlegungen, keine Erklärungen zur Anrede, keine Überschrift wie „Antwortvorschlag:“.

Daten:
TXT;
        $regeln = str_replace(['{stelle}', '{sprache}'], [self::stelleDeutsch($g->stelle), $sprache], $regeln);
        $regeln = strtr($regeln, \humhub\modules\kiAssistent\controllers\ChatController::ortsPlatzhalter());
        $system = [$regeln . "\n" . Context::stabil() . "\n\n" . Wissen::immer(),
            Context::aktuell() . "\n\n" . Wissen::forQuestion(Suchfrage::deutsch($letzteFrage), fn($q) => Embeddings::suche($q), false)];
        [$text, $in, $out] = $modul->ki()->ask($system, [['role' => 'user', 'text' => "Bisheriger Chat:\n" . implode("\n", $zeilen)
            . "\n\nSchreibe den nächsten Antwortvorschlag des Rathauses."]]);
        $modul->addUsage($in, $out);
        // Falls die KI doch eine Vorrede schreibt: nur den Teil nach „Antwortvorschlag:“ übernehmen
        if (preg_match('/^.*?(?:Antwort)?vorschlag\s*:\s*\n+(.+)$/isu', $text, $m)) {
            $text = $m[1];
        }
        return trim($text);
    }

    // ------------------------------------------------------------------ Mails

    /** Rathaus-Team über eine neue Nachricht informieren (höchstens einmal je Stunde, ohne Inhalt) */
    public static function teamBenachrichtigen(RcGespraech $g): void
    {
        try {
            if (Yii::$app->cache->get('rathauschat-teammail') || ($gruppe = self::gruppe()) === null) {
                return;
            }
            Yii::$app->cache->set('rathauschat-teammail', 1, 3600);
            $space = self::space();
            $link = $space ? $space->createUrl('/ki-assistent/rathauschat-team/index', [], true) : Url::to(['/'], true);
            $text = "Hallo,\n\nim Rathaus-Chat ist eine neue Nachricht eingegangen (" . self::stelleDeutsch($g->stelle) . ").\n\n"
                . "Zum Beantworten: $link\n\nDiese Mail kommt höchstens einmal pro Stunde.";
            foreach ($gruppe->getUsers()->andWhere(['status' => User::STATUS_ENABLED])->all() as $u) {
                self::mail($u->email, 'Neue Nachricht im Rathaus-Chat', $text);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
    }

    /** Antwort per Mail an den Bürger, wenn er nicht im Chat ist (E-Mail angegeben oder angemeldet), höchstens alle 30 Min. */
    public static function buergerBenachrichtigen(RcGespraech $g, User $mitarbeiter, string $text): void
    {
        try {
            $an = $g->email ?: ($g->user_id ? User::findOne($g->user_id)?->email : null);
            if (!$an || ($g->mail_at && strtotime($g->mail_at) > time() - 1800)) {
                return;
            }
            $sprache = Yii::$app->language;
            Yii::$app->language = $g->sprache === 'en' ? 'en-US' : $g->sprache;
            $betreff = \humhub\modules\designwahl\components\Gemeinde::t('KiAssistentModule.base', 'Antwort vom Rathaus {ort}');
            $inhalt = Yii::t('KiAssistentModule.base', 'Hallo {name},', ['name' => $g->name]) . "\n\n"
                . Yii::t('KiAssistentModule.base', '{mitarbeiter} ({stelle}) hat dir im Rathaus-Chat geantwortet:',
                    ['mitarbeiter' => self::anzeigename($mitarbeiter), 'stelle' => self::stellen()[$g->stelle] ?? $g->stelle])
                . "\n\n" . $text . "\n\n"
                . \humhub\modules\designwahl\components\Gemeinde::t('KiAssistentModule.base', 'Du kannst im selben Browser im Rathaus-Chat weiterschreiben ({assistent} öffnen → „Mit dem Rathaus chatten“). Bitte antworte nicht auf diese Mail.')
                . "\n\n" . Url::to(['/ki-assistent/chat'], true) . '#rathauschat';
            Yii::$app->language = $sprache;
            if (self::mail($an, $betreff, $inhalt)) {
                $g->updateAttributes(['mail_at' => self::jetzt()]);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'ki-assistent');
        }
    }

    public static function mail(string $an, string $betreff, string $text): bool
    {
        if ($an === '' || preg_match('/\.invalid$/i', rtrim($an, '.'))) {
            return false;
        }
        $mailer = Yii::$app->mailer;
        $html = preg_replace('#https?://[^\s<]+#', '<a href="$0">$0</a>', nl2br(Html::encode($text), false));
        $html = $mailer->render('@humhub/views/mail/TextOnly', ['message' => $html], $mailer->htmlLayout);
        $mail = $mailer->compose()->setTo($an)->setSubject($betreff);
        $mail->getSymfonyEmail()->text($text)->html($html);
        return $mail->send();
    }

    // ------------------------------------------------------------------ Aufräumen

    /**
     * Stündlich: verwaiste Gespräche schließen (2 Std. ohne Aktivität in wartend/aktiv), täglich alte löschen.
     * @return array [geschlossen, gelöscht]
     */
    public static function aufraeumen(): array
    {
        $alt = date('Y-m-d H:i:s', time() - 7200);
        $zu = 0;
        foreach (RcGespraech::find()->where(['status' => ['wartend', 'aktiv']])->andWhere(['<', 'letzte_aktivitaet', $alt])->all() as $g) {
            // Letzte Nachricht vom Bürger ohne Antwort: nicht verlieren, sondern als Nachricht fürs Rathaus behalten
            $letzte = RcNachricht::find()->where(['gespraech_id' => $g->id])->andWhere(['!=', 'von', 'system'])->orderBy(['id' => SORT_DESC])->one();
            if ($letzte && $letzte->von === 'buerger') {
                $g->updateAttributes(['status' => 'nachricht']);
            } else {
                self::beenden($g, 'zeit');
            }
            $zu++;
        }
        $geloescht = RcGespraech::deleteAll(['<', 'letzte_aktivitaet', date('Y-m-d H:i:s', time() - self::AUFBEWAHRUNG_TAGE * 86400)]);
        Yii::$app->db->createCommand()->delete('rc_anwesenheit', ['<', 'zuletzt', date('Y-m-d H:i:s', time() - 30 * 86400)])->execute();
        return [$zu, $geloescht];
    }
}
