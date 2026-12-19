/**
 * Design „Uffi frisch“: Begrüßungskarte mit Wetter oben auf der Startseite (auch nach PJAX-Wechsel)
 * und das Fach „Mehr“ des Hauptmenüs.
 */
(function () {
    var tage = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    var monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    // Übersetzungen vom Server (widgets/DesignNeu::texte, window.dnText); bei Deutsch leer → deutsche Texte hier
    var dn = window.dnText || {};
    function t(text, werte) {
        var s = (dn.t && dn.t[text]) || text;
        Object.keys(werte || {}).forEach(function (k) { s = s.split('{' + k + '}').join(werte[k]); });
        return s;
    }
    var tx = t; // in tagKarte ist t der Tag

    function iso(d) {
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }

    // „Sonntag, 18. Oktober“ – andere Sprachen: vom Server (ICU), sonst Intl des Browsers
    function datum(d, morgen) {
        if (!dn.sprache) return tage[d.getDay()] + (morgen ? ' ' : ', ') + d.getDate() + '. ' + monate[d.getMonth()];
        var heute = new Date();
        var plus = Math.round((new Date(d.getFullYear(), d.getMonth(), d.getDate()) - new Date(heute.getFullYear(), heute.getMonth(), heute.getDate())) / 864e5);
        if (dn.tag === iso(heute) && plus === 0 && dn.heute) return dn.heute;
        if (dn.tag === iso(heute) && plus === 1 && dn.morgen) return dn.morgen;
        try {
            return d.toLocaleDateString(dn.sprache, {weekday: 'long', day: 'numeric', month: 'long'});
        } catch (e) {
            return d.toLocaleDateString();
        }
    }

    // Anrede ohne Komma am Ende (Wunsch Nutzer 14.12.2026); Schlüssel bleiben, damit die Übersetzungen greifen
    function gruss(h) {
        var g = h < 5 ? t('Gute Nacht,') : h < 11 ? t('Guten Morgen,') : h < 18 ? t('Hallo,') : t('Guten Abend,');
        return g.replace(/\s*[,،，]\s*$/, '');
    }

    // Wettersymbole (24×24, Linien in Textfarbe)
    var sonne = '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M5.3 18.7l1.6-1.6M17.1 6.9l1.6-1.6"/>';
    var mond = '<path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10z"/>';
    var wolke = '<path d="M7 18.5h10a4 4 0 0 0 .6-7.95A5.5 5.5 0 0 0 7.1 10.6 4 4 0 0 0 7 18.5z"/>';
    var wolkeOben = '<path d="M7 15h10a4 4 0 0 0 .6-7.95A5.5 5.5 0 0 0 7.1 7.1 4 4 0 0 0 7 15z"/>'; // Platz für Niederschlag
    var symbole = {
        'clear-day': sonne,
        'clear-night': mond,
        'partly-cloudy-day': '<circle cx="8.5" cy="8.5" r="3"/><path d="M8.5 2.8v1.4M2.8 8.5h1.4M4.5 4.5l1 1M12.5 4.5l-1 1"/><path d="M9 20h8.5a3.5 3.5 0 0 0 .5-6.96 4.8 4.8 0 0 0-9.1-1.1A3.6 3.6 0 0 0 9 20z"/>',
        'partly-cloudy-night': '<path d="M11 6.5A4.5 4.5 0 0 1 5.6 2.3 4.6 4.6 0 1 0 11 8"/><path d="M9 20h8.5a3.5 3.5 0 0 0 .5-6.96 4.8 4.8 0 0 0-9.1-1.1A3.6 3.6 0 0 0 9 20z"/>',
        'cloudy': wolke,
        'fog': '<path d="M4 9h16M3 13h18M5 17h14"/>',
        'wind': '<path d="M3 9h11a3 3 0 1 0-3-3M3 15h15a3 3 0 1 1-3 3M3 12h8"/>',
        'rain': wolkeOben + '<path d="M8 18l-1 3M12 18l-1 3M16 18l-1 3"/>',
        'sleet': wolkeOben + '<path d="M8 18l-1 3M16 18l-1 3"/><circle cx="12" cy="19.5" r=".6"/>',
        'snow': wolkeOben + '<circle cx="8" cy="19" r=".7"/><circle cx="12" cy="20.5" r=".7"/><circle cx="16" cy="19" r=".7"/>',
        'hail': wolkeOben + '<circle cx="8" cy="19" r="1"/><circle cx="12" cy="20.5" r="1"/><circle cx="16" cy="19" r="1"/>',
        'thunderstorm': wolkeOben + '<path d="M12.5 16l-2 3.5h3l-2 3.5"/>'
    };

    function svg(icon) {
        return '<svg viewBox="0 0 24 24" aria-hidden="true">' + (symbole[icon] || wolke) + '</svg>';
    }

    function esc(t) {
        var d = document.createElement('div');
        d.textContent = t == null ? '' : String(t);
        return d.innerHTML;
    }

    var aktuell = null; // zuletzt geladenes aktuelles Wetter (für das Fenster)

    function wetter(teil, url) {
        var feld = teil.querySelector('.dn-wetter');
        if (!feld || !url) return;
        fetch(url, {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (w) {
                if (w.fehler || typeof w.temperatur !== 'number') return;
                aktuell = w;
                feld.innerHTML = svg(w.icon)
                    + '<span class="dn-wetter-grad">' + w.temperatur + '°</span>'
                    + '<span class="dn-wetter-text">' + esc(w.text) + '</span>';
                feld.title = t('Vorhersage für heute und morgen');
                feld.setAttribute('aria-label', t('Wetter in {ort}: {text}, {grad} Grad. Vorhersage öffnen', {text: w.text, grad: w.temperatur}));
                feld.hidden = false;
            })
            .catch(function () { /* ohne Wetter weiter */ });
    }

    // --- Fenster mit Vorhersage für heute und morgen (Handy: von unten, Computer: unter der Kopfleiste) ---
    var vorhersage = null, vorhersageZeit = 0, wetterKnopf = null;

    function wetterFach() { return document.getElementById('dn-wetterfach'); }

    function prozent(p) {
        return p > 0 ? '<span class="dn-wf-regen">' + p + ' %</span>' : '<span class="dn-wf-regen dn-wf-leer">–</span>';
    }

    function tagKarte(titel, t, mitZeiten) {
        if (!t) return '';
        var h = '<section class="dn-wf-tag"><h3>' + titel + '</h3>'
            + '<div class="dn-wf-uebersicht">' + svg(t.icon)
            + '<div><span class="dn-wf-maxmin"><strong>' + t.max + '°</strong> / ' + t.min + '°</span>'
            + '<span class="dn-wf-lage">' + esc(t.text) + '</span></div></div>'
            + '<ul class="dn-wf-werte">'
            + '<li><i class="fa fa-tint" aria-hidden="true"></i>' + esc(t.regen > 0 ? tx('Regen bis {prozent} %', {prozent: t.regen}) : tx('Regen kaum'))
            + (t.niederschlag >= 0.1 ? ', ' + esc(tx('{menge} l/m²', {menge: String(t.niederschlag).replace('.', dn.dezimal || ',')})) : '') + '</li>'
            + '<li><i class="fa fa-flag-o" aria-hidden="true"></i>' + esc(tx('Wind bis {wind} km/h', {wind: t.wind}))
            + (t.boeen >= 40 ? ', ' + esc(tx('Böen {boeen} km/h', {boeen: t.boeen})) : '') + '</li>'
            + (t.aufgang ? '<li><i class="fa fa-sun-o" aria-hidden="true"></i>' + esc(tx('{von} – {bis} Uhr', {von: t.aufgang, bis: t.untergang})) + '</li>' : '')
            + '</ul>';
        if (mitZeiten && t.zeiten.length) {
            h += '<ul class="dn-wf-zeiten">' + t.zeiten.map(function (z) {
                return '<li title="' + esc(z.text) + '"><span class="dn-wf-zeit">' + esc(z.name) + '</span>' + svg(z.icon)
                    + '<strong>' + z.temperatur + '°</strong>' + prozent(z.regen) + '</li>';
            }).join('') + '</ul>';
        }
        return h + '</section>';
    }

    function wetterZeigen(d) {
        var morgen = new Date();
        morgen.setDate(morgen.getDate() + 1);
        var h = '';
        if (aktuell) {
            h += '<div class="dn-wf-jetzt">' + svg(aktuell.icon) + '<span class="dn-wf-grad">' + aktuell.temperatur + '°</span>'
                + '<span><strong>' + esc(aktuell.text) + '</strong><small>'
                + esc(aktuell.zeit ? t('Gemessen in {station} um {zeit} Uhr', {station: aktuell.station, zeit: aktuell.zeit})
                    : t('Gemessen in {station}', {station: aktuell.station})) + '</small></span></div>';
        }
        if (d.warnungen && d.warnungen.length) {
            h += d.warnungen.map(function (w) {
                return '<details class="dn-wf-warnung dn-wf-' + esc(w.stufe) + '"><summary><i class="fa fa-exclamation-triangle" aria-hidden="true"></i>'
                    + '<span><strong>' + esc(w.titel) + '</strong><small>' + esc(w.bis ? t('{von} bis {bis} Uhr', {von: w.von, bis: w.bis})
                        : t('{von} Uhr', {von: w.von})) + '</small></span></summary>'
                    + '<p>' + esc(w.text) + '</p></details>';
            }).join('');
        } else if (d.warnungen) {
            h += '<p class="dn-wf-ruhig"><i class="fa fa-check-circle" aria-hidden="true"></i>' + esc(t('Keine Wetterwarnungen für {ort}')) + '</p>';
        }
        h += tagKarte(esc(t('Heute')), d.heute, false);
        if (d.stunden.length) {
            h += '<ul class="dn-wf-stunden" aria-label="' + esc(t('Stündliche Vorhersage')) + '">' + d.stunden.map(function (s) {
                return '<li title="' + esc(s.text) + '"><span class="dn-wf-zeit">' + esc(s.zeit) + '</span>' + svg(s.icon)
                    + '<strong>' + s.temperatur + '°</strong>' + prozent(s.regen) + '</li>';
            }).join('') + '</ul>';
        }
        h += tagKarte(esc(t('Morgen, {datum}', {datum: datum(morgen, true)})), d.morgen, true);
        h += '<p class="dn-wf-quelle">' + esc(t('Vorhersage und Warnungen: Deutscher Wetterdienst (über Bright Sky), Stand {zeit} Uhr. Prozentwerte: Regenwahrscheinlichkeit.', {zeit: d.stand}))
            + '</p>';
        return h;
    }

    function wetterFenster(auf) {
        var f = wetterFach();
        if (!f) return;
        f.hidden = !auf;
        document.documentElement.classList.toggle('dn-wetter-offen', auf);
        if (wetterKnopf) wetterKnopf.setAttribute('aria-expanded', auf ? 'true' : 'false');
        if (!auf) {
            if (wetterKnopf && document.contains(wetterKnopf)) wetterKnopf.focus({preventScroll: true});
            return;
        }
        f.querySelector('.dn-mehr-zu').focus({preventScroll: true});
        var inhalt = f.querySelector('.dn-wf-inhalt');
        if (vorhersage && Date.now() - vorhersageZeit < 15 * 60 * 1000) {
            inhalt.innerHTML = wetterZeigen(vorhersage);
            return;
        }
        var vorlage = document.getElementById('dn-hero-vorlage');
        inhalt.innerHTML = '<p class="dn-wf-hinweis"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> ' + esc(t('Vorhersage wird geladen …')) + '</p>';
        fetch(vorlage.getAttribute('data-vorhersage-url'), {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.fehler) throw new Error();
                vorhersage = d;
                vorhersageZeit = Date.now();
                inhalt.innerHTML = wetterZeigen(d);
            })
            .catch(function () {
                inhalt.innerHTML = '<p class="dn-wf-hinweis">' + esc(t('Die Vorhersage ist gerade nicht erreichbar. Bitte später noch einmal versuchen.')) + '</p>';
            });
    }

    document.addEventListener('click', function (e) {
        var knopf = e.target.closest('.dn-wetter');
        if (knopf) {
            wetterKnopf = knopf;
            wetterFenster(true);
        } else if (e.target.closest('[data-dn-wetter-zu]')) {
            wetterFenster(false);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && wetterFach() && !wetterFach().hidden) wetterFenster(false);
    });

    // Gäste: Hinweis in der Begrüßungskarte einklappbar, Zustand bleibt im Browser gespeichert
    function klappe(karte) {
        var knopf = karte && karte.querySelector('.dn-hero-klapp');
        if (!knopf) return;
        function setzen(zu) {
            karte.classList.toggle('dn-hero-zu', zu);
            knopf.setAttribute('aria-expanded', zu ? 'false' : 'true');
            var text = zu ? t('Hinweis aufklappen') : t('Hinweis einklappen');
            knopf.setAttribute('aria-label', text);
            knopf.title = text;
        }
        var zu = false;
        try { zu = localStorage.getItem('dn-hero-zu') === '1'; } catch (e) { /* ohne Speicher */ }
        setzen(zu);
        knopf.addEventListener('click', function () {
            zu = !zu;
            setzen(zu);
            try { localStorage.setItem('dn-hero-zu', zu ? '1' : '0'); } catch (e) { /* ohne Speicher */ }
        });
    }

    // --- Handy/Tablet: Kästen der Seitenleiste (Notdienste, Spritpreise, Termine) stehen sonst unter dem Stream ---
    // Lasche mit Pfeil am rechten Rand, das Fach fährt von rechts herein; die Kästen wandern hinein und danach zurück
    var kastenKnopf = null, kastenLeiste = null, kastenZu = null;

    function kastenFach() { return document.getElementById('dn-kastenfach'); }

    function kastenFenster(auf, sofort) {
        var f = kastenFach();
        if (!f) return;
        var inhalt = f.querySelector('.dn-kf-inhalt');
        clearTimeout(kastenZu);
        if (auf) {
            if (kastenLeiste) kastenLeiste.querySelectorAll(':scope > .panel').forEach(function (p) { inhalt.appendChild(p); });
            f.hidden = false;
            f.offsetWidth; // Startlage übernehmen, damit das Hereinfahren animiert
            f.classList.add('dn-kf-auf');
            f.querySelector('.dn-mehr-zu').focus({preventScroll: true});
        } else {
            f.classList.remove('dn-kf-auf');
            kastenZu = setTimeout(function () {
                f.hidden = true;
                var zurueck = kastenLeiste && document.contains(kastenLeiste);
                Array.prototype.slice.call(inhalt.children).forEach(function (p) {
                    if (zurueck) kastenLeiste.appendChild(p); else p.remove();
                });
            }, sofort ? 0 : 280);
            if (kastenKnopf && document.contains(kastenKnopf)) kastenKnopf.focus({preventScroll: true});
        }
        document.documentElement.classList.toggle('dn-kasten-offen', auf);
        if (kastenKnopf) kastenKnopf.setAttribute('aria-expanded', auf ? 'true' : 'false');
    }

    function kaesten() {
        var leiste = document.querySelector('#layout-content .layout-sidebar-container');
        if (!leiste || !leiste.querySelector(':scope > .panel')) return false;
        var knopf = document.createElement('button');
        knopf.type = 'button';
        knopf.className = 'dn-kasten-lasche';
        knopf.setAttribute('aria-haspopup', 'dialog');
        knopf.setAttribute('aria-expanded', 'false');
        knopf.setAttribute('aria-controls', 'dn-kastenfach');
        knopf.setAttribute('aria-label', t('Notdienste, Öffnungszeiten, Spritpreise und Termine'));
        knopf.title = t('Notdienste, Öffnungszeiten, Spritpreise und Termine');
        knopf.innerHTML = '<i class="fa fa-chevron-left" aria-hidden="true"></i>';
        document.body.appendChild(knopf);
        kastenKnopf = knopf;
        kastenLeiste = leiste;
        return true;
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('.dn-kasten-lasche')) {
            kastenFenster(true);
        } else if (e.target.closest('[data-dn-kasten-zu]')) {
            kastenFenster(false);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && kastenFach() && !kastenFach().hidden) kastenFenster(false);
    });

    // Nach rechts wischen schließt das Fach
    var wischX = null, wischY = 0;
    document.addEventListener('touchstart', function (e) {
        wischX = e.target.closest('#dn-kastenfach') ? e.touches[0].clientX : null;
        wischY = e.touches[0].clientY;
    }, {passive: true});
    document.addEventListener('touchend', function (e) {
        if (wischX === null) return;
        var dx = e.changedTouches[0].clientX - wischX, dy = Math.abs(e.changedTouches[0].clientY - wischY);
        if (dx > 70 && dx > 2 * dy) kastenFenster(false);
        wischX = null;
    }, {passive: true});

    // Nach links wischen öffnet auf der Startseite unser Fach – wie ein Tipp auf die Lasche.
    // Der Kern (humhub.ui.view, „swiped-left“ an document) schöbe sonst die ganze Seitenleiste bildschirmfüllend herein;
    // das Ereignis wird darum schon an window (Capture) abgefangen.
    var zuletztGescrollt = 0;
    window.addEventListener('scroll', function () { zuletztGescrollt = Date.now(); }, true);
    window.addEventListener('swiped-left', function (e) {
        // Lasche ist position: fixed – offsetParent wäre in Chrome/Safari immer null, darum über die Anzeige prüfen
        if (!kastenKnopf || !document.contains(kastenKnopf) || getComputedStyle(kastenKnopf).display === 'none') return; // nicht Startseite/Handy: Kern
        e.stopPropagation();
        var f = kastenFach();
        if (!f || !f.hidden || document.body.classList.contains('modal-open')) return;
        if (Date.now() - zuletztGescrollt < 400) return; // senkrechtes Scrollen, kein Wischen
        var el = e.target && e.target.closest ? e.target : null;
        if (el && el.closest('[data-menu-id], .dn-mehr, .leaflet-container, input, textarea')) return;
        for (; el && el !== document.body; el = el.parentElement) { // seitlich scrollende Leisten (z. B. Stundenwetter)
            if (el.scrollWidth > el.clientWidth + 2 && /auto|scroll/.test(getComputedStyle(el).overflowX)) return;
        }
        kastenFenster(true);
    }, true);

    function einsetzen() {
        var vorlage = document.getElementById('dn-hero-vorlage');
        var ziel = document.querySelector('#layout-content .layout-content-container');
        var startseite = /^\/(dashboard(\/dashboard)?)?\/?$/.test(location.pathname);
        if (kastenFach() && !kastenFach().hidden) kastenFenster(false, true); // PJAX-Wechsel bei offenem Fach
        if (!startseite) {
            document.documentElement.classList.remove('dn-kasten-start');
            if (kastenKnopf) kastenKnopf.remove();
            kastenKnopf = kastenLeiste = null;
        }
        if (!vorlage || !ziel || !startseite || ziel.querySelector('.dn-hero')) return;

        var teil = vorlage.content.cloneNode(true);
        var jetzt = new Date();
        teil.querySelector('.dn-hero-datum').textContent = datum(jetzt, false);
        var g = teil.querySelector('.dn-hero-gruss'); // fehlt bei Gästen
        if (g) g.textContent = gruss(jetzt.getHours());
        ziel.insertBefore(teil, ziel.firstChild);
        klappe(ziel.querySelector('.dn-hero'));
        if (kastenKnopf) kastenKnopf.remove();
        document.documentElement.classList.toggle('dn-kasten-start', kaesten());
        wetter(ziel.querySelector('.dn-hero'), vorlage.getAttribute('data-wetter-url'));
        termine(ziel.querySelector('.dn-hero'), vorlage.getAttribute('data-termine-url'));
    }

    // --- „Was steht an?“: Termine direkt unter der Begrüßungskarte (fertiges HTML vom Server) ---
    function termine(karte, url) {
        if (!karte || !url) return;
        fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.html || !karte.isConnected || karte.parentNode.querySelector('.dn-termine')) return;
                var teil = document.createElement('section');
                teil.className = 'dn-termine';
                teil.setAttribute('aria-label', t('Was steht an?'));
                teil.innerHTML = d.html;
                // unter „Übersicht anpassen“ (Modul uebersicht), sonst direkt unter die Karte
                var anpassen = karte.parentNode.querySelector(':scope > .uebersicht-anpassen');
                var davor = anpassen || karte;
                davor.parentNode.insertBefore(teil, davor.nextSibling);
            })
            .catch(function () { /* ohne Termine weiter */ });
    }

    // --- Fach „Mehr“ (Handy: von unten, Computer: unter der Kopfleiste) ---
    function fach() { return document.getElementById('dn-mehr'); }
    var mehrKnopf = null; // Knopf, der das Fach geöffnet hat: bekommt beim Schließen den Fokus zurück (2.4.3)

    function mehr(auf) {
        var f = fach();
        if (!f) return;
        var fokusImFach = f.contains(document.activeElement);
        f.hidden = !auf;
        document.documentElement.classList.toggle('dn-mehr-offen', auf);
        document.querySelectorAll('[data-dn-mehr]').forEach(function (a) { a.setAttribute('aria-expanded', auf ? 'true' : 'false'); });
        if (auf) {
            var erstes = f.querySelector('.dn-ziel:not([hidden])');
            if (erstes) erstes.focus({preventScroll: true});
        } else if (fokusImFach) {
            var knopf = mehrKnopf && mehrKnopf.offsetParent !== null ? mehrKnopf
                : Array.prototype.filter.call(document.querySelectorAll('[data-dn-mehr]'), function (a) { return a.offsetParent !== null; })[0];
            if (knopf) knopf.focus({preventScroll: true});
        }
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-dn-mehr]')) {
            mehrKnopf = e.target.closest('[data-dn-mehr]');
            e.preventDefault();
            e.stopPropagation();
            mehr(fach() && fach().hidden);
            return;
        }
        var uffi = e.target.closest('[data-dn-uffi]');
        var fab = document.getElementById('ki-fab');
        if (uffi && fab) { // Uffi (Fach oder Leiste) im Chatfenster öffnen statt auf die Chat-Seite
            e.preventDefault();
            e.stopPropagation();
            if (fach() && !fach().hidden) mehr(false);
            fab.click();
            return;
        }
        var f = fach();
        if (!f || f.hidden) return;
        if (e.target.closest('[data-dn-zu]') || e.target.closest('.dn-mehr a[href]')) mehr(false);
    }, true);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && fach() && !fach().hidden) mehr(false);
    });

    // --- Leiste: Auswahl der Person, so viele Kacheln wie Platz ist, der Rest vorn unter „Mehr“ ---
    // Ersetzt das Auslagern des Clean-Themes (cleanTheme.topNavigation), das die letzten Punkte – auch „Mehr“ – in ein
    // eigenes „Menü“ schiebt: ohne die Klasse top-menu-item findet es nichts zum Verschieben.
    var nav = document.getElementById('top-menu-nav');
    var ziele = document.querySelector('.dn-mehr-ziele');
    var mehrLi = nav && nav.querySelector(':scope > li > a[data-dn-mehr]');
    mehrLi = mehrLi && mehrLi.parentNode;
    var gespeichert = null; // [Leiste, Mehr] laut Server
    var jetzt = null;       // was gerade gezeigt wird (auf „Navigationsleiste anpassen“ auch Ungespeichertes)
    var ausgelagert = [];   // Ziele der Leiste ohne Platz

    function kachel(id) { return ziele.querySelector('[data-dn-ziel="' + id + '"]'); }
    function reiter(id) {
        var a = nav.querySelector(':scope > li > a[data-dn-ziel="' + id + '"]');
        return a ? a.parentNode : null;
    }

    function reiterNeu(id) {
        var k = kachel(id), li = document.createElement('li'), a = document.createElement('a');
        li.className = 'nav-item';
        a.className = 'nav-link';
        a.href = k.getAttribute('href');
        a.setAttribute('data-dn-ziel', id);
        if (k.hasAttribute('data-dn-uffi')) a.setAttribute('data-dn-uffi', '1');
        a.innerHTML = k.querySelector('.dn-ziel-icon').innerHTML;
        a.appendChild(document.createElement('br'));
        a.appendChild(document.createTextNode(k.querySelector('.dn-ziel-text').textContent.trim()));
        li.appendChild(a);
        return li;
    }

    function ordnen(leiste, mehrIds) {
        if (!jetzt) return;
        leiste = leiste.filter(kachel);
        mehrIds = mehrIds.filter(kachel);
        nav.querySelectorAll(':scope > li > a[data-dn-ziel]').forEach(function (a) {
            if (leiste.indexOf(a.getAttribute('data-dn-ziel')) === -1) a.parentNode.remove();
        });
        leiste.forEach(function (id) { nav.insertBefore(reiter(id) || reiterNeu(id), mehrLi); });
        leiste.concat(mehrIds).reverse().forEach(function (id) { ziele.insertBefore(kachel(id), ziele.firstChild); });
        jetzt = [leiste, mehrIds];
        einpassen();
    }

    function einpassen() {
        if (!jetzt) return;
        var lis = jetzt[0].map(reiter).filter(Boolean);
        lis.forEach(function (li) { li.classList.remove('dn-raus'); });
        // Messen mit Umbruch und natürlicher Breite, alles ohne Zwischenbild: „Mehr“ in der ersten Zeile = alles passt
        nav.classList.remove('flex-nowrap', 'overflow-visible');
        nav.classList.add('dn-messen');
        var erster = Array.prototype.filter.call(nav.children, function (li) { return li.getClientRects().length; })[0];
        var raus = [];
        while (erster && lis.length && mehrLi.getBoundingClientRect().top - erster.getBoundingClientRect().top > 4) {
            var li = lis.pop();
            li.classList.add('dn-raus');
            raus.unshift(li.firstElementChild.getAttribute('data-dn-ziel'));
        }
        nav.classList.remove('dn-messen');
        nav.classList.add('flex-nowrap', 'overflow-visible');
        jetzt[0].forEach(function (id) { kachel(id).hidden = raus.indexOf(id) === -1; });
        jetzt[1].forEach(function (id) { kachel(id).hidden = false; });
        // Seite eines ausgelagerten Ziels: „Mehr“ hervorheben
        var aktiv = raus.some(function (id) { return reiter(id).firstElementChild.classList.contains('active'); });
        if (aktiv) mehrLi.firstElementChild.classList.add('active');
        else if (mehrLi.dnAktiv) mehrLi.firstElementChild.classList.remove('active');
        mehrLi.dnAktiv = aktiv;
        ausgelagert = raus;
        document.dispatchEvent(new CustomEvent('dn-leiste'));
    }

    if (nav && ziele && mehrLi) {
        nav.querySelectorAll('.top-menu-item').forEach(function (li) { li.classList.remove('top-menu-item'); });
        gespeichert = [JSON.parse(ziele.dataset.leiste), JSON.parse(ziele.dataset.mehr)];
        jetzt = gespeichert.slice();
        einpassen();
        var warten;
        window.addEventListener('resize', function () { clearTimeout(warten); warten = setTimeout(einpassen, 100); });
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(einpassen); // Schrift ändert die Breiten
        window.dnLeiste = {ordnen: ordnen, raus: function () { return ausgelagert.slice(); }};
        // „Navigationsleiste anpassen“ ohne Speichern verlassen (PJAX): wieder wie gespeichert
        if (window.jQuery) jQuery(document).on('humhub:ready', function () {
            if (!document.getElementById('dn-leiste-form') && JSON.stringify(jetzt) !== JSON.stringify(gespeichert)) ordnen(gespeichert[0], gespeichert[1]);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', einsetzen);
    } else {
        einsetzen();
    }
    // HumHub meldet jeden PJAX-Seitenwechsel
    if (window.jQuery) jQuery(document).on('humhub:ready', einsetzen);
})();
