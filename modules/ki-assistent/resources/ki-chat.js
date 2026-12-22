/**
 * Chat-Logik des KI-Assistenten, genutzt von der Chat-Seite und vom Chatfenster unten rechts (FloatingChat).
 * kiChat(root, opts) sucht in root: .ki-messages, .ki-form, .ki-input, .ki-reset
 * opts: askUrl, feedbackUrl, storageKey (Verlauf in sessionStorage – bleibt beim Seitenwechsel erhalten,
 * endet mit dem Tab), pageScroll (Handy-Chat-Seite: die Seite scrollt statt der Nachrichtenliste),
 * onAsk(), onUsage(usage)
 */
window.kiChat = function (root, opts) {
    // Übersetzungen vom Server (FloatingChat::texteRegistrieren, window.kiChatText), Schlüssel = deutscher Text
    function t(text) { return (window.kiChatText && window.kiChatText[text]) || text; }
    var box = root.querySelector('.ki-messages');
    var input = root.querySelector('.ki-input');
    var form = root.querySelector('.ki-form');
    var history = [];
    var log = []; // angezeigte Nachrichten zum Wiederherstellen: {role, text, cards}

    function touchDevice() {
        return window.matchMedia('(max-width: 767px), (hover: none) and (pointer: coarse)').matches;
    }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }

    // Links auf die Plattform im selben Fenster öffnen (bleibt in der App), fremde in neuem Tab
    function linkAttrs(url) {
        return url.indexOf(location.origin + '/') === 0 || /^\/(?!\/)/.test(url) ? '' : ' target="_blank" rel="noopener"';
    }

    // Links nur zu vertrauten Seiten klickbar (Liste vom Server: window.kiChatDomains), alle anderen bleiben Text
    function erlaubt(url) {
        var host;
        try { host = new URL(url.replace(/&amp;/g, '&')).hostname.toLowerCase(); } catch (e) { return false; }
        if (host === location.hostname) return true;
        return (window.kiChatDomains || []).some(function (d) { return host === d || host.slice(-(d.length + 1)) === '.' + d; });
    }

    // Kleines, sicheres Markdown: erst alles escapen, dann nur Links (http/https, vertraute Seiten), fett und Listen
    function render(text) {
        return esc(text).split('\n').map(function (line) {
            line = line.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, function (m, label, url) {
                return erlaubt(url) ? '<a href="' + url + '"' + linkAttrs(url) + '>' + label + '</a>' : label + ' (' + url + ')';
            }).replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (m, pre, url) {
                return erlaubt(url) ? pre + '<a href="' + url + '"' + linkAttrs(url) + '>' + url + '</a>' : m;
            }).replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
                .replace(/`([^`]+)`/g, '<code>$1</code>');
            if (/^#{1,4} /.test(line)) return '<strong>' + line.replace(/^#{1,4} /, '') + '</strong>';
            return /^\s*[-*] /.test(line) ? line.match(/^\s*/)[0].replace(/ /g, '&nbsp;') + '&bull; ' + line.replace(/^\s*[-*] /, '') : line;
        }).join('<br>');
    }

    // Karten aus Aktionen: Knöpfe zu vorausgefülltem Formular, Kalenderdatei, PDF-Download
    function cards(list) {
        return (list || []).map(function (c) {
            var html = '<div class="ki-card"><strong><i class="fa fa-' + esc(c.icon || 'bolt') + '"></i> ' + esc(c.titel) + '</strong>';
            (c.zeilen || []).forEach(function (z) { html += '<br><small>' + esc(z) + '</small>'; });
            var buttons = c.knoepfe || (c.url ? [{text: c.knopf, url: c.url}] : []);
            html += '<div>';
            buttons.forEach(function (b, i) {
                if (!/^\/(?!\/)|^https:\/\//.test(b.url)) return; // „//fremd.example“ wäre ein fremder Link
                html += '<a class="btn btn-sm ' + (i === 0 ? 'btn-primary' : 'btn-light') + '" href="' + esc(b.url) + '"'
                    + (c.typ === 'download' ? ' download' : ' target="_blank" rel="noopener"') + '>' + esc(b.text) + '</a>';
            });
            return html + '</div></div>';
        }).join('');
    }

    // 👍/👎: speichert Frage und Antwort ohne Konto, bei 👎 optional mit Kommentar
    function rating(question, answer) {
        var wrap = document.createElement('div');
        wrap.className = 'ki-rate';
        wrap.innerHTML = '<a href="#" data-r="1" title="' + esc(t('Hilfreich')) + '">👍</a><a href="#" data-r="-1" title="' + esc(t('Nicht hilfreich')) + '">👎</a>';
        function send(r, comment) {
            var data = new FormData();
            data.append('bewertung', r);
            data.append('frage', question);
            data.append('antwort', answer);
            data.append('kommentar', comment || '');
            data.append(yii.getCsrfParam(), yii.getCsrfToken());
            fetch(opts.feedbackUrl, {method: 'POST', body: data, credentials: 'same-origin'}).then(function () {
                wrap.textContent = t('Danke für deine Rückmeldung!');
            });
        }
        wrap.addEventListener('click', function (e) {
            var a = e.target.closest('[data-r]');
            if (!a) return;
            e.preventDefault();
            if (a.getAttribute('data-r') === '1') { send(1); return; }
            wrap.innerHTML = esc(t('Was war falsch oder hat gefehlt? (optional)'))
                + '<div class="input-group input-group-sm"><input type="text" class="form-control" maxlength="500">'
                + '<button class="btn btn-light btn-sm" type="button">' + esc(t('Senden')) + '</button></div>';
            var inp = wrap.querySelector('input');
            inp.focus();
            wrap.querySelector('button').addEventListener('click', function () { send(-1, inp.value); });
            inp.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); send(-1, inp.value); } });
        });
        return wrap;
    }

    function scrollTo(div) {
        if (opts.pageScroll && opts.pageScroll()) {
            div.scrollIntoView({block: 'start', behavior: 'smooth'});
        } else {
            box.scrollTop = box.scrollHeight;
        }
    }

    function add(role, html) {
        var div = document.createElement('div');
        div.className = 'ki-msg ki-msg-' + (role === 'user' ? 'user' : 'model');
        div.setAttribute('dir', 'auto'); // Arabisch: Antwort von rechts nach links
        div.innerHTML = html;
        box.appendChild(div);
        scrollTo(div);
        return div;
    }

    // Verlauf und angefangene Eingabe teilen sich Chatfenster und Chat-Seite (gleicher storageKey):
    // „Als Seite öffnen“ und zurück zeigt dasselbe Gespräch und denselben Entwurf.
    var laeuft = false;
    var stand = null; // zuletzt geladener/gespeicherter Verlauf als JSON (erkennt Änderungen der anderen Ansicht)
    function save() {
        if (!opts.storageKey) return;
        try {
            stand = JSON.stringify({history: history, log: log});
            sessionStorage.setItem(opts.storageKey, stand);
        } catch (e) { /* privater Modus o. Ä.: dann eben ohne Wiederherstellen */ }
    }

    function saveEntwurf() {
        if (!opts.storageKey) return;
        try { sessionStorage.setItem(opts.storageKey + '-eingabe', input.value); } catch (e) {}
    }

    // Aus sessionStorage (neu) aufbauen – beim Start und wenn die andere Ansicht inzwischen weitergeschrieben hat
    function laden() {
        if (!opts.storageKey || laeuft) return; // während eine Antwort läuft nichts umbauen
        try {
            var roh = sessionStorage.getItem(opts.storageKey) || 'null';
            if (roh !== stand) {
                stand = roh;
                var saved = JSON.parse(roh);
                box.querySelectorAll('.ki-msg').forEach(function (m) { m.remove(); });
                history = [];
                log = [];
                if (saved && Array.isArray(saved.history) && Array.isArray(saved.log)) {
                    history = saved.history;
                    log = saved.log;
                    log.forEach(function (m) {
                        add(m.role, m.role === 'user' ? esc(m.text) : render(m.text) + cards(m.cards));
                    });
                }
            }
            var entwurf = sessionStorage.getItem(opts.storageKey + '-eingabe');
            if (entwurf !== null && entwurf !== input.value) input.value = entwurf;
        } catch (e) { /* defekter Eintrag: neu beginnen */ }
    }

    laden();
    input.addEventListener('input', saveEntwurf);
    // Zurück-Taste (Seite aus dem Cache) und HumHub-Seitenwechsel ohne Neuladen (PJAX): das Chatfenster bleibt
    // dann im Speicher stehen und muss den Stand der Chat-Seite übernehmen
    window.addEventListener('pageshow', laden);
    if (window.jQuery) window.jQuery(document).on('pjax:end', laden);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var q = input.value.trim();
        if (!q) return;
        input.value = '';
        saveEntwurf();
        laeuft = true;
        input.disabled = true;
        if (opts.onAsk) opts.onAsk();
        add('user', esc(q));
        history.push({role: 'user', text: q});
        var pending = add('model', '<div class="ki-status"><em>' + esc(t('{assistent} überlegt …')) + '</em></div>');
        var data = new FormData();
        data.append('history', JSON.stringify(history));
        data.append('stream', '1');
        data.append(yii.getCsrfParam(), yii.getCsrfToken());
        // Antwort kommt als NDJSON stückweise ({text}, {status}), zuletzt die fertige Antwort ({answer, cards, …} oder {error})
        var text = '', status = '', res = null, frame = null;
        function zeigen() {
            frame = null;
            pending.innerHTML = (text ? render(text) : '') + (status || !text ? '<div class="ki-status"><em>' + esc(status || t('{assistent} überlegt …')) + '</em></div>' : '');
            if (!(opts.pageScroll && opts.pageScroll())) box.scrollTop = box.scrollHeight;
        }
        function zeile(line) {
            if (!line.trim()) return;
            var ev = JSON.parse(line);
            if (ev.text !== undefined) { text += ev.text; status = ''; }
            else if (ev.status !== undefined) { status = ev.status; }
            else { res = ev; return; }
            if (!frame) frame = setTimeout(zeigen, 40); // nicht requestAnimationFrame: läuft in Hintergrund-Tabs nicht
        }
        // Kommt 90 Sekunden lang gar nichts mehr (Funkloch, Server weg), abbrechen statt ewig „überlegt …“
        var abbruch = window.AbortController ? new AbortController() : null, wache = null;
        function lebt() {
            clearTimeout(wache);
            if (abbruch) wache = setTimeout(function () { abbruch.abort(); }, 90000);
        }
        // Bei einem Fehler die Frage zurück ins Eingabefeld, damit niemand sie neu tippen muss
        function zurueck() {
            history.pop();
            if (!input.value) { input.value = q; saveEntwurf(); }
        }
        lebt();
        fetch(opts.askUrl, {method: 'POST', body: data, credentials: 'same-origin', signal: abbruch ? abbruch.signal : undefined})
            .then(function (r) {
                if (!r.ok) throw new Error(r.status);
                if (!r.body || !window.TextDecoder) return r.text().then(function (all) { all.split('\n').forEach(zeile); });
                var reader = r.body.getReader(), decoder = new TextDecoder(), rest = '';
                return (function lesen() {
                    return reader.read().then(function (chunk) {
                        lebt();
                        rest += decoder.decode(chunk.value || new Uint8Array(), {stream: !chunk.done});
                        var lines = rest.split('\n');
                        rest = chunk.done ? '' : lines.pop();
                        lines.forEach(zeile);
                        return chunk.done ? null : lesen();
                    });
                })();
            })
            .then(function () {
                if (frame) { clearTimeout(frame); frame = null; }
                if (!res) throw new Error('unvollständig');
                if (res.error) {
                    zurueck();
                    pending.innerHTML = '<span class="text-danger">' + esc(res.error) + '</span>';
                    return;
                }
                history.push({role: 'model', text: res.answer + (res.memo ? '\n' + res.memo : '')});
                log.push({role: 'user', text: q}, {role: 'model', text: res.answer, cards: res.cards});
                save();
                pending.innerHTML = render(res.answer) + cards(res.cards);
                pending.appendChild(rating(q, res.answer));
                scrollTo(pending);
                if (res.usage && opts.onUsage) opts.onUsage(res.usage);
            })
            .catch(function () {
                if (frame) { clearTimeout(frame); frame = null; }
                if (history.length && history[history.length - 1].role === 'user') zurueck();
                pending.innerHTML = '<span class="text-danger">' + esc(t('Verbindungsfehler')) + '</span>';
            })
            .finally(function () {
                clearTimeout(wache);
                laeuft = false;
                input.disabled = false;
                // Handy/Tablet: Bildschirmtastatur nicht wieder über die Antwort legen
                if (!touchDevice()) input.focus();
            });
    });

    root.querySelector('.ki-reset').addEventListener('click', function (e) {
        e.preventDefault();
        history = [];
        log = [];
        save();
        box.querySelectorAll('.ki-msg').forEach(function (m) { m.remove(); });
        if (!touchDevice()) input.focus();
    });

    return {
        enable: function () {
            if (form) form.hidden = false; // Eingabefeld erst nach Bestätigung sichtbar (08.12.2026)
            root.querySelectorAll('.ki-form input, .ki-form button').forEach(function (el) { el.disabled = false; });
        },
        focus: function () { input.focus(); }
    };
};
