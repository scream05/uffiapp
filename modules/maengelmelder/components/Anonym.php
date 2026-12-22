<?php

namespace humhub\modules\maengelmelder\components;

use humhub\modules\content\models\Content;
use humhub\modules\maengelmelder\permissions\ManageStatus;
use humhub\modules\user\components\PermissionManager;
use humhub\modules\user\models\User;
use Yii;

/**
 * Datenschutz (seit 10.12.2026): Wer eine Mängelmeldung geschrieben hat, sehen nur System-Admins und der Bauhof
 * (globales Recht „Mängelstatus bearbeiten“, wie MaengelStatus::canManage). Alle anderen sehen statt Name und
 * Profilbild „Bürgermeldung“ mit dem Mängelmelder-Symbol, bei eigenen Meldungen „Deine Meldung“.
 *
 * Stellen, an denen sonst der Name auftauchen würde:
 *  - Beitragskopf im Stream/Einzelbeitrag/Suchseite: designwahl/views/content/stream/wallStreamEntryHeader.php
 *  - Profil-Stream einer Person und Streams mit Autor-Filter: onStreamAfterFilter blendet fremde Meldungen aus
 *  - Suche: Treffer-Zeile (SuchTreffer) und Autor-Filter (SuchTreiber) per DI, siehe Events::onBeforeRequest
 *  - Benachrichtigung „… hat … erstellt“: onBenachrichtigung setzt das Sammelkonto „Bürgermeldung“ als Absender im
 *    Datensatz (Glocke), notifications/InhaltErstellt im Objekt (Mail, Push, Live-Hinweis)
 */
class Anonym
{
    /** contentcontainer_id der Spaces mit aktivem Mängelmelder */
    private static ?array $container = null;

    /** Ergebnis von namenSichtbar() je Konto-ID */
    private static array $sichtbar = [];

    public static function containerIds(): array
    {
        if (self::$container === null) {
            self::$container = array_map('intval', (new \yii\db\Query())->select('contentcontainer_id')
                ->from('contentcontainer_module')->where(['module_id' => 'maengelmelder', 'module_state' => 1])->column());
        }
        return self::$container;
    }

    public static function istMeldung(?Content $content): bool
    {
        return $content !== null && in_array((int)$content->contentcontainer_id, self::containerIds(), true);
    }

    /** Darf dieses Konto (Standard: wer gerade angemeldet ist) die Namen der Meldenden sehen? */
    public static function namenSichtbar(?User $user = null): bool
    {
        if ($user === null) {
            if (Yii::$app->user->isGuest) {
                return false;
            }
            $user = Yii::$app->user->getIdentity();
        }
        return self::$sichtbar[$user->id] ??= $user->isSystemAdmin()
            || (new PermissionManager(['subject' => $user]))->can(ManageStatus::class);
    }

    /** Muss der Name bei diesem Inhalt für den aktuellen Betrachter verborgen werden? */
    public static function verbergen(?Content $content): bool
    {
        return self::istMeldung($content) && !self::namenSichtbar();
    }

    public static function eigene(Content $content): bool
    {
        return !Yii::$app->user->isGuest && (int)$content->created_by === (int)Yii::$app->user->id;
    }

    /** Anzeigename statt des Namens der meldenden Person */
    public static function titel(Content $content): string
    {
        return self::eigene($content)
            ? Yii::t('MaengelmelderModule.base', 'Deine Meldung')
            : Yii::t('MaengelmelderModule.base', 'Bürgermeldung');
    }

    /**
     * Streams, die nach Person filtern, verrieten sonst, wer gemeldet hat: Profil-Stream einer Person (auch „alle
     * Beiträge“) und jeder Stream mit Autor-Filter (StreamQuery[originators], z. B. im Mängelmelder selbst).
     * Dort Meldungen nur, wenn man sie selbst geschrieben hat oder Namen sehen darf.
     */
    public static function onStreamAfterFilter($event)
    {
        try {
            $q = $event->sender;
            if (self::namenSichtbar() || !self::containerIds() || !($q instanceof \humhub\modules\user\stream\ProfileStreamQuery || self::autorFilter($q))) {
                return;
            }
            $bedingung = ['NOT IN', 'content.contentcontainer_id', self::containerIds()];
            $q->query()->andWhere(Yii::$app->user->isGuest ? $bedingung
                : ['OR', $bedingung, ['content.created_by' => Yii::$app->user->id]]);
        } catch (\Throwable $e) {
            Yii::error($e, 'maengelmelder');
        }
    }

    private static function autorFilter($q): bool
    {
        foreach ($q->filterHandlers ?? [] as $f) {
            if ($f instanceof \humhub\modules\stream\models\filters\OriginatorStreamFilter && !empty($f->originators)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Neue Benachrichtigung „… hat eine Meldung erstellt“ an jemanden ohne Namensrecht: Absender ist das
     * Sammelkonto (Anzeigename „Bürgermeldung“) statt der meldenden Person. Mail und Push: notifications/InhaltErstellt.
     */
    public static function onBenachrichtigung($event)
    {
        try {
            /** @var \humhub\modules\notification\models\Notification $n */
            $n = $event->sender;
            if ($n->class === \humhub\modules\maengelmelder\notifications\InhaltErstellt::class) {
                $n->class = \humhub\modules\content\notifications\ContentCreated::class; // unabhängig von diesem Modul speichern
            }
            if ($n->class !== \humhub\modules\content\notifications\ContentCreated::class || !$n->originator_user_id
                || !in_array((int)$n->space_id, self::spaceIds(), true)) {
                return;
            }
            $empfaenger = User::findOne(['id' => $n->user_id]);
            if ($empfaenger === null || self::namenSichtbar($empfaenger)) {
                return;
            }
            $sammel = Yii::$app->getModule('maengelmelder')->getGastKonto();
            $n->originator_user_id = $sammel?->id;
            if ($sammel === null) {
                $event->isValid = false; // lieber keine Benachrichtigung als eine mit Namen
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'maengelmelder');
            $event->isValid = false;
        }
    }

    private static function spaceIds(): array
    {
        return array_map('intval', (new \yii\db\Query())->select('pk')->from('contentcontainer')
            ->where(['id' => self::containerIds(), 'class' => \humhub\modules\space\models\Space::class])->column());
    }
}
