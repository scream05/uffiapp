<?php
/** Gemeinsames Aussehen der Listen im Gewerbe- und Vereinsverzeichnis: Kategorien als Kacheln, Einträge als Karten */

use humhub\helpers\Html;
?>
<style <?= Html::nonce() ?>>
    .gw-branchen { display: flex; flex-wrap: wrap; gap: 6px; }
    /* Handy: Branchen als eine waagerecht wischbare Zeile statt sieben Zeilen Kacheln */
    @media (max-width: 575.98px) {
        /* Kein negativer Rand, kein scroll-snap/-webkit-overflow-scrolling: das ließ in iOS-Safari die fixierte Tab-Leiste mitwandern */
        .gw-branchen { flex-wrap: nowrap; overflow-x: auto; overflow-y: hidden; max-width: 100%; padding: 2px 0 8px;
            overscroll-behavior-x: contain; scrollbar-width: none; }
        .gw-branchen::-webkit-scrollbar { display: none; }
        .gw-branche { flex: 0 0 auto; }
    }
    .gw-branche { display: inline-flex; align-items: center; gap: 6px; min-height: 32px; padding: 4px 12px; border-radius: 999px;
        border: 1px solid #8a8f94; color: inherit; text-decoration: none !important; font-size: .92em; }
    .gw-branche:hover, .gw-branche:focus { background: rgba(68, 110, 136, .1); }
    .gw-branche.aktiv { background: #446e88; border-color: #446e88; color: #fff; }
    .gw-zahl { font-size: .8em; font-weight: 600; opacity: .85; }
    .gw-liste { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 10px; }
    .gw-karte { display: flex; align-items: flex-start; gap: 12px; padding: 12px; border-radius: 14px;
        border: 1px solid rgba(0, 0, 0, .1); color: inherit; text-decoration: none !important; }
    .gw-karte:hover, .gw-karte:focus { background: rgba(68, 110, 136, .06); }
    .gw-karte strong { overflow-wrap: anywhere; }
</style>
