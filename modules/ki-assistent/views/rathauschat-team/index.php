<?php
/**
 * Rathaus-Chat für Mitarbeitende (Space „Rathaus-Chat“ → „Anfragen“). Logik in resources/rathauschat-team.js.
 * @var \humhub\modules\space\models\Space $space
 * @var string $status da | pause
 * @var string $name Anzeigename im Chat
 * @var bool $freigegeben
 */

use humhub\helpers\Html;

$this->registerJs('window.rathauschatTeamAssistent = ' . json_encode(\humhub\modules\designwahl\components\Gemeinde::assistent('de'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';', \yii\web\View::POS_HEAD);

$urls = [];
foreach (['liste', 'anwesenheit', 'oeffnen', 'annehmen', 'senden', 'vorschlag', 'beenden', 'abmelden'] as $a) {
    $urls[$a] = $space->createUrl('/ki-assistent/rathauschat-team/' . $a);
}
?>
<div class="panel panel-default rct" id="rct" data-urls="<?= Html::encode(json_encode($urls)) ?>" data-status="<?= Html::encode($status) ?>">
    <div class="panel-heading rct-kopf">
        <div><strong>Rathaus-Chat – Anfragen</strong>
            <span class="text-muted">· du erscheinst als „<?= Html::encode($name) ?>“</span></div>
        <div class="rct-schalter" role="group" aria-label="Anwesenheit">
            <button type="button" class="btn btn-sm" data-status="da"><i class="fa fa-circle"></i> Ich bin da</button>
            <button type="button" class="btn btn-sm" data-status="pause"><i class="fa fa-pause"></i> Pause</button>
        </div>
    </div>
    <div class="panel-body">
        <?php if (!$freigegeben): ?>
            <div class="alert alert-info">Testbetrieb: Der Knopf „Mit dem Rathaus chatten“ ist für Bürger noch nicht sichtbar,
                nur für Systemadmins (Freigabe: <code>/app/yii rathauschat/freigabe 1</code>).</div>
        <?php endif ?>
        <p class="rct-info text-muted small">Solange diese Seite offen ist und „Ich bin da“ gewählt ist, kommen Bürger in die Warteschlange.
            Sonst nimmt der Chat Nachrichten an, und <?= \yii\helpers\Html::encode(\humhub\modules\designwahl\components\Gemeinde::assistent('de')) ?> antwortet automatisch (wenn der Bürger der KI zugestimmt hat).</p>
        <div class="rct-raster">
            <div class="rct-listen" aria-live="polite">
                <h4>Warteschlange <span class="badge" data-zahl="wartend">0</span></h4>
                <ul class="rct-liste" data-liste="wartend"></ul>
                <h4>Im Gespräch <span class="badge" data-zahl="aktiv">0</span></h4>
                <ul class="rct-liste" data-liste="aktiv"></ul>
                <h4>Nachrichten <span class="badge" data-zahl="nachricht">0</span></h4>
                <ul class="rct-liste" data-liste="nachricht"></ul>
                <h4>Zuletzt beantwortet</h4>
                <ul class="rct-liste" data-liste="beantwortet"></ul>
            </div>
            <div class="rct-gespraech">
                <div class="rct-leer text-muted">Links eine Anfrage auswählen.</div>
                <div class="rct-offen" hidden>
                    <div class="rct-gkopf">
                        <div><strong class="rct-gname"></strong> <span class="text-muted rct-gstelle"></span>
                            <div class="small text-muted rct-gstatus"></div></div>
                        <div>
                            <button type="button" class="btn btn-primary btn-sm rct-annehmen">Annehmen</button>
                            <button type="button" class="btn btn-light btn-sm rct-beenden">Beenden</button>
                        </div>
                    </div>
                    <div class="rct-nachrichten" role="log" aria-live="polite"></div>
                    <form class="rct-form">
                        <textarea class="form-control rct-text" rows="3" maxlength="2000" placeholder="Antwort schreiben … (Strg+Enter sendet)" aria-label="Antwort"></textarea>
                        <div class="rct-knoepfe">
                            <button type="button" class="btn btn-light btn-sm rct-vorschlag" title="Die KI schlägt eine Antwort aus Verlauf und Stadtwissen vor. Du prüfst und sendest selbst.">
                                <i class="fa fa-magic"></i> KI-Vorschlag</button>
                            <span class="small text-muted rct-hinweis"></span>
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-paper-plane"></i> Senden</button>
                        </div>
                        <div class="rct-uebersetzung small" hidden></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
