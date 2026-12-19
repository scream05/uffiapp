/**
 * Rathaus-Chat, Seite der Mitarbeitenden (views/rathauschat-team/index.php).
 * Fragt alle 4 s die Liste und das offene Gespräch ab, sendet dabei ein Lebenszeichen (Anwesenheit).
 * Neue Anfrage in der Warteschlange: Ton, Zahl im Tab-Titel und (falls erlaubt) Browser-Benachrichtigung.
 * Läuft auch nach HumHub-Seitenwechseln ohne Neuladen (PJAX) nur, solange #rct auf der Seite ist.
 */
(function () {
    function start() {
        var root = document.getElementById('rct');
        if (!root || root.dataset.bereit) return;
        root.dataset.bereit = '1';
        var urls = JSON.parse(root.dataset.urls);
        var status = root.dataset.status;
        var offenId = null, letzteId = 0, bekannteWartende = null, titel = document.title, timer = null;
        var $ = function (s) { return root.querySelector(s); };
        var STATUS = {wartend: 'wartet', aktiv: 'im Gespräch', nachricht: 'Nachricht (wartet auf Antwort)', beantwortet: 'beantwortet', geschlossen: 'beendet'};
        var SPRACHEN = {de: 'Deutsch', en: 'Englisch', uk: 'Ukrainisch', ar: 'Arabisch', tr: 'Türkisch', ru: 'Russisch'};

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
            });
        }
        // Wie im Uffi-Chat: erst escapen, dann Markdown-Links und nackte Adressen klickbar – nur zu vertrauten Seiten
        // (window.kiChatDomains), damit eingeschleuste Links von Bürgern nicht als Link erscheinen
        function erlaubt(url) {
            var host;
            try { host = new URL(url.replace(/&amp;/g, '&')).hostname.toLowerCase(); } catch (e) { return false; }
            if (host === location.hostname) return true;
            return (window.kiChatDomains || []).some(function (d) { return host === d || host.slice(-(d.length + 1)) === '.' + d; });
        }
        function render(t) {
            return esc(t).split('\n').map(function (z) {
                return z.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, function (m, l, u) {
                    return erlaubt(u) ? '<a href="' + u + '" target="_blank" rel="noopener">' + l + '</a>' : l + ' (' + u + ')';
                }).replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (m, vor, u) {
                    var rest = u.match(/[.,;:!?]+$/);
                    if (rest) u = u.slice(0, -rest[0].length);
                    return erlaubt(u) ? vor + '<a href="' + u + '" target="_blank" rel="noopener">' + u + '</a>' + (rest ? rest[0] : '') : m;
                });
            }).join('<br>').replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        }
        function post(url, daten) {
            var fd = new FormData();
            Object.keys(daten || {}).forEach(function (k) { fd.append(k, daten[k]); });
            fd.append(yii.getCsrfParam(), yii.getCsrfToken());
            return fetch(url, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) {
                if (!r.ok) throw new Error(r.status);
                return r.json();
            });
        }

        function schalter() {
            root.querySelectorAll('.rct-schalter button').forEach(function (b) {
                var an = b.dataset.status === status;
                b.classList.toggle('btn-success', an && status === 'da');
                b.classList.toggle('btn-warning', an && status === 'pause');
                b.classList.toggle('btn-light', !an);
                b.setAttribute('aria-pressed', an ? 'true' : 'false');
            });
        }
        root.querySelector('.rct-schalter').addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) return;
            post(urls.anwesenheit, {status: b.dataset.status}).then(function (d) { status = d.status; schalter(); });
            if (b.dataset.status === 'da' && window.Notification && Notification.permission === 'default') Notification.requestPermission();
        });

        function ton() {
            try {
                var ctx = new (window.AudioContext || window.webkitAudioContext)(), o = ctx.createOscillator(), g = ctx.createGain();
                o.frequency.value = 880; g.gain.value = 0.08; o.connect(g); g.connect(ctx.destination);
                o.start(); o.stop(ctx.currentTime + 0.25);
            } catch (e) {}
        }

        function liste() {
            return post(urls.liste).then(function (d) {
                ['wartend', 'aktiv', 'nachricht', 'beantwortet'].forEach(function (k) {
                    var ul = root.querySelector('[data-liste="' + k + '"]');
                    var zahl = root.querySelector('[data-zahl="' + k + '"]');
                    if (zahl) zahl.textContent = d[k].length;
                    ul.innerHTML = d[k].length ? d[k].map(function (g) {
                        return '<li><button type="button" data-id="' + g.id + '" class="' + (g.id === offenId ? 'aktiv ' : '') + (g.offen ? 'offen' : '') + '">'
                            + '<span class="rct-zeile1"><strong>' + esc(g.name) + '</strong>'
                            + (g.buerger_da ? ' <i class="fa fa-circle text-success" title="Bürger ist im Chat"></i>' : '')
                            + '<span class="text-muted"> · ' + esc(g.seit) + '</span></span>'
                            + '<span class="rct-zeile2 small text-muted">' + esc(g.stelle) + (g.sprache !== 'de' ? ' · ' + esc(SPRACHEN[g.sprache] || g.sprache) : '')
                            + (g.mitarbeiter ? ' · ' + esc(g.mitarbeiter) : '') + '</span>'
                            + '<span class="rct-vorschau small" dir="auto">' + esc(g.vorschau) + '</span></button></li>';
                    }).join('') : '<li class="text-muted small">–</li>';
                });
                // Neue Wartende: Ton, Titel, Benachrichtigung (nur wenn „Ich bin da“)
                var ids = d.wartend.map(function (g) { return g.id; });
                var neu = bekannteWartende ? ids.filter(function (i) { return bekannteWartende.indexOf(i) < 0; }) : [];
                bekannteWartende = ids;
                var offen = d.wartend.length + d.nachricht.filter(function (g) { return g.offen; }).length;
                document.title = (d.wartend.length ? '(' + d.wartend.length + ') ' : '') + titel;
                if (neu.length && status === 'da') {
                    ton();
                    if (window.Notification && Notification.permission === 'granted' && document.hidden) {
                        new Notification('Rathaus-Chat', {body: 'Neue Anfrage in der Warteschlange'});
                    }
                }
                root.dataset.offen = offen;
            });
        }

        root.querySelector('.rct-listen').addEventListener('click', function (e) {
            var b = e.target.closest('button[data-id]');
            if (!b) return;
            oeffnen(parseInt(b.dataset.id, 10));
        });

        function zeigeNachricht(n) {
            var div = document.createElement('div');
            if (n.von === 'system') {
                var teil = n.text.split('|');
                var t = {angenommen: 'Angenommen von ' + (teil[1] || ''), niemand: 'Niemand war da – als Nachricht abgelegt',
                    beendet: 'Beendet' + (teil[1] === 'buerger' ? ' (vom Bürger)' : teil[1] === 'zeit' ? ' (keine Aktivität)' : '')}[teil[0]] || teil[0];
                div.className = 'rct-system';
                div.textContent = t + ' · ' + n.zeit;
            } else {
                div.className = 'rct-msg rct-' + n.von;
                div.setAttribute('dir', 'auto');
                var wer = {buerger: 'Bürger', team: n.name || 'Rathaus', ki: (window.rathauschatTeamAssistent || 'Uffi') + ' (automatisch, KI)'}[n.von];
                div.innerHTML = '<small>' + esc(wer) + ' · ' + esc(n.zeit) + '</small>' + render(n.text);
            }
            $('.rct-nachrichten').appendChild(div);
        }

        function gespraech(neu) {
            if (offenId === null) return Promise.resolve();
            var id = offenId;
            return post(urls.oeffnen, {id: id, seit: neu ? 0 : letzteId}).then(function (d) {
                if (id !== offenId) return;
                if (neu) $('.rct-nachrichten').innerHTML = '';
                $('.rct-gname').textContent = d.name;
                $('.rct-gstelle').textContent = '· ' + d.stelle;
                $('.rct-gstatus').textContent = (STATUS[d.status] || d.status) + (d.mitarbeiter ? ' · ' + d.mitarbeiter : '')
                    + (d.sprache !== 'de' ? ' · schreibt ' + (SPRACHEN[d.sprache] || d.sprache) : '')
                    + (d.buerger_da ? ' · Bürger ist im Chat' : (d.mail ? ' · nicht im Chat, Antwort geht per E-Mail' : ' · nicht im Chat, keine E-Mail – Antwort sieht er beim nächsten Öffnen'))
                    + (d.ki ? '' : ' · ohne KI-Einwilligung');
                $('.rct-annehmen').hidden = d.status === 'geschlossen' || (d.status === 'aktiv' && d.meins);
                $('.rct-beenden').hidden = d.status === 'geschlossen';
                $('.rct-vorschlag').disabled = !d.ki || d.status === 'geschlossen';
                $('.rct-form').querySelectorAll('textarea, button[type=submit]').forEach(function (el) { el.disabled = d.status === 'geschlossen'; });
                d.nachrichten.forEach(function (n) { zeigeNachricht(n); letzteId = Math.max(letzteId, n.id); });
                if (d.nachrichten.length) $('.rct-nachrichten').scrollTop = $('.rct-nachrichten').scrollHeight;
            });
        }

        function oeffnen(id) {
            offenId = id;
            letzteId = 0;
            $('.rct-leer').hidden = true;
            $('.rct-offen').hidden = false;
            $('.rct-text').value = '';
            $('.rct-uebersetzung').hidden = true;
            $('.rct-hinweis').textContent = '';
            root.querySelectorAll('.rct-liste button').forEach(function (b) { b.classList.toggle('aktiv', parseInt(b.dataset.id, 10) === id); });
            gespraech(true);
        }

        $('.rct-annehmen').addEventListener('click', function () {
            post(urls.annehmen, {id: offenId}).then(function (d) {
                if (d.error) alert(d.error);
                gespraech(false); liste();
                $('.rct-text').focus();
            });
        });
        $('.rct-beenden').addEventListener('click', function () {
            if (!confirm('Gespräch beenden?')) return;
            post(urls.beenden, {id: offenId}).then(function () { gespraech(false); liste(); });
        });
        $('.rct-vorschlag').addEventListener('click', function () {
            var b = this;
            b.disabled = true;
            $('.rct-hinweis').textContent = 'KI schreibt einen Vorschlag …';
            post(urls.vorschlag, {id: offenId}).then(function (d) {
                if (d.error) { $('.rct-hinweis').textContent = d.error; return; }
                // Nicht-deutsche Vorschläge: unter „---“ die deutsche Übersetzung zur Kontrolle (wird nicht gesendet)
                var teile = d.text.split(/\n-{3,}\n/);
                $('.rct-text').value = teile[0].trim();
                var ue = $('.rct-uebersetzung');
                ue.hidden = teile.length < 2;
                ue.innerHTML = teile.length > 1 ? '<strong>Zur Kontrolle auf Deutsch (wird nicht gesendet):</strong><br>' + render(teile.slice(1).join('\n').trim()) : '';
                $('.rct-hinweis').textContent = 'Vorschlag der KI – bitte prüfen und anpassen.';
                $('.rct-text').focus();
            }).catch(function () { $('.rct-hinweis').textContent = 'Fehler beim Vorschlag.'; })
                .finally(function () { b.disabled = false; });
        });
        $('.rct-form').addEventListener('submit', function (e) {
            e.preventDefault();
            var text = $('.rct-text').value.trim();
            if (!text || offenId === null) return;
            post(urls.senden, {id: offenId, text: text}).then(function (d) {
                if (d.error) { alert(d.error); return; }
                $('.rct-text').value = '';
                $('.rct-uebersetzung').hidden = true;
                $('.rct-hinweis').textContent = d.status === 'beantwortet' ? 'Gesendet – der Bürger ist nicht im Chat und bekommt die Antwort per E-Mail (falls angegeben).' : '';
                gespraech(false); liste();
            });
        });
        $('.rct-text').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); $('.rct-form').requestSubmit(); }
        });

        function runde() {
            if (!document.body.contains(root)) { clearInterval(timer); document.title = titel; return; }
            liste().then(function () { return gespraech(false); }).catch(function () {});
        }
        schalter();
        runde();
        timer = setInterval(runde, 4000);
        window.addEventListener('pagehide', function () {
            var fd = new FormData();
            fd.append(yii.getCsrfParam(), yii.getCsrfToken());
            if (navigator.sendBeacon) navigator.sendBeacon(urls.abmelden, fd);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
    if (window.jQuery) window.jQuery(document).on('humhub:ready pjax:end', start);
})();
