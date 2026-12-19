/**
 * Rathaus-Chat, Seite der Bürger: Knopf „Mit dem Rathaus chatten“ im Uffi-Fenster (#ki-panel) und auf der Uffi-Seite
 * (.ki-page). Öffnet eine eigene Ansicht über dem Uffi-Gespräch: Stelle wählen, Anliegen schreiben, Warteplatz und
 * Wartezeit sehen, mit Mitarbeitenden schreiben. Ist niemand da, geht das Anliegen als Nachricht ans Rathaus und
 * Uffi antwortet sofort automatisch (wenn in die KI eingewilligt).
 * Konfiguration: window.rathauschatConfig = {urls: {lage, starten, abrufen, senden, beenden}, texte: {…}, datenschutz}
 * (widgets/RathauschatConfig.php). Gesprächsschlüssel in localStorage, damit eine spätere Antwort im selben Browser
 * ankommt; der Server kennt nur seinen Hash.
 */
(function () {
    var cfg = window.rathauschatConfig;
    if (!cfg) return;
    var KEY = 'rathauschat-token';
    function t(s, p) {
        var x = (cfg.texte && cfg.texte[s]) || s;
        Object.keys(p || {}).forEach(function (k) { x = x.split('{' + k + '}').join(p[k]); });
        return x;
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function erlaubt(url) {
        var host;
        try { host = new URL(url).hostname.toLowerCase(); } catch (e) { return false; }
        if (host === location.hostname) return true;
        return (window.kiChatDomains || []).some(function (d) { return host === d || host.slice(-(d.length + 1)) === '.' + d; });
    }
    // Wie im Uffi-Chat: erst escapen, dann Markdown-Links und nackte Adressen klickbar – nur zu vertrauten Seiten
    function verlinken(html) {
        return html.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, function (m, l, u) {
            return erlaubt(u.replace(/&amp;/g, '&')) ? '<a href="' + u + '" target="_blank" rel="noopener">' + l + '</a>' : l + ' (' + u + ')';
        }).replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (m, vor, u) {
            var rest = u.match(/[.,;:!?]+$/); // Satzzeichen am Ende gehören nicht zur Adresse
            if (rest) u = u.slice(0, -rest[0].length);
            return erlaubt(u.replace(/&amp;/g, '&')) ? vor + '<a href="' + u + '" target="_blank" rel="noopener">' + u + '</a>' + (rest ? rest[0] : '') : m;
        });
    }
    function render(text) {
        return esc(text).split('\n').map(verlinken).join('<br>').replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    }
    function token(v) {
        try {
            if (v === undefined) return localStorage.getItem(KEY);
            if (v === null) localStorage.removeItem(KEY); else localStorage.setItem(KEY, v);
        } catch (e) { return null; }
    }
    function post(url, daten) {
        var fd = new FormData();
        Object.keys(daten || {}).forEach(function (k) { fd.append(k, daten[k]); });
        fd.append(yii.getCsrfParam(), yii.getCsrfToken());
        return fetch(url, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) {
            if (r.status === 404) { var e = new Error('weg'); e.weg = true; throw e; }
            if (!r.ok) throw new Error(r.status);
            return r.json();
        });
    }

    /** Eine Ansicht je Container (Fenster bzw. Seite) */
    function einrichten(container, art) {
        if (!container || container.dataset.rcBereit) return;
        container.dataset.rcBereit = '1';
        var ansicht = document.createElement('div');
        ansicht.className = 'rc-ansicht';
        ansicht.hidden = true;
        ansicht.innerHTML = '<div class="rc-leiste"><button type="button" class="rc-zurueck"><i class="fa fa-arrow-left" aria-hidden="true"></i> '
            + esc(t('Zurück zu {assistent}')) + '</button><strong class="rc-titel"><i class="fa fa-university" aria-hidden="true"></i> '
            + esc(t('Rathaus-Chat')) + '</strong></div><div class="rc-inhalt"></div>';
        var einstieg = document.createElement('div');
        einstieg.className = 'rc-einstieg';
        einstieg.innerHTML = '<button type="button" class="btn btn-light btn-sm"><i class="fa fa-user" aria-hidden="true"></i> <span>'
            + esc(t('Mit dem Rathaus chatten')) + '</span></button>';
        if (art === 'fenster') {
            container.querySelector('.ki-panel-head').after(ansicht);
            container.querySelector('.ki-panel-foot').prepend(einstieg);
        } else {
            var body = container.querySelector('.panel-body');
            body.prepend(ansicht);
            var form = body.querySelector('.ki-form') || body.lastElementChild;
            form.before(einstieg);
        }
        var inhalt = ansicht.querySelector('.rc-inhalt');
        var zustand = null, seit = 0, timer = null, sendet = false;

        function offen() { return !ansicht.hidden && (art === 'seite' || document.body.classList.contains('ki-fab-open')); }

        function zeigen(an) {
            ansicht.hidden = !an;
            container.classList.toggle('rc-aktiv', an);
            if (an) {
                document.getElementById('ki-fab') && document.getElementById('ki-fab').classList.remove('rc-neu');
                token() ? chatAnsicht() : startAnsicht();
            } else {
                stopp();
            }
            knopfText();
        }
        function knopfText() {
            einstieg.querySelector('span').textContent = token() ? t('Zum Rathaus-Chat') : t('Mit dem Rathaus chatten');
        }
        einstieg.querySelector('button').addEventListener('click', function () { zeigen(true); });
        ansicht.querySelector('.rc-zurueck').addEventListener('click', function () { zeigen(false); });

        // ---------------- Start: Stelle, Anliegen, Lage
        function startAnsicht() {
            stopp();
            inhalt.innerHTML = '<p class="text-muted"><em>' + esc(t('Einen Moment …')) + '</em></p>';
            post(cfg.urls.lage).then(function (l) {
                var besetzt = l.besetzt;
                var lageText = besetzt
                    ? '<span class="rc-punkt rc-an"></span> ' + esc(t('Jetzt besetzt')) + ' · '
                      + esc(l.wartend ? t('{n} warten vor dir', {n: l.wartend}) : t('niemand wartet')) + ' · '
                      + esc(t('ca. {m} Min.', {m: l.minuten}))
                    : '<span class="rc-punkt"></span> ' + esc(t('Gerade ist niemand im Chat'));
                var stellen = Object.keys(l.stellen).map(function (k) {
                    return '<option value="' + esc(k) + '">' + esc(l.stellen[k]) + '</option>';
                }).join('');
                inhalt.innerHTML = '<div class="rc-lage">' + lageText + (l.oeffnung ? '<br><small>' + esc(l.oeffnung) + '</small>' : '') + '</div>'
                    + '<p class="rc-erklaerung">' + esc(besetzt ? t('Schreib direkt mit Mitarbeitenden der {ort_art}verwaltung {ort}.')
                        : t('Hinterlass deine Nachricht – das Rathaus antwortet zu den Öffnungszeiten.')
                          + (l.ki ? ' ' + t('{assistent} antwortet dir sofort automatisch, soweit er kann.') : '')) + '</p>'
                    + '<form class="rc-start">'
                    + '<label class="form-label">' + esc(t('Worum geht es?')) + '</label><select class="form-select form-control" name="stelle" required>' + stellen + '</select>'
                    + '<label class="form-label">' + esc(t('Wie dürfen wir dich ansprechen?')) + '</label><input class="form-control" name="name" maxlength="80" value="' + esc(l.name) + '" autocomplete="name">'
                    + '<label class="form-label">' + esc(t('Dein Anliegen')) + '</label><textarea class="form-control" name="text" rows="3" maxlength="2000" required dir="auto"></textarea>'
                    + (l.angemeldet ? '' : '<label class="form-label">' + esc(t('E-Mail für die Antwort (optional)')) + '</label><input class="form-control" type="email" name="email" maxlength="190" autocomplete="email">')
                    + '<p class="rc-klein">' + esc(t('Das Gespräch wird 30 Tage gespeichert. Bitte keine Ausweisnummern, Gesundheits- oder Bankdaten senden – Auskünfte aus dem Melderegister gibt es nur nach Identitätsnachweis.'))
                    + (l.ki ? ' ' + esc(t('Mitarbeitende können sich Antwortvorschläge von der KI erstellen lassen.')) : '')
                    + ' <a href="' + esc(cfg.datenschutz) + '" target="_blank" rel="noopener">' + esc(t('Datenschutz')) + '</a></p>'
                    + '<button type="submit" class="btn btn-primary">' + esc(besetzt ? t('Chat starten') : t('Nachricht senden')) + '</button>'
                    + '<div class="rc-fehler text-danger"></div></form>';
                var f = inhalt.querySelector('.rc-start');
                f.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var knopf = f.querySelector('button[type=submit]');
                    knopf.disabled = true;
                    knopf.textContent = besetzt ? t('Verbinde …') : (l.ki ? t('{assistent} schaut nach …') : t('Sende …'));
                    post(cfg.urls.starten, {stelle: f.stelle.value, name: f.name.value, text: f.text.value,
                        email: f.email ? f.email.value : '', modus: besetzt ? 'live' : 'nachricht'})
                        .then(function (d) {
                            if (d.error) { f.querySelector('.rc-fehler').textContent = d.error; knopf.disabled = false; knopf.textContent = t('Erneut versuchen'); return; }
                            token(d.token);
                            seit = 0;
                            chatAnsicht(d);
                            knopfText();
                        }).catch(function () { f.querySelector('.rc-fehler').textContent = t('Verbindungsfehler'); knopf.disabled = false; });
                });
            }).catch(function () { inhalt.innerHTML = '<p class="text-danger">' + esc(t('Verbindungsfehler')) + '</p>'; });
        }

        // ---------------- Gespräch
        function chatAnsicht(erste) {
            stopp();
            seit = 0;
            inhalt.innerHTML = '<div class="rc-status" role="status"></div><div class="rc-verlauf" role="log" aria-live="polite"></div>'
                + '<form class="rc-eingabe"><div class="input-group"><textarea class="form-control" rows="1" maxlength="2000" dir="auto" aria-label="' + esc(t('Deine Nachricht')) + '" placeholder="'
                + esc(t('Deine Nachricht …')) + '"></textarea><button class="btn btn-primary" type="submit" aria-label="' + esc(t('Senden')) + '"><i class="fa fa-paper-plane"></i></button></div>'
                + '<div class="rc-links"><a href="#" class="rc-ende">' + esc(t('Chat beenden')) + '</a></div></form>';
            var form = inhalt.querySelector('.rc-eingabe'), feld = form.querySelector('textarea');
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var text = feld.value.trim();
                if (!text || sendet) return;
                sendet = true;
                feld.value = '';
                var warte = zustand && zustand.status !== 'aktiv' && zustand.status !== 'wartend';
                statusZeile(warte ? t('{assistent} schaut nach …') : null);
                post(cfg.urls.senden, {token: token(), text: text, seit: seit}).then(function (d) {
                    if (d.error) { feld.value = text; alert(d.error); return; }
                    verarbeiten(d);
                }).catch(fehler).finally(function () { sendet = false; });
            });
            feld.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); }
            });
            form.querySelector('.rc-ende').addEventListener('click', function (e) {
                e.preventDefault();
                if (zustand && zustand.status !== 'geschlossen' && !confirm(t('Chat wirklich beenden?'))) return;
                var tk = token();
                token(null);
                knopfText();
                if (tk && zustand && zustand.status !== 'geschlossen') post(cfg.urls.beenden, {token: tk}).catch(function () {});
                startAnsicht();
            });
            if (erste) verarbeiten(erste); else abrufen();
            timer = setInterval(function () { if (offen()) abrufen(); }, 3000);
        }

        function fehler(e) {
            if (e && e.weg) { token(null); knopfText(); startAnsicht(); return; }
            statusZeile(t('Verbindungsfehler'));
        }

        function abrufen() {
            var tk = token();
            if (!tk) return Promise.resolve();
            return post(cfg.urls.abrufen, {token: tk, seit: seit}).then(verarbeiten).catch(fehler);
        }

        function statusZeile(extra) {
            var el = inhalt.querySelector('.rc-status');
            if (!el || !zustand) return;
            var z = zustand, s;
            if (z.status === 'wartend') s = t('Du bist Nr. {p} in der Warteschlange · ca. {m} Min.', {p: z.position, m: z.minuten});
            else if (z.status === 'aktiv') s = t('{name} vom Rathaus ist für dich da.', {name: z.mitarbeiter || t('Jemand')});
            else if (z.status === 'nachricht') s = t('Deine Nachricht liegt beim Rathaus. Die Antwort kommt hierher – auch wenn du später wiederkommst.');
            else if (z.status === 'beantwortet') s = t('Das Rathaus hat geantwortet. Du kannst weiterschreiben.');
            else s = t('Das Gespräch ist beendet.');
            el.innerHTML = '<small>' + esc(z.stelle) + '</small><br>' + esc(s) + (extra ? '<br><em>' + esc(extra) + '</em>' : '');
            var form = inhalt.querySelector('.rc-eingabe');
            if (form) {
                form.querySelectorAll('textarea, button').forEach(function (x) { x.disabled = z.status === 'geschlossen'; });
                form.querySelector('.rc-ende').textContent = z.status === 'geschlossen' ? t('Neues Gespräch') : t('Chat beenden');
            }
        }

        function verarbeiten(d) {
            zustand = d;
            var verlauf = inhalt.querySelector('.rc-verlauf');
            if (!verlauf) return;
            (d.nachrichten || []).forEach(function (n) {
                if (n.id <= seit) return;
                seit = n.id;
                var div = document.createElement('div');
                if (n.von === 'system') {
                    var teil = n.text.split('|');
                    div.className = 'rc-system';
                    div.textContent = {angenommen: t('{name} hat das Gespräch übernommen.', {name: teil[1] || ''}),
                        niemand: t('Gerade ist niemand mehr im Chat. Deine Nachricht bleibt beim Rathaus.'),
                        beendet: t('Das Gespräch wurde beendet.')}[teil[0]] || '';
                } else {
                    div.className = 'ki-msg rc-msg ' + (n.von === 'buerger' ? 'ki-msg-user' : 'ki-msg-model rc-' + n.von);
                    div.setAttribute('dir', 'auto');
                    var wer = n.von === 'team' ? (n.name || t('Rathaus')) + ' · ' + t('Rathaus') : n.von === 'ki' ? t('{assistent} (KI, automatische Antwort)') : '';
                    div.innerHTML = (wer ? '<small class="rc-wer">' + esc(wer) + '</small>' : '') + render(n.text) + '<small class="rc-zeit">' + esc(n.zeit) + '</small>';
                }
                verlauf.appendChild(div);
                verlauf.scrollTop = verlauf.scrollHeight;
            });
            statusZeile();
        }

        function stopp() { if (timer) { clearInterval(timer); timer = null; } }

        knopfText();
        if (location.hash === '#rathauschat' && art === (document.querySelector('.ki-page') ? 'seite' : 'fenster')) {
            if (art === 'fenster') document.getElementById('ki-fab') && !document.body.classList.contains('ki-fab-open') && document.getElementById('ki-fab').click();
            zeigen(true);
        }
        return {zeigen: zeigen, offen: offen};
    }

    // Hintergrund: läuft ein Gespräch und ist die Ansicht zu, alle 20 s nach Antworten schauen (Punkt am Uffi-Knopf)
    var bekannt = null;
    function hintergrund() {
        var tk = token(), fab = document.getElementById('ki-fab');
        if (!tk || !fab || document.querySelector('.rc-aktiv .rc-ansicht:not([hidden])')) return;
        post(cfg.urls.abrufen, {token: tk, seit: 0, hintergrund: '1'}).then(function (d) {
            var letzte = (d.nachrichten || []).filter(function (n) { return n.von === 'team' || n.von === 'system'; }).pop();
            var id = letzte ? letzte.id : 0;
            if (bekannt !== null && id > bekannt) fab.classList.add('rc-neu');
            bekannt = id;
            if (d.status === 'geschlossen') clearInterval(hgTimer);
        }).catch(function (e) { if (e && e.weg) { token(null); clearInterval(hgTimer); } });
    }
    var hgTimer = null;

    function start() {
        einrichten(document.getElementById('ki-panel'), 'fenster');
        var seite = document.querySelector('.ki-page .panel');
        if (seite) einrichten(seite, 'seite');
        if (!hgTimer && token()) { hintergrund(); hgTimer = setInterval(hintergrund, 20000); }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
    if (window.jQuery) window.jQuery(document).on('pjax:end', start);
})();
