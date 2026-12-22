<?php

namespace humhub\modules\stadtrat\components;

use humhub\helpers\Html;
use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\content\services\ContentStateService;
use humhub\modules\content\widgets\StateBadge;
use humhub\modules\space\models\Space;
use humhub\modules\stadtrat\models\Freigabe as Zeile;
use humhub\modules\stadtrat\notifications\FreigabeAngefragt;
use humhub\modules\stadtrat\notifications\FreigabeEntschieden;
use humhub\modules\stadtrat\permissions\FreigabeErteilen;
use humhub\modules\stream\models\ContentContainerStreamQuery;
use humhub\modules\user\models\User;
use humhub\widgets\bootstrap\Badge;
use Yii;

/**
 * Vier-Augen-Freigabe für Beiträge in geschützten Spaces (Module::$freigabeSpaces, Standard „Rathaus Uffenheim“).
 *
 * Wer im Space nicht freigeben darf (Recht FreigabeErteilen, Standard: Space-Admins; System-Admins immer),
 * veröffentlicht nicht direkt: Neue Beiträge, veröffentlichte Entwürfe, geplante Beiträge und Änderungen an
 * veröffentlichten Beiträgen gehen in den Zustand STATE_FREIGABE. Solche Inhalte sind privat (HumHub prüft bei Gästen
 * den Zustand nicht, siehe Content::checkGuestAccess), erscheinen nur für Verfasser und Freigebende im Space-Stream
 * und lösen keine Benachrichtigungen aus. Die gewünschte Sichtbarkeit und ein geplanter Termin stehen in
 * stadtrat_freigabe und werden erst bei der Freigabe gesetzt; erst dann laufen HumHubs Benachrichtigungen und Push.
 * Zurückgegebene Beiträge werden Entwürfe des Verfassers (mit Hinweis), erneutes Veröffentlichen reicht sie wieder ein.
 *
 * Nicht betroffen: Konsole und Cron (Importe, geplante Veröffentlichung), Gäste.
 * Strenger Modus (Einstellung freigabe_strikt=1): auch Freigebende brauchen eine zweite Person.
 * Niemand gibt eigene Beiträge frei.
 */
class Freigabe
{
    /** Eigener Content-Zustand „wartet auf Freigabe“ (HumHub: 1, 10, 20, 100) */
    public const STATE_FREIGABE = 40;

    /** Während einer Entscheidung: eigene Zustandswechsel nicht abfangen */
    private static bool $durchlassen = false;

    /** Nur für den Selbsttest auf der Konsole (vieraugen-test): handelnde Person */
    public static ?User $testNutzer = null;

    /** Nur für den Selbsttest: keine Benachrichtigungen */
    public static bool $stumm = false;

    /** content_id => true: veröffentlichter Inhalt wurde gerade von jemandem ohne Freigaberecht bearbeitet */
    private static array $bearbeitet = [];

    /** spl_object_id(Content) => Daten für stadtrat_freigabe nach dem Speichern */
    private static array $vormerken = [];

    private static function modul()
    {
        return Yii::$app->getModule('stadtrat');
    }

    public static function aktiv(): bool
    {
        return (string)self::modul()->settings->get('freigabe_aktiv', '1') === '1';
    }

    public static function strikt(): bool
    {
        return (string)self::modul()->settings->get('freigabe_strikt', '0') === '1';
    }

    /** Geschützter Space des Inhalts oder null */
    public static function space($container): ?Space
    {
        return $container instanceof Space && in_array($container->url, self::modul()->freigabeSpaces, true) ? $container : null;
    }

    /** Wer handelt: nur angemeldete Personen in Web-Anfragen (Konsole/Cron/Gäste: null) */
    private static function handelnder(): ?User
    {
        if (self::$testNutzer !== null) {
            return self::$testNutzer;
        }
        if (!(Yii::$app->request instanceof \yii\web\Request) || Yii::$app->user->isGuest) {
            return null;
        }
        return Yii::$app->user->getIdentity();
    }

    public static function kannFreigeben(?User $user, Space $space): bool
    {
        if ($user === null) {
            return false;
        }
        return $user->isSystemAdmin() || $space->getPermissionManager($user)->can(new FreigabeErteilen());
    }

    public static function brauchtFreigabe(User $user, Space $space): bool
    {
        return self::strikt() || !self::kannFreigeben($user, $space);
    }

    /** Darf $user diese Einreichung entscheiden? (nicht die eigene) */
    public static function darfEntscheiden(?User $user, Zeile $z): bool
    {
        $c = $z->content;
        $space = $c ? self::space($c->container) : null;
        return $space !== null && $user !== null && self::kannFreigeben($user, $space)
            && $user->id !== (int)$z->eingereicht_by && $user->id !== (int)$c->created_by;
    }

    // ---------------------------------------------------------------- Ereignisse

    /** ContentStateService::EVENT_INIT: eigenen Zustand zulassen */
    public static function onStateInit($event)
    {
        $event->sender->allowState(self::STATE_FREIGABE);
    }

    /** ContentActiveRecord::EVENT_BEFORE_UPDATE: Bearbeitung eines veröffentlichten Beitrags merken */
    public static function onRecordBeforeUpdate($event)
    {
        try {
            $r = $event->sender;
            if (self::$durchlassen || !$r instanceof ContentActiveRecord || !self::aktiv()) {
                return;
            }
            $c = $r->content;
            if ((int)$c->state !== Content::STATE_PUBLISHED || ($space = self::space($c->container)) === null || ($user = self::handelnder()) === null) {
                return;
            }
            $geaendert = array_diff(array_keys($r->getDirtyAttributes()), ['updated_at', 'updated_by', 'created_at', 'created_by']);
            // Aktionen von Lesenden (z. B. Abstimmen) sind keine Bearbeitung – nur wer bearbeiten darf, zählt
            if ($geaendert && $c->canEdit($user) && self::brauchtFreigabe($user, $space)) {
                self::$bearbeitet[$c->id] = true;
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    /** Content::EVENT_BEFORE_INSERT / EVENT_BEFORE_UPDATE: Veröffentlichung abfangen */
    public static function onContentBeforeSave($event)
    {
        try {
            $c = $event->sender;
            if (self::$durchlassen || !$c instanceof Content || !self::aktiv()) {
                return;
            }
            if (($space = self::space($c->container)) === null || ($user = self::handelnder()) === null) {
                return;
            }
            $neu = $c->isNewRecord;
            $state = (int)$c->state;
            $zeile = $neu ? null : Zeile::findOne($c->id);

            // Wartet oder zurückgegeben: Sichtbarkeit nur vormerken, Inhalt bleibt privat
            if (!$neu && $zeile !== null && $zeile->status !== Zeile::FREIGEGEBEN
                && in_array($state, [self::STATE_FREIGABE, Content::STATE_DRAFT], true)
                && $c->isAttributeChanged('visibility', false)) {
                $zeile->updateAttributes(['sichtbarkeit' => (int)$c->visibility]);
                $c->visibility = Content::VISIBILITY_PRIVATE;
            }

            $veroeffentlichen = in_array($state, [Content::STATE_PUBLISHED, Content::STATE_SCHEDULED], true)
                && ($neu || $c->isAttributeChanged('state', false));
            // Aus „nur Mitglieder“ wird „öffentlich“: auch das ist eine Veröffentlichung
            $oeffentlich = !$neu && $state === Content::STATE_PUBLISHED && (int)$c->visibility === Content::VISIBILITY_PUBLIC
                && $c->isAttributeChanged('visibility', false);
            $bearbeitet = !$neu && $state === Content::STATE_PUBLISHED && (!empty(self::$bearbeitet[$c->id]) || $oeffentlich);
            unset(self::$bearbeitet[$c->id]);
            if (!$veroeffentlichen && !$bearbeitet) {
                return;
            }
            if (!self::brauchtFreigabe($user, $space)) {
                return;
            }
            $alt = $neu ? null : (int)$c->getOldAttribute('state');
            self::$vormerken[spl_object_id($c)] = [
                'art' => (!$neu && ($c->was_published || $alt === Content::STATE_PUBLISHED)) ? 'aenderung' : 'neu',
                'sichtbarkeit' => ($zeile !== null && $zeile->status !== Zeile::FREIGEGEBEN && (int)$c->visibility === Content::VISIBILITY_PRIVATE)
                    ? (int)$zeile->sichtbarkeit : (int)$c->visibility,
                'geplant_at' => $state === Content::STATE_SCHEDULED ? $c->scheduled_at : null,
                'eingereicht_by' => $user->id,
            ];
            $c->state = self::STATE_FREIGABE;
            $c->visibility = Content::VISIBILITY_PRIVATE;
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    /**
     * MoveContentForm nach der Prüfung: Verschieben speichert ohne die Ereignisse oben, ein fertiger Beitrag käme so
     * ohne Freigabe in den Rathaus-Space. Wer Freigabe braucht, muss den Beitrag dort neu anlegen.
     */
    public static function onVerschieben($event)
    {
        $form = $event->sender;
        if (!self::aktiv() || ($user = self::handelnder()) === null) {
            return;
        }
        $ziel = $form->getTargetContainer();
        $space = $ziel ? self::space($ziel) : null;
        if ($space !== null && self::brauchtFreigabe($user, $space)) {
            $form->addError('target', 'Beiträge für „' . $space->name . '“ brauchen eine Freigabe. Bitte lege den Beitrag dort neu an.');
        }
    }

    /** Content::EVENT_AFTER_INSERT / EVENT_AFTER_UPDATE: Einreichung speichern, Freigebende benachrichtigen */
    public static function onContentAfterSave($event)
    {
        $c = $event->sender;
        $key = spl_object_id($c);
        if (!isset(self::$vormerken[$key])) {
            return;
        }
        $v = self::$vormerken[$key];
        unset(self::$vormerken[$key]);
        try {
            $z = Zeile::findOne($c->id) ?? new Zeile(['content_id' => $c->id]);
            $z->setAttributes($v, false);
            $z->status = Zeile::OFFEN;
            $z->eingereicht_at = date('Y-m-d H:i:s');
            $z->geprueft_by = null;
            $z->geprueft_at = null;
            $z->save(false);
            self::benachrichtigeFreigebende($z, $c);
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    /** StreamQuery::EVENT_AFTER_FILTER: wartende Beiträge im Space-Stream für Verfasser und Freigebende */
    public static function onStreamAfterFilter($event)
    {
        try {
            $q = $event->sender;
            if (!$q instanceof ContentContainerStreamQuery || ($space = self::space($q->container)) === null || Yii::$app->user->isGuest) {
                return;
            }
            $user = Yii::$app->user->getIdentity();
            $q->stateFilterCondition[] = self::kannFreigeben($user, $space)
                ? ['content.state' => self::STATE_FREIGABE]
                : ['AND', ['content.state' => self::STATE_FREIGABE], ['content.created_by' => $user->id]];
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    /** StateBadge nach run(): Plakette „Wartet auf Freigabe“ mit Link zur Freigabe-Seite */
    public static function onStateBadge($event)
    {
        try {
            $w = $event->sender;
            if (!$w instanceof StateBadge || $w->getState() !== self::STATE_FREIGABE || ($space = self::space($w->model->content->container)) === null) {
                return;
            }
            $badge = Badge::instance('Wartet auf Freigabe', 'warning')->cssClass('badge-state-freigabe');
            $event->result = Html::a((string)$badge, $space->createUrl('/stadtrat/freigabe/index'), ['title' => 'Vier-Augen-Prinzip: erscheint erst nach Freigabe durch eine zweite Person']);
        } catch (\Throwable $e) {
            Yii::error($e, 'stadtrat');
        }
    }

    // ---------------------------------------------------------------- Entscheidungen

    /** Veröffentlichen; Rückgabe: Fehlertext oder null */
    public static function freigeben(Zeile $z, User $pruefer): ?string
    {
        $c = $z->content;
        if ($c === null || $z->status !== Zeile::OFFEN || (int)$c->state !== self::STATE_FREIGABE) {
            return 'Dieser Beitrag wartet nicht (mehr) auf Freigabe.';
        }
        if (!self::darfEntscheiden($pruefer, $z)) {
            return 'Eigene Beiträge gibt eine zweite Person frei.';
        }
        self::$durchlassen = true;
        try {
            $c->visibility = (int)$z->sichtbarkeit;
            if ($z->geplant_at && strtotime($z->geplant_at . ' UTC') > time()) {
                $c->state = Content::STATE_SCHEDULED;
                $c->scheduled_at = $z->geplant_at;
            } else {
                $c->state = Content::STATE_PUBLISHED;
            }
            if (!$c->save()) {
                return 'Speichern fehlgeschlagen: ' . implode(' ', $c->getErrorSummary(true));
            }
        } finally {
            self::$durchlassen = false;
        }
        $z->updateAttributes(['status' => Zeile::FREIGEGEBEN, 'geprueft_by' => $pruefer->id, 'geprueft_at' => date('Y-m-d H:i:s')]);
        self::benachrichtigeVerfasser($z, $pruefer);
        return null;
    }

    /** Als Entwurf an den Verfasser zurück; Rückgabe: Fehlertext oder null */
    public static function zurueckgeben(Zeile $z, User $pruefer, string $hinweis): ?string
    {
        $c = $z->content;
        if ($c === null || $z->status !== Zeile::OFFEN || (int)$c->state !== self::STATE_FREIGABE) {
            return 'Dieser Beitrag wartet nicht (mehr) auf Freigabe.';
        }
        if (!self::darfEntscheiden($pruefer, $z)) {
            return 'Eigene Beiträge gibt eine zweite Person frei.';
        }
        $hinweis = trim(mb_substr($hinweis, 0, 2000));
        if ($hinweis === '') {
            return 'Bitte kurz schreiben, was geändert werden soll.';
        }
        self::$durchlassen = true;
        try {
            $c->state = Content::STATE_DRAFT; // bleibt privat, gewünschte Sichtbarkeit steht in der Zeile
            if (!$c->save()) {
                return 'Speichern fehlgeschlagen: ' . implode(' ', $c->getErrorSummary(true));
            }
        } finally {
            self::$durchlassen = false;
        }
        $z->updateAttributes(['status' => Zeile::ZURUECK, 'geprueft_by' => $pruefer->id, 'geprueft_at' => date('Y-m-d H:i:s'), 'hinweis' => $hinweis]);
        self::benachrichtigeVerfasser($z, $pruefer);
        return null;
    }

    /** Wartende Einreichungen eines Space (nur noch tatsächlich wartende Inhalte) */
    public static function offene(Space $space)
    {
        return Zeile::find()->alias('f')->innerJoinWith('content c')
            ->where(['f.status' => Zeile::OFFEN, 'c.state' => self::STATE_FREIGABE, 'c.contentcontainer_id' => $space->contentcontainer_id])
            ->orderBy(['f.eingereicht_at' => SORT_ASC]);
    }

    /** Alle Freigebenden des Space (Mitglieder mit Recht + System-Admins) */
    public static function freigebende(Space $space): array
    {
        $ids = [];
        $kandidaten = User::find()->active()->andWhere(['or',
            ['user.id' => $space->getMemberships()->select('user_id')],
            ['user.id' => (new \yii\db\Query())->select('user_id')->from('group_user')->innerJoin('group', 'group.id = group_user.group_id')->where(['group.is_admin_group' => 1])],
        ])->all();
        foreach ($kandidaten as $u) {
            if (self::kannFreigeben($u, $space)) {
                $ids[] = $u->id;
            }
        }
        return $ids;
    }

    private static function benachrichtigeFreigebende(Zeile $z, Content $c): void
    {
        $space = self::space($c->container);
        $record = $c->getModel();
        if (self::$stumm || $space === null || $record === null) {
            return;
        }
        $ids = array_diff(self::freigebende($space), [(int)$z->eingereicht_by, (int)$c->created_by]);
        if ($ids) {
            FreigabeAngefragt::instance()->from(User::findOne($z->eingereicht_by))->about($record)
                ->sendBulk(User::find()->where(['user.id' => array_values($ids)]));
        }
    }

    private static function benachrichtigeVerfasser(Zeile $z, User $pruefer): void
    {
        $record = $z->content?->getModel();
        $an = User::findOne($z->eingereicht_by);
        if (!self::$stumm && $record !== null && $an !== null && $an->id !== $pruefer->id) {
            FreigabeEntschieden::instance()->from($pruefer)->about($record)->send($an);
        }
    }
}
