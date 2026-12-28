<?php use humhub\helpers\Html; ?>
<style <?= Html::nonce() ?>>
    .af-reiter { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 12px; padding: 0; list-style: none; }
    .af-reiter a { display: inline-block; padding: 5px 12px; border-radius: 999px; background: #f0f0f0; color: inherit; text-decoration: none; font-size: .95em; }
    .af-reiter a.aktiv { background: var(--af-farbe, #3d5a06); color: #fff; font-weight: 600; }
    .af-reiter .af-zahl { opacity: .75; font-size: .85em; margin-left: 3px; }
    .af-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px; }
    .af-filter input[type=search] { flex: 1 1 200px; max-width: 360px; }
    .af-filter select { width: auto; }
    .af-eintrag { padding: 12px 0; border-top: 1px solid var(--hh-border-color, #e5e5e5); }
    .af-eintrag:first-child { border-top: 0; padding-top: 0; }
    .af-eintrag h3 { margin: 0 0 2px; font-size: 1.08em; }
    .af-meta { color: var(--hh-text-color-soft, #6b6b6b); font-size: .9em; }
    .af-meta .af-termin { color: #1f5f8b; font-weight: 600; }
    .af-kurz { margin: 4px 0 2px; }
    .af-abschnitt { margin: 18px 0 6px; padding-top: 12px; border-top: 2px solid var(--hh-border-color, #e5e5e5); }
    .af-lizenz, .af-meta { hyphens: manual; -webkit-hyphens: manual; }
    .af-lizenz { color: var(--hh-text-color-soft, #6b6b6b); font-size: .8em; }
    .af-lizenz a { color: inherit; text-decoration: underline; }
    .af-karte { height: 65vh; min-height: 360px; border-radius: 12px; }
    .af-karte-klein { height: 320px; border-radius: 12px; margin: 12px 0; }
    .af-text { white-space: pre-line; margin: 10px 0; }
    .af-fakten { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 8px 0; }
    .af-quelle { margin-top: 16px; padding: 10px 12px; border-radius: 8px; background: #f5f5f2; font-size: .9em; }
    .af-merkmale { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0; }
    .af-merkmale span { padding: 2px 10px; border-radius: 999px; background: #f0f0f0; font-size: .85em; }
    .af-merkmale .af-familie, .af-lizenz .af-familie { background: #fbe9d7; color: #8a4a12; font-weight: 600; }
    .af-rubrik { font-weight: 600; white-space: nowrap; }
    .af-lizenz .af-familie { padding: 1px 8px; border-radius: 999px; }
    .af-weiter { margin: 14px 0 0; }
    .af-seiten { display: flex; gap: 8px; align-items: center; margin-top: 12px; }
</style>
