<?php use humhub\helpers\Html; ?>
<style <?= Html::nonce() ?>>
    .nh { --nh-karte: var(--dn-karte, #fff); --nh-text: var(--dn-text, #1f2a33); --nh-leise: var(--dn-text-leise, #5f6b75);
          --nh-blau: var(--dn-blau-tief, #2b4a5f); --nh-gruen: var(--dn-gruen-tief, #4f6c08); --nh-linie: var(--hh-border-color, #e2dbcd);
          color: var(--nh-text); font-size: 16px; }
    .nh a { color: var(--nh-blau); }
    .nh-kopf { margin-bottom: 16px; }
    .nh-kopf h1 { font-size: 1.5em; font-weight: 800; margin: 0 0 4px; }
    .nh-kopf p { margin: 0; color: var(--nh-leise); max-width: 680px; line-height: 1.5; }
    .nh-probe { display: inline-block; margin-left: 8px; padding: 2px 10px; border-radius: 999px; font-size: .55em; vertical-align: middle;
                background: var(--dn-gold-zart, #fbf0cc); color: #6b5000; font-weight: 700; }
    .nh-knoepfe { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 0 0 18px; }
    .nh-gross { display: flex; align-items: center; gap: 14px; padding: 18px 20px; border-radius: 18px; text-decoration: none !important;
                font-size: 1.2em; font-weight: 800; color: #fff !important; min-height: 72px; }
    .nh-gross small { display: block; font-size: .7em; font-weight: 600; opacity: .9; }
    .nh-gross .fa { font-size: 1.6em; width: 1.2em; text-align: center; }
    .nh-gross.suche { background: var(--nh-blau); }
    .nh-gross.biete { background: var(--nh-gruen); }
    .nh-raster { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
    .nh-strom { flex: 999 1 480px; min-width: 0; display: flex; flex-direction: column; gap: 12px; }
    .nh-seite { flex: 1 1 280px; display: flex; flex-direction: column; gap: 14px; }
    .nh-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; background: var(--nh-karte); border-radius: 16px; padding: 12px 14px; }
    .nh-reiter { display: flex; gap: 6px; flex-wrap: wrap; }
    .nh-reiter a { padding: 7px 14px; border-radius: 999px; text-decoration: none; font-weight: 700; border: 1px solid var(--nh-linie); color: var(--nh-text); }
    .nh-reiter a.aktiv { background: var(--nh-blau); border-color: var(--nh-blau); color: #fff; }
    .nh-filter select { min-height: 40px; border-radius: 10px; border: 1px solid var(--nh-linie); padding: 4px 8px; font-size: 1em; max-width: 100%; background: #fff; color: #1f2a33; }
    .nh-filter button { min-height: 40px; }
    .nh-karte { background: var(--nh-karte); border-radius: 16px; padding: 16px 18px; display: flex; flex-direction: column; gap: 8px; }
    .nh-karte h2 { margin: 0; font-size: 1.1em; font-weight: 800; }
    .nh-karte p { margin: 0; line-height: 1.5; }
    .nh-eintrag.suche { border-left: 6px solid var(--nh-blau); }
    .nh-eintrag.biete { border-left: 6px solid var(--nh-gruen); }
    .nh-eintrag .nh-text { font-size: 1.1em; line-height: 1.45; word-break: break-word; }
    .nh-marken { display: flex; flex-wrap: wrap; gap: 6px 8px; align-items: center; font-size: .85em; font-weight: 700; }
    .nh-marke { padding: 2px 10px; border-radius: 999px; background: var(--dn-sand, #eae4d8); color: var(--nh-text); }
    .nh-marke.suche { background: var(--dn-blau-zart, #e3edf3); color: var(--nh-blau); }
    .nh-marke.biete { background: var(--dn-gruen-zart, #eef5d9); color: var(--nh-gruen); }
    .nh-meta { font-size: .88em; color: var(--nh-leise); display: flex; flex-wrap: wrap; gap: 4px 12px; }
    .nh-aktionen { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .nh-aktionen form { margin: 0; }
    .nh-aktionen .btn { min-height: 40px; }
    .nh-melden summary { cursor: pointer; color: var(--nh-leise); font-size: .85em; list-style: none; }
    .nh-melden summary::-webkit-details-marker { display: none; }
    .nh-melden form { display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap; }
    .nh-melden input { flex: 1 1 200px; min-height: 36px; border-radius: 8px; border: 1px solid var(--nh-linie); padding: 4px 8px; }
    .nh-leer { text-align: center; color: var(--nh-leise); padding: 28px 18px; }
    .nh-hinweis { background: var(--dn-gold-zart, #fbf0cc); color: #4a3800; border-radius: 14px; padding: 12px 16px; line-height: 1.5; }
    .nh-nbh { border: 2px solid var(--nh-blau); }
    .nh-nbh .nh-tel { font-size: 1.25em; font-weight: 800; text-decoration: none; }
    .nh-liste { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
    .nh-liste li { border-top: 1px solid var(--nh-linie); padding-top: 10px; }
    .nh-liste li:first-child { border-top: 0; padding-top: 0; }
    .nh-klein { font-size: .85em; color: var(--nh-leise); }
    /* Formular */
    .nh-form .nh-titel-block, .nh-form label.nh-titel { display: block; font-weight: 800; margin: 0 0 6px; font-size: 1.05em; }
    .nh-feld { margin-bottom: 18px; }
    .nh-wahl { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; }
    .nh-wahl label { display: flex; gap: 10px; align-items: center; padding: 12px 14px; border: 2px solid var(--nh-linie); border-radius: 14px;
                     cursor: pointer; font-weight: 700; margin: 0; background: var(--nh-karte); min-height: 52px; }
    .nh-wahl label small { display: block; font-weight: 500; color: var(--nh-leise); font-size: .8em; }
    .nh-wahl input { position: absolute; opacity: 0; pointer-events: none; }
    .nh-wahl input:checked + span { color: var(--nh-blau); }
    .nh-wahl label:has(input:checked) { border-color: var(--nh-blau); background: var(--dn-blau-zart, #e3edf3); }
    .nh-wahl label:has(input:focus-visible) { outline: 3px solid var(--nh-blau); outline-offset: 2px; }
    .nh-wahl .fa { font-size: 1.4em; width: 1.3em; text-align: center; color: var(--nh-blau); }
    .nh-form textarea, .nh-form select, .nh-form input[type=date] { width: 100%; font-size: 1.05em; border-radius: 12px; border: 1px solid var(--nh-linie);
                     padding: 10px 12px; background: #fff; color: #1f2a33; }
    .nh-form textarea { min-height: 110px; }
    .nh-fehler { color: #b3261e; font-weight: 700; margin-top: 6px; }
    .nh-check { display: flex; gap: 10px; align-items: flex-start; font-weight: 600; }
    .nh-check input { width: 22px; height: 22px; margin-top: 2px; flex: none; }
    .nh-senden { font-size: 1.15em; font-weight: 800; padding: 12px 28px; border-radius: 14px; }
    .nh-schmal { max-width: 760px; }
    .nh-abschnitt h2 { font-size: 1.15em; font-weight: 800; margin: 0 0 6px; }
    .nh-abschnitt ul { margin: 0; padding-left: 20px; line-height: 1.55; }
</style>
