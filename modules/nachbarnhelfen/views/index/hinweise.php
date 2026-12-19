<?php
/**
 * @var \humhub\modules\space\models\Space $space
 * @var \humhub\modules\nachbarnhelfen\Module $modul
 */

use humhub\helpers\Html;
use humhub\modules\nachbarnhelfen\Module;

$t = fn(string $text, array $p = []) => \humhub\modules\designwahl\components\Gemeinde::t('NachbarnhelfenModule.base', $text, $p);
$punkte = fn(array $zeilen) => '<ul>' . implode('', array_map(fn($z) => '<li>' . Html::encode($z) . '</li>', $zeilen)) . '</ul>';
?>
<?= $this->render('_stil') ?>
<div class="nh">
    <div class="nh-kopf">
        <h1><?= Html::encode($t('Gut zu wissen')) ?></h1>
        <p><?= Html::a('← ' . Html::encode($t('zurück zur Übersicht')), $space->createUrl('/nachbarnhelfen/index/index')) ?></p>
    </div>
    <div class="nh-strom nh-schmal">
        <section class="nh-karte nh-abschnitt">
            <h2><?= Html::encode($t('Kostenlos unter Nachbarn')) ?></h2>
            <?= $punkte([
                $t('Hilfe hier ist eine Gefälligkeit unter Nachbarn und kostenlos.'),
                $t('Erstattet werden höchstens Auslagen, zum Beispiel der Einkauf oder Spritgeld.'),
                $t('Gewerbliche Angebote und Werbung gehören nicht hierher.'),
            ]) ?>
        </section>

        <section class="nh-karte nh-abschnitt">
            <h2><?= Html::encode($t('Fahrten')) ?></h2>
            <?= $punkte([
                $t('Wer jemanden mitnimmt, darf höchstens die Fahrtkosten erstatten lassen – als Richtwert bis 30 Cent pro Kilometer. Mehr Geld macht daraus eine genehmigungspflichtige Personenbeförderung.'),
                $t('Bei einem Unfall zahlt die Kfz-Haftpflicht des Fahrzeugs. Die Bayerische Ehrenamtsversicherung deckt Schäden mit Autos nicht ab.'),
                $t('Wer regelmäßig fährt, fragt am besten kurz bei der eigenen Kfz-Versicherung nach.'),
            ]) ?>
        </section>

        <section class="nh-karte nh-abschnitt">
            <h2><?= Html::encode($t('Sicher helfen und helfen lassen')) ?></h2>
            <?= $punkte([
                $t('Kein Geld vorab, keine Bankkarte, keine PIN, keine Wertsachen zur Aufbewahrung.'),
                $t('Beim ersten Treffen gern Angehörige oder Nachbarn Bescheid geben oder dazuholen.'),
                $t('Adresse und Telefonnummer erst per persönlicher Nachricht austauschen, nicht im Eintrag.'),
                $t('Wenn sich etwas komisch anfühlt: absagen ist immer in Ordnung. Bei Verdacht auf Betrug die Polizei unter 110 anrufen.'),
                $t('Unpassende Einträge bitte mit „Melden“ an die Koordination geben.'),
            ]) ?>
        </section>

        <?php if (Module::nbh('telefon') !== ''): ?>
        <section class="nh-karte nh-abschnitt nh-nbh">
            <h2><?= Html::encode($t('Wann die {nbh} der richtige Weg ist', ['nbh' => Module::nbh('name')])) ?></h2>
            <p><?= Html::encode($t('Die Nachbarschaftshilfe der {ort_voll} vermittelt ausgewählte Ehrenamtliche mit Führungszeugnis, versichert über die {ort_art}. Sie ist gut, wenn du niemanden kennst, lieber telefonierst oder eine begleitete Fahrt brauchst. Fahrten kosten dort einen kleinen Beitrag.')) ?></p>
            <p><a class="nh-tel" href="tel:<?= Html::encode(str_replace(' ', '', Module::nbh('telefon'))) ?>"><?= Html::encode(Module::nbh('telefon')) ?></a>
                <span class="nh-klein"> · <?= Html::encode($t('auch per WhatsApp')) ?> · <?= Html::mailto(Html::encode(Module::nbh('mail')), Module::nbh('mail')) ?> ·
                <?= Html::a(Html::encode($t('mehr auf {website}')), Module::nbh('url'), ['target' => '_blank', 'rel' => 'noopener']) ?></span></p>
        </section>
        <?php endif ?>

        <section class="nh-karte nh-abschnitt">
            <h2><?= Html::encode($t('Pflege ist etwas anderes')) ?></h2>
            <p><?= Html::encode($t('Körperpflege, Medikamente oder regelmäßige Betreuung gehören in die Hände von Pflegediensten. Beratung gibt es beim Pflegestützpunkt des Landkreises und bei der Pflegekasse.')) ?></p>
        </section>

        <section class="nh-karte nh-abschnitt">
            <h2><?= Html::encode($t('Deine Daten')) ?></h2>
            <?= $punkte([
                $t('Einträge sehen nur Mitglieder dieses Bereichs. Angezeigt werden dein Name, der Ortsteil und dein Text.'),
                $t('Einträge laufen nach {n} Tagen ab und werden {m} Tage danach automatisch gelöscht. Du kannst sie jederzeit selbst löschen.', ['n' => $modul->laufzeitTage, 'm' => $modul->loeschenNachTagen]),
                $t('Nachrichten laufen über die persönlichen Nachrichten der {plattform} und sind nur für euch beide sichtbar.'),
            ]) ?>
        </section>
    </div>
</div>
