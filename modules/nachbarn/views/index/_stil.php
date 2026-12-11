<?php use humhub\helpers\Html; ?>
<style <?= Html::nonce() ?>>
    .nb { --nb-karte: var(--dn-karte, #fff); --nb-text: var(--dn-text, #1f2a33); --nb-leise: var(--dn-text-leise, #5f6b75);
          --nb-blau: var(--dn-blau-tief, #2b4a5f); --nb-linie: var(--hh-border-color, #e2dbcd); color: var(--nb-text); }
    .nb a { color: var(--nb-blau); }
    .nb-kopf { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .nb-kopf p { margin: 0; color: var(--nb-leise); max-width: 640px; }
    .nb-reiter { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 0 0 16px; padding: 0; list-style: none; }
    .nb-reiter a { display: inline-block; padding: 8px 16px; border-radius: 999px; text-decoration: none; font-weight: 700;
                   background: var(--nb-karte); border: 1px solid var(--nb-linie); color: var(--nb-text); }
    .nb-reiter a.aktiv { background: var(--nb-blau); border-color: var(--nb-blau); color: #fff; }
    .nb-reiter .nb-trenner { width: 1px; height: 26px; background: var(--nb-linie); margin: 0 4px; }
    .nb-reiter a.nb-art { border-color: transparent; background: transparent; font-weight: 600; color: var(--nb-leise); padding: 8px 12px; }
    .nb-reiter a.nb-art.aktiv { background: var(--dn-sand, #eae4d8); color: var(--nb-text); }
    .nb-raster { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
    .nb-strom { flex: 999 1 480px; min-width: 0; display: flex; flex-direction: column; gap: 14px; }
    .nb-seite { flex: 1 1 280px; display: flex; flex-direction: column; gap: 14px; }
    .nb-karte { background: var(--nb-karte); border-radius: 16px; padding: 18px 20px; display: flex; flex-direction: column; gap: 6px; }
    .nb-karte h2 { margin: 0; font-size: 1.2em; font-weight: 800; line-height: 1.3; }
    .nb-karte p { margin: 0; color: var(--nb-leise); line-height: 1.5; }
    .nb-meta { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; font-size: .85em; font-weight: 700; color: var(--nb-leise); }
    .nb-marke { padding: 2px 10px; border-radius: 999px; }
    .nb-blau { background: var(--dn-blau-zart, #e3edf3); color: var(--nb-blau); }
    .nb-gold { background: var(--dn-gold-zart, #fbf0cc); color: #6b5000; }
    .nb-gruen { background: var(--dn-gruen-zart, #eef5d9); color: var(--dn-gruen-tief, #4f6c08); }
    .nb-tuerkis { background: var(--dn-tuerkis-zart, #dcf0f7); color: #0b5872; }
    .nb-warnung { background: var(--dn-rot-zart, #fbe3e3); }
    .nb-warnung .nb-meta { color: #7a1d1d; }
    .nb-warnung .nb-meta .nb-rot { background: #c62828; color: #fff; }
    .nb-links { display: flex; flex-wrap: wrap; gap: 4px 16px; font-weight: 700; font-size: .92em; }
    .nb-termin { flex-direction: row; gap: 16px; align-items: flex-start; }
    .nb-datum { width: 64px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;
                padding: 8px 0; border-radius: 14px; background: var(--dn-gruen-zart, #eef5d9); text-transform: uppercase; }
    .nb-datum span { font-size: .78em; font-weight: 700; color: var(--dn-gruen-tief, #4f6c08); }
    .nb-datum strong { font-size: 1.7em; font-weight: 800; line-height: 1.05; }
    .nb-termin > div:last-child { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
    .nb-kasten { background: var(--nb-karte); border-radius: 16px; padding: 18px; display: flex; flex-direction: column; gap: 12px; }
    .nb-kasten h2 { margin: 0; font-size: 1.05em; font-weight: 800; }
    .nb-tl { display: flex; gap: 12px; font-size: .95em; }
    .nb-tl > span:first-child { width: 64px; flex-shrink: 0; font-weight: 800; color: var(--dn-gruen-tief, #4f6c08); }
    .nb-tl small { color: var(--nb-leise); font-size: 1em; }
    .nb-gem + .nb-gem { border-top: 1px solid var(--nb-linie); padding-top: 12px; }
    .nb-gem small { display: block; color: var(--nb-leise); }
    .nb-info { background: var(--dn-blau-zart, #e3edf3); color: var(--nb-blau); border-radius: 16px; padding: 18px; font-size: .92em; line-height: 1.5; }
    .nb-info h2 { margin: 0 0 6px; font-size: 1em; font-weight: 800; }
    .nb-info p { margin: 0; }
    .nb-mehr { align-self: center; }
    .nb-leer { text-align: center; color: var(--nb-leise); }
</style>
