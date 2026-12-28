<?php

namespace humhub\modules\designwahl\components;

use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use Yii;
use yii\db\Query;
use yii\helpers\Url;

/**
 * Auskunft nach Art. 15 DSGVO („Meine Daten“ in den Kontoeinstellungen, AuskunftController): sammelt alles, was zu einem
 * Konto gespeichert ist. Verknüpft wird über die Kontonummer und, wo Einträge ohne Konto entstehen (Mängelmeldung als Gast,
 * Einladungen …), über die bestätigte E-Mail-Adresse des Kontos.
 *
 * Bewusst nicht enthalten: Geheimnisse (Passwort-Prüfsumme, 2FA-Schlüssel, Zugangs-Token – nur der Vermerk, dass es sie gibt),
 * Kursanmeldungen (Verantwortlicher ist der Verein, wir sind nur Auftragsverarbeiter – nur Hinweis) und Angaben, die Rechte
 * anderer berühren (wer hat mich blockiert/gemeldet). Was fehlt, steht in data/auskunft.md auf der Seite und im Archiv.
 *
 * Neue Tabellen mit Kontobezug: hier einen Bereich ergänzen. Vergessenes fängt vermerke() als Anzahl je Tabelle auf;
 * `scripts/run-setup.sh auskunft-test` prüft beides.
 *
 * Spaltennamen (Schlüssel der Zeilen) sind deutsch und werden erst bei der Anzeige übersetzt, damit daten.json gleich bleibt.
 */
class Auskunft
{
    /** Tabellen.Spalten, die ein eigener Bereich ausgibt (alle übrigen Kontobezüge zählt vermerke()) */
    public const ABGEDECKT = [
        'user.id', 'profile.user_id', 'user_password.user_id', 'user_auth.user_id', 'group_user.user_id', 'space_membership.user_id',
        'content.created_by', 'comment.created_by', 'like.created_by', 'content_bookmark.user_id', 'user_follow.user_id',
        'calendar_entry_participant.user_id', 'poll_answer_user.created_by', 'question_answer.created_by', 'question_answer_vote.user_id',
        'task_user.user_id', 'message_entry.user_id', 'message_entry.created_by', 'user_message.user_id', 'file.created_by', 'notification.user_id', 'fcmpush_user.user_id',
        'user_http_session.user_id', 'statistik_konto_tag.user_id', 'designwahl_zuletzt_aktiv.user_id', 'maengel_kontakt.user_id',
        'maengel_auch.user_id', 'verein_verwalter.user_id', 'verein_beitrag.user_id', 'gewerbe_verwalter.user_id', 'gewerbe_beitrag.user_id',
        'gewerbe_einloesung.user_id', 'vorschlag_stimme.user_id', 'nh_eintrag.created_by', 'nh_meldung.user_id', 'rc_gespraech.user_id',
        'user_invite.user_originator_id', 'report_content.created_by', 'user_friendship.user_id', 'user_friendship.friend_user_id',
        'external_calendar_export.user_id', 'vv_rolle.user_id', 'vv_versand.user_id', 'kurs_anmeldung.user_id', 'user_mentioning.user_id',
    ];

    /** Sieht wie ein Kontobezug aus, ist aber keiner – oder darf nicht genannt werden */
    public const AUSGENOMMEN = [
        'bauhof_nachricht.mitarbeiter_id', 'maengel_auftrag.mitarbeiter_id', // Nummer aus bauhof_mitarbeiter
        'vv_buchung.storno_von', // Nummer einer Buchung
        'contentcontainer_blocked_users.user_id', // verriete, wer dieses Konto blockiert hat
    ];

    /** Spalten mit festen deutschen Werten (ja, zugesagt …), die bei der Anzeige übersetzt werden – alle anderen sind Daten und bleiben, wie sie sind */
    public const FESTE_WERTE = ['Angabe', 'Zustimmung', 'Art', 'Stand', 'Leitung', 'Sichtbar für', 'Antwort', 'Mit Benachrichtigung', 'Richtung', 'Von', 'Stimme',
        'Infos per E-Mail', 'Infos per WhatsApp', 'Für andere', 'Gelesen', 'Per E-Mail'];

    /** Einstellungen mit Geheimnissen: nur der Vermerk, nicht der Wert */
    private const GEHEIM = '/secret|token|passwor|recovery|twofaCode$|auth_?key/i';

    /** Lesbare Namen der Felder in vv_mitglied, soweit der Spaltenname nicht genügt */
    private const VV_FELDER = ['nr' => 'Mitgliedsnummer', 'strasse' => 'Straße', 'plz' => 'PLZ', 'email' => 'E-Mail-Adresse', 'antrag_am' => 'Antrag am',
        'iban' => 'IBAN', 'bic' => 'BIC', 'mandat_ref' => 'SEPA-Mandat', 'mandat_datum' => 'SEPA-Mandat vom', 'mandat_genutzt' => 'SEPA-Mandat genutzt',
        'created_at' => 'Erstellt am', 'updated_at' => 'Geändert am'];

    /** Datei-Obergrenze im Archiv; darüber steht die Datei nur in der Liste (Abruf dann auf Anfrage) */
    public const MAX_DATEIEN = 400 * 1024 * 1024;

    private array $bereiche = [];
    private int $id;
    private string $mail;

    public function __construct(private readonly User $user)
    {
        $this->id = (int)$user->id;
        $this->mail = mb_strtolower(trim((string)$user->email));
    }

    /**
     * @return array[] [['titel' => deutsch, 'hinweis' => deutsch|null, 'fehler' => bool, 'zeilen' => [[Spalte => Wert], …]], …],
     *                 nur Bereiche mit Einträgen
     */
    public function bereiche(): array
    {
        if ($this->bereiche) {
            return $this->bereiche;
        }
        foreach ([
            'Konto' => 'konto', 'Profil' => 'profil', 'Gruppen' => 'gruppen', 'Zustimmungen' => 'zustimmungen', 'Einstellungen' => 'einstellungen',
            'Mitgliedschaft in Bereichen' => 'mitgliedschaften', 'Beiträge, Termine und Meldungen' => 'inhalte', 'Kommentare' => 'kommentare',
            'Gefällt mir' => 'gefaelltMir', 'Gemerkte Inhalte' => 'gemerkt', 'Wem und was du folgst' => 'folgt', 'Zu- und Absagen bei Terminen' => 'teilnahmen',
            'Umfragen, Fragen und Aufgaben' => 'umfragen', 'Private Nachrichten' => 'nachrichten', 'Hochgeladene Dateien' => 'dateien',
            'Mängelmelder: Kontaktdaten' => 'mangelKontakt', 'Mängelmelder: Nachrichten zu deinen Meldungen' => 'mangelNachrichten', 'Mängelmelder: Betrifft mich auch' => 'mangelAuch',
            'Vereine und Betriebe' => 'vereineBetriebe', 'Eingelöste Gutscheine' => 'gutscheine', 'Stimmen bei Vorschlägen' => 'stimmen',
            'Nachbarn helfen' => 'nachbarn', 'Rathaus-Chat' => 'rathausChat', 'Trägerverein' => 'traegerverein', 'Kursanmeldungen' => 'kurse',
            'Einladungen' => 'einladungen', 'Kontakte und Blockierungen' => 'kontakte', 'Von dir gemeldete Inhalte' => 'gemeldet',
            'Benachrichtigungen' => 'benachrichtigungen', 'Geräte und Anmeldungen' => 'geraete', 'Tage, an denen du aktiv warst' => 'aktiveTage',
            'Fehlerprotokoll' => 'protokoll', 'Weitere Vermerke' => 'vermerke',
        ] as $titel => $methode) {
            try {
                $r = $this->$methode();
                $zeilen = $r['zeilen'] ?? $r;
                if ($zeilen) {
                    $this->bereiche[] = ['titel' => $titel, 'hinweis' => $r['hinweis'] ?? null, 'fehler' => false, 'zeilen' => array_values($zeilen)];
                }
            } catch (\Throwable $e) {
                // nie stillschweigend weglassen: die Auskunft wäre sonst unbemerkt unvollständig
                Yii::error("Auskunft Konto {$this->id}, Bereich $titel: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'designwahl');
                $this->bereiche[] = ['titel' => $titel, 'fehler' => true, 'zeilen' => [],
                    'hinweis' => 'Dieser Bereich konnte gerade nicht gelesen werden. Bitte versuche es später noch einmal oder schreib uns.'];
            }
        }
        return $this->bereiche;
    }

    // ---- Hilfen ----

    private static function da(string ...$tabellen): bool
    {
        foreach ($tabellen as $t) {
            if (Yii::$app->db->getTableSchema($t) === null) {
                return false;
            }
        }
        return true;
    }

    private static function q(string $tabelle, $wo, array|string $ordnung = []): array
    {
        return self::da($tabelle) ? (new Query())->from($tabelle)->where($wo)->orderBy($ordnung)->all() : [];
    }

    private static function zeit($unix): ?string
    {
        return $unix ? date('Y-m-d H:i:s', (int)$unix) : null;
    }

    private static function ja($wert): string
    {
        return $wert ? 'ja' : 'nein';
    }

    /** Einträge des Kontos, dazu solche ohne Konto mit derselben E-Mail-Adresse */
    private function kontoOderMail(): array
    {
        $konto = ['user_id' => $this->id];
        return $this->mail === '' ? $konto : ['or', $konto, ['and', ['user_id' => null], ['LOWER([[email]])' => $this->mail]]];
    }

    private static function person($id): ?string
    {
        static $namen = [];
        return $id ? ($namen[$id] ??= User::findOne((int)$id)?->displayName ?? 'gelöschtes Konto') : null;
    }

    /** Bezeichnung einer Inhaltsart, z. B. „Termin“ */
    private static function art(?string $klasse): string
    {
        static $arten = [];
        return $arten[$klasse] ??= (function () use ($klasse) {
            try {
                if ($klasse === Space::class) {
                    return 'Bereich';
                }
                if ($klasse === User::class) {
                    return 'Mitglied';
                }
                if (is_subclass_of($klasse, ContentActiveRecord::class)) {
                    return (string)(new $klasse())->getContentName();
                }
            } catch (\Throwable) {
            }
            return substr((string)strrchr('\\' . $klasse, '\\'), 1);
        })();
    }

    /** [Art, Titel/Anfang des Textes, Adresse] eines Inhalts, auf den sich ein Eintrag bezieht */
    private static function inhalt($contentId): array
    {
        static $cache = [];
        return $cache[$contentId] ??= (function () use ($contentId) {
            $c = $contentId ? Content::findOne((int)$contentId) : null;
            if ($c === null) {
                return ['Art' => null, 'Inhalt' => 'gelöscht', 'Adresse' => null];
            }
            $titel = '';
            try {
                $titel = trim(strip_tags((string)$c->getPolymorphicRelation()?->getContentDescription()));
            } catch (\Throwable) {
            }
            return ['Art' => self::art($c->object_model), 'Inhalt' => mb_strimwidth($titel, 0, 120, '…'), 'Adresse' => self::link($c->id)];
        })();
    }

    private static function link($contentId): string
    {
        return Url::to(['/content/perma', 'id' => $contentId], true);
    }

    private static function bezug(array $reihen, array $spalten = []): array
    {
        return array_map(fn($r) => self::inhalt($r['content_id'])
            + array_map(fn($s) => $s instanceof \Closure ? $s($r) : $r[$s], $spalten), $reihen);
    }

    /** Leere Felder weglassen */
    private static function gefuellt(array $zeile): array
    {
        return array_filter($zeile, fn($v) => $v !== null && $v !== '');
    }

    // ---- Bereiche ----

    private function konto(): array
    {
        $u = $this->user;
        $pw = (new Query())->from('user_password')->where(['user_id' => $this->id])->max('created_at');
        $a = [
            'Kontonummer' => $this->id, 'Kennung' => $u->guid, 'Benutzername' => $u->username, 'E-Mail-Adresse' => $u->email,
            'Sprache' => $u->language, 'Zeitzone' => $u->time_zone, 'Registriert am' => $u->created_at, 'Zuletzt geändert' => $u->updated_at,
            'Letzte Anmeldung' => $u->last_login, 'Zuletzt genutzt' => ZuletztAktiv::fuer([$this->id])[$this->id] ?? null,
            'Herkunft der Anmeldung' => $u->user_source,
            'Passwort (Prüfsumme)' => $pw ? 'gespeichert, aus Sicherheitsgründen nicht angezeigt' : null, 'Passwort gesetzt am' => $pw,
        ];
        foreach (self::q('user_auth', ['user_id' => $this->id]) as $i => $r) {
            $a['Anmeldedienst ' . ($i + 1)] = $r['source'] . ': ' . $r['source_id'];
        }
        return self::paare($a);
    }

    private static function paare(array $a): array
    {
        $a = self::gefuellt($a);
        return array_map(fn($k, $v) => ['Angabe' => $k, 'Wert' => $v], array_keys($a), $a);
    }

    private function profil(): array
    {
        $titel = ['birthday_hide_year' => 'Geburtsjahr verbergen'];
        foreach (\humhub\modules\user\models\ProfileField::find()->all() as $f) {
            $titel[$f->internal_name] = Yii::t($f->getTranslationCategory(), $f->title);
        }
        $a = [];
        foreach ((new Query())->from('profile')->where(['user_id' => $this->id])->one() ?: [] as $k => $v) {
            if ($k !== 'user_id' && $v !== '0') { // 0 = Schalter „Jahr verbergen“ aus
                $a[$titel[$k] ?? $k] = $v;
            }
        }
        foreach ($this->bilder() as $name => $b) {
            $a[ucfirst($name)] = "dateien/$name.jpg";
        }
        return self::paare($a);
    }

    private function gruppen(): array
    {
        return array_map(fn($r) => ['Gruppe' => $r['name'], 'Leitung' => self::ja($r['is_group_manager']), 'Seit' => $r['created_at']],
            (new Query())->select(['g.name', 'gu.is_group_manager', 'gu.created_at'])->from(['gu' => 'group_user'])
                ->innerJoin(['g' => 'group'], 'g.id = gu.group_id')->where(['gu.user_id' => $this->id])->all());
    }

    private function alleEinstellungen(): array
    {
        return self::q('contentcontainer_setting', ['contentcontainer_id' => $this->user->contentcontainer_id], ['module_id' => SORT_ASC, 'name' => SORT_ASC]);
    }

    private static function istZustimmung(array $r): bool
    {
        return $r['module_id'] === 'legal' || ($r['module_id'] === 'ki-assistent' && preg_match('/age-confirmed|einwilligung/', $r['name']));
    }

    private function zustimmungen(): array
    {
        $a = [];
        foreach (array_filter($this->alleEinstellungen(), [self::class, 'istZustimmung']) as $r) {
            $a[] = [
                'Zustimmung' => match ($r['name']) {
                    'acceptedPrivacy' => 'Datenschutzerklärung bestätigt', 'acceptedPrivacyTime' => 'Datenschutzerklärung bestätigt am',
                    'acceptedTerms' => 'Nutzungsbedingungen bestätigt', 'acceptedTermsTime' => 'Nutzungsbedingungen bestätigt am',
                    'age-confirmed' => 'KI-Assistent: Alter ab 18 bestätigt',
                    'ki-einwilligung' => 'KI-Assistent: Einwilligung (Anbieter und Zeitpunkt)',
                    default => $r['name'],
                },
                'Wert' => str_ends_with($r['name'], 'Time') ? self::zeit($r['value']) : ($r['value'] === '1' ? 'ja' : $r['value']),
            ];
        }
        return $a;
    }

    private function einstellungen(): array
    {
        $a = [];
        foreach ($this->alleEinstellungen() as $r) {
            if (!self::istZustimmung($r)) {
                $a[] = ['Modul' => $r['module_id'], 'Einstellung' => $r['name'],
                    'Wert' => preg_match(self::GEHEIM, $r['name']) ? 'gespeichert, aus Sicherheitsgründen nicht angezeigt' : $r['value']];
            }
        }
        return $a;
    }

    private function mitgliedschaften(): array
    {
        return array_map(fn($r) => ['Bereich' => $r['name'],
            'Stand' => match ((int)$r['status']) { 1 => 'eingeladen', 2 => 'angefragt', default => 'Mitglied' }, 'Rolle' => $r['group_id'],
            'Seit' => $r['created_at'], 'Zuletzt besucht' => self::zeit($r['last_visit']), 'Nachricht' => $r['request_message']],
            (new Query())->select(['s.name', 'm.*'])->from(['m' => 'space_membership'])->innerJoin(['s' => 'space'], 's.id = m.space_id')
                ->where(['m.user_id' => $this->id])->orderBy('s.name')->all());
    }

    private function inhalte(): array
    {
        $a = [];
        foreach (Content::find()->where(['created_by' => $this->id])->orderBy(['id' => SORT_DESC])->each(100) as $c) {
            $titel = $text = $ort = null;
            try {
                if ($rec = $c->getPolymorphicRelation()) {
                    $w = $rec->getAttributes();
                    $titel = $w['title'] ?? $w['question'] ?? null;
                    $text = $w['message'] ?? $w['description'] ?? $w['page_content'] ?? null;
                    $ort = $w['location'] ?? null;
                }
            } catch (\Throwable) {
                $text = 'Inhalt nicht lesbar';
            }
            $a[] = ['Art' => self::art($c->object_model), 'Titel' => $titel, 'Text' => $text, 'Ort' => $ort,
                'Bereich' => $c->container?->getDisplayName(), 'Erstellt am' => $c->created_at,
                'Geändert am' => $c->updated_at !== $c->created_at ? $c->updated_at : null,
                'Sichtbar für' => match (true) {
                    (int)$c->state === Content::STATE_DELETED => 'niemanden (gelöscht)',
                    (int)$c->state !== Content::STATE_PUBLISHED => 'nicht veröffentlicht',
                    (int)$c->visibility === Content::VISIBILITY_PUBLIC => 'alle',
                    (int)$c->visibility === Content::VISIBILITY_OWNER => 'dich', default => 'Mitglieder',
                }, 'Adresse' => self::link($c->id)];
        }
        return $a;
    }

    private function kommentare(): array
    {
        return self::bezug(self::q('comment', ['created_by' => $this->id], ['id' => SORT_DESC]), ['Dein Kommentar' => 'message', 'Erstellt am' => 'created_at']);
    }

    private function gefaelltMir(): array
    {
        return self::bezug(self::q('like', ['created_by' => $this->id], ['id' => SORT_DESC]), ['Erstellt am' => 'created_at']);
    }

    private function gemerkt(): array
    {
        return self::bezug(self::q('content_bookmark', ['user_id' => $this->id]));
    }

    private function folgt(): array
    {
        $a = [];
        foreach (self::q('user_follow', ['user_id' => $this->id], ['object_model' => SORT_ASC]) as $r) {
            $zeile = match ($r['object_model']) {
                User::class => ['Art' => 'Mitglied', 'Inhalt' => self::person($r['object_id']), 'Adresse' => null],
                Space::class => ['Art' => 'Bereich', 'Inhalt' => Space::findOne($r['object_id'])?->name, 'Adresse' => null],
                default => self::inhalt((new Query())->select('id')->from('content')
                    ->where(['object_model' => $r['object_model'], 'object_id' => $r['object_id']])->scalar() ?: 0),
            };
            $a[] = $zeile + ['Mit Benachrichtigung' => self::ja($r['send_notifications'])];
        }
        return $a;
    }

    private function teilnahmen(): array
    {
        if (!self::da('calendar_entry_participant')) {
            return [];
        }
        return self::bezug((new Query())->select(['p.participation_state', 'content_id' => 'c.id'])->from(['p' => 'calendar_entry_participant'])
            ->leftJoin(['c' => 'content'], 'c.object_id = p.calendar_entry_id AND c.object_model = :m', [':m' => 'humhub\modules\calendar\models\CalendarEntry'])
            ->where(['p.user_id' => $this->id])->all(),
            ['Antwort' => fn($r) => match ((int)$r['participation_state']) { 1 => 'abgesagt', 2 => 'vielleicht', 3 => 'zugesagt', 4 => 'eingeladen', default => 'keine Antwort' }]);
    }

    private function umfragen(): array
    {
        $a = [];
        if (self::da('poll_answer_user', 'poll_answer', 'poll')) {
            foreach ((new Query())->select(['p.question', 'w.answer', 'u.created_at'])->from(['u' => 'poll_answer_user'])
                         ->leftJoin(['w' => 'poll_answer'], 'w.id = u.poll_answer_id')->leftJoin(['p' => 'poll'], 'p.id = u.poll_id')
                         ->where(['u.created_by' => $this->id])->all() as $r) {
                $a[] = ['Art' => 'Umfrage', 'Frage' => $r['question'], 'Antwort' => $r['answer'], 'Erstellt am' => $r['created_at']];
            }
        }
        if (self::da('question_answer', 'question')) {
            foreach ((new Query())->select(['q.question', 'w.answer', 'w.created_at'])->from(['w' => 'question_answer'])
                         ->leftJoin(['q' => 'question'], 'q.id = w.question_id')->where(['w.created_by' => $this->id])->all() as $r) {
                $a[] = ['Art' => 'Antwort auf eine Frage', 'Frage' => $r['question'], 'Antwort' => $r['answer'], 'Erstellt am' => $r['created_at']];
            }
        }
        if (self::da('question_answer_vote', 'question_answer')) {
            foreach ((new Query())->select(['w.answer', 'v.type'])->from(['v' => 'question_answer_vote'])
                         ->leftJoin(['w' => 'question_answer'], 'w.id = v.answer_id')->where(['v.user_id' => $this->id])->all() as $r) {
                $a[] = ['Art' => 'Bewertung einer Antwort', 'Frage' => $r['answer'], 'Antwort' => $r['type'], 'Erstellt am' => null];
            }
        }
        if (self::da('task_user', 'task')) {
            foreach ((new Query())->select(['t.title', 'u.created_at'])->from(['u' => 'task_user'])
                         ->leftJoin(['t' => 'task'], 't.id = u.task_id')->where(['u.user_id' => $this->id])->all() as $r) {
                $a[] = ['Art' => 'Aufgabe', 'Frage' => $r['title'], 'Antwort' => null, 'Erstellt am' => $r['created_at']];
            }
        }
        return $a;
    }

    /** Unterhaltungen, an denen das Konto beteiligt ist (mit den Antworten der anderen, sie sind dort ohnehin lesbar), sonst nur eigene Nachrichten */
    private function nachrichten(): array
    {
        if (!self::da('message', 'message_entry', 'user_message')) {
            return [];
        }
        $meine = (new Query())->select('message_id')->from('user_message')->where(['user_id' => $this->id])->column();
        return array_map(fn($r) => ['Unterhaltung' => $r['title'], 'Von' => (int)$r['user_id'] === $this->id ? 'dir' : self::person($r['user_id']),
            'Text' => $r['content'], 'Gesendet am' => $r['created_at']],
            (new Query())->select(['m.title', 'e.user_id', 'e.content', 'e.created_at'])->from(['e' => 'message_entry'])
                ->leftJoin(['m' => 'message'], 'm.id = e.message_id')
                ->where(['or', ['e.message_id' => $meine], ['e.user_id' => $this->id], ['e.created_by' => $this->id]])
                ->orderBy(['e.message_id' => SORT_DESC, 'e.id' => SORT_ASC])->all());
    }

    private function dateien(): array
    {
        return array_map(fn($r) => ['Datei' => $r['file_name'], 'Größe in KB' => (int)ceil($r['size'] / 1024), 'Hochgeladen am' => $r['created_at'],
            'Im Archiv unter' => self::dateiZiel($r['id'], $r['file_name'])], self::q('file', ['created_by' => $this->id], ['id' => SORT_DESC]));
    }

    private function kontakte(): array
    {
        $a = [];
        foreach (self::q('contentcontainer_blocked_users', ['contentcontainer_id' => $this->user->contentcontainer_id]) as $r) {
            $a[] = ['Art' => 'von dir blockiert', 'Person' => self::person($r['user_id']), 'Seit' => null];
        }
        foreach (self::q('user_friendship', ['or', ['user_id' => $this->id], ['friend_user_id' => $this->id]]) as $r) {
            $a[] = ['Art' => 'Freundschaft', 'Person' => self::person((int)$r['user_id'] === $this->id ? $r['friend_user_id'] : $r['user_id']), 'Seit' => $r['created_at']];
        }
        $n = (int)(new Query())->from('user_follow')->where(['object_model' => User::class, 'object_id' => $this->id])->count();
        if ($n) {
            $a[] = ['Art' => 'folgen dir (Anzahl)', 'Person' => $n, 'Seit' => null];
        }
        return $a;
    }

    private function mangelKontakt(): array
    {
        return array_map(fn($r) => self::inhalt($r['content_id']) + ['Vorname' => $r['vorname'], 'Nachname' => $r['nachname'],
            'E-Mail-Adresse' => $r['email'], 'Telefon' => $r['telefon'], 'Sprache' => $r['sprache'], 'Infos per E-Mail' => self::ja($r['info_mail']),
            'Infos per WhatsApp' => self::ja($r['info_whatsapp']), 'WhatsApp-Kennung' => $r['wa_id'], 'E-Mail-Adresse bestätigt' => $r['mail_bestaetigt'],
            'Erstellt am' => $r['created_at']], self::q('maengel_kontakt', $this->kontoOderMail(), ['created_at' => SORT_DESC]));
    }

    /** Schriftwechsel des Bauhofs mit der meldenden Person (buerger = 1); der interne Verlauf mit den Mitarbeitern gehört nicht dazu */
    private function mangelNachrichten(): array
    {
        if (!self::da('bauhof_nachricht', 'maengel_kontakt')) {
            return [];
        }
        $meldungen = array_unique(array_merge(
            (new Query())->select('content_id')->from('maengel_kontakt')->where($this->kontoOderMail())->column(),
            (new Query())->select('s.content_id')->from(['s' => 'maengel_status'])->innerJoin(['c' => 'content'], 'c.id = s.content_id')
                ->where(['c.created_by' => $this->id])->column(),
        ));
        return self::bezug(self::q('bauhof_nachricht', ['content_id' => $meldungen, 'buerger' => 1], ['id' => SORT_ASC]),
            ['Richtung' => fn($r) => $r['richtung'] === \humhub\modules\maengelmelder\models\BauhofNachricht::AUS ? 'an dich' : 'von dir', 'Text' => 'text', 'Gesendet am' => 'created_at']);
    }

    private function mangelAuch(): array
    {
        return self::bezug(self::q('maengel_auch', ['user_id' => $this->id]), ['Erstellt am' => 'created_at']);
    }

    private function vereineBetriebe(): array
    {
        $a = [];
        foreach ([['verein', 'verein_id', 'Verein'], ['gewerbe', 'betrieb_id', 'Betrieb']] as [$t, $spalte, $wort]) {
            $haupt = $t === 'verein' ? 'verein' : 'gewerbe_betrieb';
            if (!self::da($haupt, "{$t}_verwalter", "{$t}_beitrag")) {
                continue;
            }
            foreach (['verwalter' => 'nachricht', 'beitrag' => 'text'] as $teil => $text) {
                foreach ((new Query())->select(['n' => 'h.name', 'x.*'])->from(['x' => "{$t}_$teil"])->leftJoin(['h' => $haupt], "h.id = x.$spalte")
                             ->where(['x.user_id' => $this->id])->all() as $r) {
                    $a[] = ['Art' => $wort . ($teil === 'verwalter' ? ': Verwaltung' : ': Beitrag'), 'Name' => $r['n'], 'Stand' => strtr($r['status'], ['ae' => 'ä', 'oe' => 'ö']),
                        'Text' => $r[$text], 'Begründung der Prüfung' => $r['begruendung'] ?? null, 'Erstellt am' => $r['created_at']];
                }
            }
        }
        return $a;
    }

    private function gutscheine(): array
    {
        if (!self::da('gewerbe_einloesung', 'gewerbe_gutschein', 'gewerbe_betrieb')) {
            return [];
        }
        return array_map(fn($r) => ['Gutschein' => $r['titel'], 'Betrieb' => $r['name'], 'Code' => $r['code'], 'Eingelöst am' => $r['created_at'],
            'Zurückgenommen am' => $r['storniert_am']],
            (new Query())->select(['g.titel', 'b.name', 'e.code', 'e.created_at', 'e.storniert_am'])->from(['e' => 'gewerbe_einloesung'])
                ->leftJoin(['g' => 'gewerbe_gutschein'], 'g.id = e.gutschein_id')->leftJoin(['b' => 'gewerbe_betrieb'], 'b.id = e.betrieb_id')
                ->where(['e.user_id' => $this->id])->all());
    }

    private function stimmen(): array
    {
        return self::bezug(self::q('vorschlag_stimme', ['user_id' => $this->id]),
            ['Stimme' => fn($r) => $r['wert'] > 0 ? 'dafür' : 'dagegen', 'Erstellt am' => 'created_at']);
    }

    private function nachbarn(): array
    {
        $a = array_map(fn($r) => ['Art' => $r['art'], 'Kategorie' => $r['kategorie'], 'Text' => $r['text'], 'Wann' => trim($r['wann'] . ' ' . $r['datum']),
            'Ortsteil' => $r['ortsteil'], 'Für andere' => self::ja($r['fuer_andere']), 'Stand' => $r['status'], 'Erstellt am' => $r['created_at']],
            self::q('nh_eintrag', ['created_by' => $this->id]));
        foreach (self::q('nh_meldung', ['user_id' => $this->id]) as $r) {
            $a[] = ['Art' => 'von dir gemeldet', 'Kategorie' => null, 'Text' => $r['grund'], 'Wann' => null, 'Ortsteil' => null, 'Für andere' => null,
                'Stand' => null, 'Erstellt am' => $r['created_at']];
        }
        return $a;
    }

    private function rathausChat(): array
    {
        $a = [];
        if (self::da('rc_nachricht')) {
            foreach (self::q('rc_gespraech', $this->kontoOderMail(), ['id' => SORT_DESC]) as $g) {
                foreach (self::q('rc_nachricht', ['and', ['gespraech_id' => $g['id']], ['in', 'von', ['buerger', 'team', 'ki']]], ['id' => SORT_ASC]) ?: [[]] as $n) {
                    $a[] = ['Stelle' => $g['stelle'], 'Name' => $g['name'], 'E-Mail-Adresse' => $g['email'],
                        'Von' => ['buerger' => 'dir', 'team' => 'Rathaus', 'ki' => 'KI-Assistent'][$n['von'] ?? ''] ?? null,
                        'Text' => $n['text'] ?? null, 'Gesendet am' => $n['created_at'] ?? $g['created_at']];
                }
            }
        }
        return $a;
    }

    /** Mitgliedsdaten beim Trägerverein (Modul vereinsverwaltung) – derselbe Verantwortliche wie die Plattform, daher Teil der Auskunft */
    private function traegerverein(): array
    {
        $a = [];
        $ids = [];
        $mail = $this->mail === '' ? '0=1' : ['LOWER([[email]])' => $this->mail];
        foreach (self::q('vv_mitglied', $mail) as $m) {
            $ids[] = $m['id'];
            foreach (self::gefuellt($m) as $k => $v) {
                if (!in_array($k, ['id', 'space_id', 'created_by', 'updated_by'], true)) {
                    $a[] = ['Art' => 'Mitglied', 'Angabe' => self::VV_FELDER[$k] ?? ucfirst(str_replace('_', ' ', $k)), 'Wert' => $v];
                }
            }
        }
        foreach (self::q('vv_rolle', ['user_id' => $this->id]) as $r) {
            $a[] = ['Art' => 'Amt', 'Angabe' => $r['rolle'], 'Wert' => $r['created_at']];
        }
        foreach (self::q('vv_forderung', ['mitglied_id' => $ids]) as $r) {
            $a[] = ['Art' => 'Mitgliedsbeitrag', 'Angabe' => $r['jahr'], 'Wert' => $r['betrag'] . ' €, ' . $r['status'] . ($r['notiz'] ? ', ' . $r['notiz'] : '')];
        }
        foreach (self::q('vv_buchung', ['mitglied_id' => $ids]) as $r) {
            $a[] = ['Art' => 'Buchung', 'Angabe' => $r['datum'], 'Wert' => $r['betrag'] . ' €, ' . $r['text']];
        }
        foreach (self::q('vv_anmeldung', $mail) as $r) {
            $a[] = ['Art' => 'Anmeldung zu einer Sitzung', 'Angabe' => $r['created_at'],
                'Wert' => trim($r['vorname'] . ' ' . $r['nachname']) . ($r['begleitung'] ? ' + ' . $r['begleitung'] : '')];
        }
        foreach (self::q('vv_versand', ['or', ['user_id' => $this->id], ['mitglied_id' => $ids], $mail]) as $r) {
            $a[] = ['Art' => 'E-Mail an dich', 'Angabe' => $r['gesendet_am'], 'Wert' => $r['betreff']];
        }
        return $a;
    }

    /** Kurse: Verantwortlicher ist der Verein (Art. 28 DSGVO, AVV § 8) – nur sagen, dass es Anmeldungen gibt und wer Auskunft gibt */
    private function kurse(): array
    {
        if (!self::da('kurs_anmeldung', 'kurs', 'verein')) {
            return [];
        }
        $z = (new Query())->select(['v.name', 'v.email', 'n' => 'COUNT(*)'])->from(['a' => 'kurs_anmeldung'])
            ->innerJoin(['k' => 'kurs'], 'k.id = a.kurs_id')->innerJoin(['v' => 'verein'], 'v.id = k.verein_id')
            ->where(['a.anonymisiert_am' => null])
            ->andWhere($this->mail === '' ? ['a.user_id' => $this->id] : ['or', ['a.user_id' => $this->id], ['LOWER([[a.email]])' => $this->mail]])
            ->groupBy(['v.id', 'v.name', 'v.email'])->all();
        return ['hinweis' => 'Für Kursanmeldungen ist der Verein verantwortlich, wir speichern sie nur in seinem Auftrag. Auskunft über den Inhalt gibt dir deshalb der Verein.',
            'zeilen' => array_map(fn($r) => ['Verein' => $r['name'], 'Anmeldungen' => (int)$r['n'], 'Kontakt' => $r['email']], $z)];
    }

    private function einladungen(): array
    {
        $wo = ['or', ['user_originator_id' => $this->id]];
        if ($this->mail !== '') {
            $wo[] = ['LOWER([[email]])' => $this->mail];
        }
        return array_map(fn($r) => ['Art' => (int)$r['user_originator_id'] === $this->id ? 'von dir eingeladen' : 'Einladung an dich', 'E-Mail-Adresse' => $r['email'],
            'Name' => trim($r['firstname'] . ' ' . $r['lastname']), 'Sprache' => $r['language'], 'Erstellt am' => $r['created_at']], self::q('user_invite', $wo));
    }

    private function gemeldet(): array
    {
        return self::bezug(self::q('report_content', ['created_by' => $this->id]), ['Grund' => 'reason', 'Erstellt am' => 'created_at']);
    }

    private function benachrichtigungen(): array
    {
        $arten = [];
        return array_map(function ($r) use (&$arten) {
            $arten[$r['class']] ??= (function () use ($r) {
                try {
                    $titel = is_subclass_of($r['class'], \humhub\modules\notification\components\BaseNotification::class)
                        ? (new $r['class']())->getCategory()?->getTitle() : null;
                } catch (\Throwable) {
                    $titel = null;
                }
                return $titel ?: trim(preg_replace('/(?<=\p{Ll})(?=\p{Lu})/u', ' ', self::art($r['class'])));
            })();
            return ['Art' => $arten[$r['class']], 'Ausgelöst von' => self::person($r['originator_user_id']), 'Erstellt am' => $r['created_at'],
                'Gelesen' => self::ja($r['seen']), 'Per E-Mail' => self::ja($r['emailed'])];
        }, self::q('notification', ['user_id' => $this->id], ['id' => SORT_DESC]));
    }

    private function geraete(): array
    {
        $a = array_map(fn($r) => ['Art' => 'Gerät mit Push-Nachrichten', 'Kennung' => '…' . substr((string)$r['token'], -6), 'Seit' => self::alsZeit($r['created_at']),
            'Gültig bis' => null], self::q('fcmpush_user', ['user_id' => $this->id]));
        foreach (self::q('user_http_session', ['user_id' => $this->id], ['expire' => SORT_DESC]) as $r) {
            $a[] = ['Art' => 'Anmeldung (Sitzung)', 'Kennung' => null, 'Seit' => null, 'Gültig bis' => self::zeit($r['expire'])];
        }
        foreach (self::q('external_calendar_export', ['user_id' => $this->id]) as $r) {
            $a[] = ['Art' => 'Kalender-Abo', 'Kennung' => $r['name'], 'Seit' => null, 'Gültig bis' => null];
        }
        return $a;
    }

    private static function alsZeit($wert): ?string
    {
        return is_numeric($wert) ? self::zeit($wert) : $wert;
    }

    private function aktiveTage(): array
    {
        return array_map(fn($r) => ['Tag' => $r['tag']], self::q('statistik_konto_tag', ['user_id' => $this->id], ['tag' => SORT_DESC]));
    }

    /** Protokollzeilen der Anwendung: Präfix „[IP][Kontonummer][Sitzung]“. Der Meldungstext ist technisch und kann Interna enthalten → nur Zeit, IP, Bereich */
    private function protokoll(): array
    {
        return array_map(fn($r) => ['Zeitpunkt' => self::zeit($r['log_time']), 'IP-Adresse' => preg_match('/^\[([^\]]*)\]/', $r['prefix'], $m) ? $m[1] : null,
            'Technischer Bereich' => $r['category']],
            self::q('log', ['like', 'prefix', '[%][' . $this->id . '][%', false], ['log_time' => SORT_DESC]));
    }

    /** Alle Spalten der Datenbank, die auf ein Konto verweisen: ['tabelle.spalte', …] */
    public static function kontoSpalten(): array
    {
        return Yii::$app->db->createCommand("SELECT CONCAT(c.table_name, '.', c.column_name) FROM information_schema.columns c"
            . " INNER JOIN information_schema.tables t ON t.table_schema = c.table_schema AND t.table_name = c.table_name AND t.table_type = 'BASE TABLE'"
            . " WHERE c.table_schema = DATABASE() AND ((c.column_name REGEXP '(user_id|_by|_von|originator_id|mitarbeiter_id)$' AND c.data_type IN ('int', 'bigint', 'varchar'))"
            . " OR EXISTS (SELECT 1 FROM information_schema.key_column_usage k WHERE k.table_schema = c.table_schema AND k.table_name = c.table_name"
            . " AND k.column_name = c.column_name AND k.referenced_table_name = 'user')) ORDER BY 1")->queryColumn();
    }

    /** Auffangnetz: Einträge, bei denen das Konto als bearbeitend o. ä. vermerkt ist (nur Anzahl je Tabelle, der Inhalt gehört meist anderen) */
    private function vermerke(): array
    {
        $a = [];
        foreach (array_diff(self::kontoSpalten(), self::ABGEDECKT, self::AUSGENOMMEN) as $ts) {
            [$t, $s] = explode('.', $ts);
            $n = (int)(new Query())->from($t)->where([$s => (string)$this->id])->count();
            if ($n) {
                $a[] = ['Datenbanktabelle' => $t, 'Feld' => $s, 'Anzahl' => $n];
            }
        }
        return ['hinweis' => 'Hier ist die Nummer deines Kontos technisch vermerkt, zum Beispiel weil du etwas erstellt, geändert oder freigegeben hast.', 'zeilen' => $a];
    }

    // ---- Dateien und Archiv ----

    /** Eigenes Profil- und Titelbild: Name => Bild */
    private function bilder(): array
    {
        return array_filter(['profilbild' => $this->user->getImage(), 'titelbild' => $this->user->getBannerImage()], fn($b) => $b->exists());
    }

    private static function dateiZiel($id, ?string $name): string
    {
        return 'dateien/' . $id . '-' . (trim(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', (string)$name), '. ') ?: 'datei');
    }

    /**
     * Archiv: auskunft.html (lesbar), daten.json (maschinenlesbar, Art. 20 DSGVO), dateien/. Der Aufrufer löscht die Datei.
     * @return string Pfad der ZIP-Datei
     */
    public function archiv(string $html): string
    {
        $pfad = tempnam(sys_get_temp_dir(), 'auskunft');
        $kopien = [];
        try {
            $zip = new \ZipArchive();
            if ($zip->open($pfad, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Archiv nicht angelegt');
            }
            $zip->addFromString('auskunft.html', $html);
            $zip->addFromString('daten.json', json_encode(['plattform' => Yii::$app->name, 'erstellt' => date('c'), 'konto' => $this->id, 'bereiche' => $this->bereiche()],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            foreach ($this->bilder() as $name => $b) {
                $zip->addFromString("dateien/$name.jpg", $b->fs->read($b->file));
            }
            $summe = 0;
            $fehlt = [];
            foreach (File::find()->where(['created_by' => $this->id])->orderBy(['id' => SORT_DESC])->each(100) as $file) {
                $ziel = self::dateiZiel($file->id, $file->file_name);
                if (($summe += (int)$file->size) > self::MAX_DATEIEN) {
                    $fehlt[] = "$ziel (Archiv zu groß)";
                    continue;
                }
                try {
                    $quelle = $file->store->getContentStream();
                    if (!is_resource($quelle)) {
                        throw new \RuntimeException('nicht lesbar');
                    }
                    $kopien[] = $tmp = tempnam(sys_get_temp_dir(), 'auskunft');
                    file_put_contents($tmp, $quelle);
                    fclose($quelle);
                    $zip->addFile($tmp, $ziel);
                    $zip->setCompressionName($ziel, \ZipArchive::CM_STORE); // Fotos sind schon komprimiert
                } catch (\Throwable $e) {
                    $fehlt[] = "$ziel (nicht mehr vorhanden)";
                }
            }
            if ($fehlt) {
                $zip->addFromString('dateien/FEHLT.txt', implode("\n", $fehlt) . "\n");
            }
            if (!$zip->close()) {
                throw new \RuntimeException('Archiv nicht geschrieben');
            }
            return $pfad;
        } catch (\Throwable $e) {
            @unlink($pfad);
            throw $e;
        } finally {
            array_map('unlink', $kopien);
        }
    }
}
