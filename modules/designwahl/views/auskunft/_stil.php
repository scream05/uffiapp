<?php // Gestaltung der Daten, gemeinsam für die Seite (index.php) und die Datei im Archiv (archiv.php) ?>
    .au-bereich { border: 1px solid #d5d9dd; border-radius: 8px; margin: 0 0 8px; }
    .au-bereich > summary { padding: 11px 14px; cursor: pointer; font-weight: 600; }
    .au-bereich > summary span { font-weight: 400; opacity: .75; }
    .au-innen { padding: 0 14px 12px; overflow-x: auto; }
    .au-tabelle { width: 100%; border-collapse: collapse; font-size: .93em; }
    .au-tabelle th, .au-tabelle td { text-align: start; vertical-align: top; padding: 6px 10px 6px 0; border-top: 1px solid #e6e9ec; overflow-wrap: anywhere; min-width: 5em; }
    .au-tabelle td { white-space: pre-line; }
    @media screen and (max-width: 767px) {
        .au-tabelle thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        .au-tabelle, .au-tabelle tbody, .au-tabelle tr, .au-tabelle td { display: block; }
        .au-tabelle tr { border-top: 1px solid #d5d9dd; padding: 8px 0; }
        .au-tabelle td { border: 0; padding: 2px 0; }
        .au-tabelle td:empty { display: none; }
        .au-tabelle td::before { content: attr(data-spalte) ": "; font-weight: 600; }
    }
