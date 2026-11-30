<?php
/**
 * Eigenständiges Layout des Kinder-Audioguides: große Knöpfe, warme Farben, ohne Menüs und Skripte der Plattform.
 * Farben angelehnt an den Flyer „Historische Gebäude“ der Stadt (Türkisblau) und Gold für die goldenen Tiere.
 *
 * @var \yii\web\View $this
 * @var string $content
 */

use humhub\helpers\Html;

$res = $this->context->module->getRessourcen();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0d6f90">
    <title><?= Html::encode($this->title) ?></title>
    <link rel="icon" href="<?= $res ?>/uffi-loewe.svg" type="image/svg+xml">
    <style <?= Html::nonce() ?>>
        @font-face { font-family: 'Nunito Sans'; font-weight: 200 1000; font-display: swap; src: url('/fonts/nunito-sans-latin-wght-normal.woff2') format('woff2'); }
        :root {
            --tuerkis: #1088b0; --tuerkis-dunkel: #0b5f7c; --gold: #d0a810; --gold-hell: #fff3c4;
            --creme: #fff9ec; --text: #24323a; --grau: #5b6870; --linie: #eadfc4; --gruen: #2e8540; --rot: #b3261e;
            color-scheme: light;
        }
        * { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body { margin: 0; font-family: 'Nunito Sans', 'Trebuchet MS', Arial, sans-serif; font-size: 18px; line-height: 1.55; color: var(--text); background: var(--creme); }
        a { color: var(--tuerkis-dunkel); }
        :focus-visible { outline: 3px solid var(--tuerkis-dunkel); outline-offset: 3px; }
        .breite { max-width: 640px; margin: 0 auto; padding: 0 16px; }
        h1, h2, h3 { line-height: 1.2; margin: 0 0 .4em; }
        h1 { font-size: 1.7rem; font-weight: 900; }
        h2 { font-size: 1.3rem; font-weight: 850; }

        .kopf { background: linear-gradient(160deg, var(--tuerkis) 0%, var(--tuerkis-dunkel) 100%); color: #fff; padding: 18px 0 22px; border-radius: 0 0 28px 28px; }
        .kopf .breite { display: flex; gap: 14px; align-items: center; }
        .kopf img { width: 92px; height: 92px; flex: none; background: #fff; border-radius: 50%; padding: 6px; box-shadow: 0 4px 14px rgba(0,0,0,.18); }
        .kopf .titel { font-size: .95rem; opacity: .9; font-weight: 700; }
        .kopf h1 { margin: 2px 0 0; color: #fff; }
        .kopf .kurz { margin: 2px 0 0; font-size: 1.05rem; color: var(--gold-hell); font-weight: 700; }
        .kopf a { color: #fff; }

        main { padding: 18px 0 30px; }
        .karte { background: #fff; border: 2px solid var(--linie); border-radius: 22px; padding: 18px; margin: 0 0 16px; }
        .hinweis { display: flex; gap: 10px; align-items: flex-start; background: #fff1d6; border: 2px solid #f2c46d; border-radius: 16px; padding: 10px 14px; margin: 0 0 16px; font-weight: 700; }
        .probe { font-size: .85rem; color: var(--grau); background: #f3efe4; border-radius: 12px; padding: 8px 12px; margin: 0 0 16px; }

        .stufen { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
        .stufen button { font: inherit; border: 3px solid var(--linie); background: #fff; border-radius: 18px; padding: 10px 6px; cursor: pointer; color: var(--text); }
        .stufen button .sym { display: block; font-size: 2rem; line-height: 1.2; }
        .stufen button b { display: block; font-size: 1rem; }
        .stufen button small { display: block; color: var(--grau); font-size: .8rem; }
        .stufen button[aria-pressed="true"] { border-color: var(--tuerkis); background: #e3f4fa; box-shadow: 0 0 0 3px rgba(16,136,176,.2); }

        .spieler { display: flex; align-items: center; gap: 16px; }
        .spielen { flex: none; width: 84px; height: 84px; border-radius: 50%; border: 0; background: var(--gold); color: #fff; cursor: pointer; box-shadow: 0 6px 0 #a88507; display: grid; place-items: center; }
        .spielen:active { transform: translateY(3px); box-shadow: 0 3px 0 #a88507; }
        .spielen svg { width: 40px; height: 40px; }
        .spieler .rest { flex: 1; min-width: 0; }
        .spieler input[type=range] { width: 100%; accent-color: var(--tuerkis); }
        .spieler .zeit { font-size: .9rem; color: var(--grau); display: flex; justify-content: space-between; }
        details { margin-top: 14px; }
        summary { cursor: pointer; font-weight: 800; color: var(--tuerkis-dunkel); }
        .text p { margin: .5em 0; }
        .text .wer { font-weight: 800; }
        .text .uffi .wer { color: var(--tuerkis-dunkel); }
        .text .tuermer .wer { color: #8a5a00; }
        .text .klang { color: var(--grau); font-style: italic; }

        .antworten { display: grid; gap: 10px; margin-top: 12px; }
        .antworten button { font: inherit; font-weight: 800; text-align: left; display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 16px; border: 3px solid var(--linie); background: #fff; cursor: pointer; color: var(--text); }
        .antworten button .sym { font-size: 1.8rem; line-height: 1; }
        .antworten button.falsch { border-color: #e9a29d; background: #fdecea; }
        .antworten button.richtig { border-color: var(--gruen); background: #e6f4ea; }
        .rueckmeldung { margin-top: 12px; font-weight: 800; min-height: 1.5em; }
        .rueckmeldung.falsch { color: var(--rot); }
        .rueckmeldung.richtig { color: var(--gruen); }

        .ziffer { text-align: center; background: var(--gold-hell); border: 3px dashed var(--gold); border-radius: 22px; padding: 16px; }
        .ziffer .zahl { font-size: 4rem; font-weight: 1000; color: #8a6d00; line-height: 1; margin: 6px 0; }
        @media (prefers-reduced-motion: no-preference) { .ziffer.neu { animation: hops .6s ease-out; } }
        @keyframes hops { 0% { transform: scale(.6); } 60% { transform: scale(1.08); } 100% { transform: scale(1); } }

        .schatzbuch { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0; }
        .schatzbuch .feld { width: 54px; height: 64px; border-radius: 12px; border: 3px solid var(--linie); background: #fff; display: grid; place-items: center; font-size: 1.8rem; font-weight: 1000; color: #8a6d00; }
        .schatzbuch .feld.voll { border-color: var(--gold); background: var(--gold-hell); }
        .schatzbuch .feld small { display: block; font-size: .65rem; color: var(--grau); font-weight: 700; margin-top: -6px; }
        .knopf { display: inline-block; font: inherit; font-weight: 800; text-decoration: none; background: var(--tuerkis); color: #fff; border: 0; border-radius: 14px; padding: 10px 16px; cursor: pointer; }
        .knopf.hell { background: #e3f4fa; color: var(--tuerkis-dunkel); }
        [hidden] { display: none !important; }

        footer { font-size: .85rem; color: var(--grau); padding: 10px 0 40px; }
        footer a { color: var(--grau); }
    </style>
</head>
<body>
<?= $content ?>
<footer>
    <div class="breite">
        <a href="/">Rund um Uffni</a> – Bürgerplattform der Bürgerliste Uffenheim e. V., kein Angebot der Stadt Uffenheim.
        Diese Seite speichert nur auf deinem Handy, welche Ziffern du schon gefunden hast.
        · <a href="/legal/page/view?pageKey=imprint">Impressum</a>
        · <a href="/legal/page/view?pageKey=privacy">Datenschutz</a>
    </div>
</footer>
</body>
</html>
