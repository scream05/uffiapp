<?php
/**
 * Station des Kinder-Audioguides (/audioguide/<nr>): Altersstufe wählen, Hörstück, Text zum Mitlesen, Rätsel, Schatzziffer.
 *
 * @var \yii\web\View $this
 * @var string $nr
 * @var array $station
 * @var array $daten
 * @var string $res
 */

use humhub\helpers\Html;

$namen = ['uffi' => 'Uffi', 'tuermer' => 'Türmer Balthasar'];
$klaenge = ['glocke' => 'Die Feuerglocke läutet: Bamm – bamm – bamm.'];
?>
<header class="kopf">
    <div class="breite">
        <img src="<?= $res ?>/uffi-loewe.svg" alt="Uffi, der Löwe">
        <div>
            <div class="titel"><a href="/audioguide"><?= Html::encode($daten['titel']) ?></a> · Station <?= Html::encode($nr) ?></div>
            <h1><?= Html::encode($station['name']) ?></h1>
            <p class="kurz"><?= Html::encode($station['kurz']) ?></p>
        </div>
    </div>
</header>
<main class="breite">
    <?php if (!empty($daten['hinweis_probe'])): ?>
        <p class="probe"><?= Html::encode($daten['hinweis_probe']) ?></p>
    <?php endif ?>
    <?php if (!empty($station['sicherheit'])): ?>
        <p class="hinweis"><span aria-hidden="true">⚠️</span> <span><?= Html::encode($station['sicherheit']) ?></span></p>
    <?php endif ?>

    <section class="karte">
        <h2>Wie alt bist du?</h2>
        <div class="stufen" role="group" aria-label="Altersstufe">
            <?php foreach ($daten['stufen'] as $key => $s): ?>
                <button type="button" data-stufe="<?= Html::encode($key) ?>" aria-pressed="false">
                    <span class="sym" aria-hidden="true"><?= $s['symbol'] ?></span>
                    <b><?= Html::encode($s['name']) ?></b>
                    <small><?= Html::encode($s['alter']) ?></small>
                </button>
            <?php endforeach ?>
        </div>
    </section>

    <?php foreach ($station['stufen'] as $key => $inhalt): ?>
        <div class="stufe-inhalt" data-fuer="<?= Html::encode($key) ?>" hidden>
            <section class="karte">
                <h2>Hör zu!</h2>
                <div class="spieler">
                    <button type="button" class="spielen" aria-label="Abspielen">
                        <svg class="icon-play" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5Z"/></svg>
                        <svg class="icon-pause" viewBox="0 0 24 24" aria-hidden="true" hidden><rect x="6" y="5" width="4.5" height="14" rx="1.2" fill="currentColor"/><rect x="13.5" y="5" width="4.5" height="14" rx="1.2" fill="currentColor"/></svg>
                    </button>
                    <div class="rest">
                        <input type="range" min="0" max="100" step="0.1" value="0" aria-label="Stelle im Hörstück">
                        <div class="zeit"><span class="jetzt">0:00</span><span class="gesamt">–:––</span></div>
                    </div>
                    <audio preload="none" src="<?= $res ?>/audio/<?= Html::encode($nr . '-' . $key) ?>.mp3"></audio>
                </div>
                <details>
                    <summary>Zum Mitlesen</summary>
                    <div class="text">
                        <?php foreach ($inhalt['skript'] as $seg): ?>
                            <?php if (isset($seg['klang'])): ?>
                                <p class="klang"><?= Html::encode($klaenge[$seg['klang']] ?? '') ?></p>
                            <?php else: ?>
                                <p class="<?= Html::encode($seg['sprecher']) ?>"><span class="wer"><?= Html::encode($namen[$seg['sprecher']] ?? '') ?>:</span> <?= Html::encode($seg['text']) ?></p>
                            <?php endif ?>
                        <?php endforeach ?>
                    </div>
                </details>
            </section>

            <section class="karte raetsel">
                <h2>Rätsel</h2>
                <p><b><?= Html::encode($inhalt['frage']) ?></b></p>
                <div class="antworten">
                    <?php foreach ($inhalt['antworten'] as $a): ?>
                        <button type="button" data-richtig="<?= empty($a['richtig']) ? '0' : '1' ?>">
                            <span class="sym" aria-hidden="true"><?= $a['symbol'] ?? '' ?></span><span><?= Html::encode($a['text']) ?></span>
                        </button>
                    <?php endforeach ?>
                </div>
                <p class="rueckmeldung" aria-live="polite" data-richtig="<?= Html::encode($inhalt['richtig']) ?>" data-falsch="<?= Html::encode($inhalt['falsch']) ?>"></p>
            </section>
        </div>
    <?php endforeach ?>

    <section class="karte ziffer" id="ziffer" hidden>
        <div>Schatzziffer von Station <?= Html::encode($nr) ?></div>
        <div class="zahl"><?= (int)$station['ziffer'] ?></div>
        <div>Uffi hat sie in dein Schatzbuch geschrieben.</div>
        <p style="margin:12px 0 0"><a class="knopf" href="/audioguide">Zum Schatzbuch</a></p>
    </section>

    <p class="probe">Mehr über dieses Bauwerk: <a href="<?= Html::encode($station['quelle']) ?>" target="_blank" rel="noopener">Rundgang historische Bauwerke der Stadt Uffenheim</a></p>
</main>
<script <?= Html::nonce() ?>>
(function () {
    var NR = <?= json_encode($nr) ?>;
    var lies = function (k, d) { try { var v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } };
    var schreib = function (k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} };

    // Altersstufe (gilt für alle Stationen)
    var knoepfe = document.querySelectorAll('.stufen button');
    function zeigeStufe(stufe, merken) {
        knoepfe.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.stufe === stufe ? 'true' : 'false'); });
        document.querySelectorAll('.stufe-inhalt').forEach(function (el) {
            var an = el.dataset.fuer === stufe;
            if (!an) { var a = el.querySelector('audio'); if (a && !a.paused) a.pause(); }
            el.hidden = !an;
        });
        if (merken) schreib('audioguide.stufe', stufe);
    }
    knoepfe.forEach(function (b) { b.addEventListener('click', function () { zeigeStufe(b.dataset.stufe, true); }); });
    var gemerkt = lies('audioguide.stufe', null);
    if (gemerkt && document.querySelector('.stufe-inhalt[data-fuer="' + gemerkt + '"]')) zeigeStufe(gemerkt, false);

    // Abspieler
    var mmss = function (s) { if (!isFinite(s)) return '–:––'; s = Math.floor(s); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); };
    document.querySelectorAll('.spieler').forEach(function (sp) {
        var audio = sp.querySelector('audio'), knopf = sp.querySelector('.spielen'), regler = sp.querySelector('input'),
            jetzt = sp.querySelector('.jetzt'), gesamt = sp.querySelector('.gesamt');
        var setze = function (spielt) {
            sp.querySelector('.icon-play').hidden = spielt; sp.querySelector('.icon-pause').hidden = !spielt;
            knopf.setAttribute('aria-label', spielt ? 'Pause' : 'Abspielen');
        };
        knopf.addEventListener('click', function () { if (audio.paused) audio.play(); else audio.pause(); });
        audio.addEventListener('play', function () { setze(true); });
        audio.addEventListener('pause', function () { setze(false); });
        audio.addEventListener('loadedmetadata', function () { gesamt.textContent = mmss(audio.duration); });
        audio.addEventListener('timeupdate', function () {
            jetzt.textContent = mmss(audio.currentTime);
            if (audio.duration) regler.value = audio.currentTime / audio.duration * 100;
        });
        audio.addEventListener('ended', function () {
            setze(false);
            var r = sp.closest('.stufe-inhalt').querySelector('.raetsel');
            if (r) r.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        regler.addEventListener('input', function () { if (audio.duration) audio.currentTime = regler.value / 100 * audio.duration; });
    });

    // Rätsel und Schatzziffer
    var zifferKarte = document.getElementById('ziffer');
    function zeigeZiffer(neu) {
        zifferKarte.hidden = false;
        if (neu) { zifferKarte.classList.add('neu'); zifferKarte.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    }
    var gefunden = lies('audioguide.ziffern', {});
    if (gefunden[NR] !== undefined) zeigeZiffer(false);
    document.querySelectorAll('.raetsel').forEach(function (r) {
        var meldung = r.querySelector('.rueckmeldung');
        r.querySelectorAll('.antworten button').forEach(function (b) {
            b.addEventListener('click', function () {
                if (b.dataset.richtig === '1') {
                    r.querySelectorAll('.antworten button').forEach(function (x) { x.classList.remove('falsch'); });
                    b.classList.add('richtig');
                    meldung.className = 'rueckmeldung richtig'; meldung.textContent = meldung.dataset.richtig;
                    var g = lies('audioguide.ziffern', {}); g[NR] = <?= (int)$station['ziffer'] ?>; schreib('audioguide.ziffern', g);
                    setTimeout(function () { zeigeZiffer(true); }, 700);
                } else {
                    b.classList.add('falsch');
                    meldung.className = 'rueckmeldung falsch'; meldung.textContent = meldung.dataset.falsch;
                }
            });
        });
    });
})();
</script>
