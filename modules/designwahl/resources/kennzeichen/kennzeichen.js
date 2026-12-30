/**
 * Zahl am Symbol der Web-App (PWA auf dem Startbildschirm): ungesehene Meldungen + ungelesene Unterhaltungen,
 * so wie HumHub sie auch im Fenstertitel zählt. Hier nur bei geöffneter Seite (Lesen senkt die Zahl);
 * bei geschlossener Web-App setzt der Service Worker die Zahl mit jedem Push (Events::onServiceWorkerInit).
 * Beim Zurückkehren in die offene Web-App kommen beide Zähler frisch vom Server (KennzeichenController),
 * denn gelesen wurde vielleicht auf einem anderen Gerät.
 */
(function () {
    if (!navigator.setAppBadge || !window.humhub || !window.jQuery) {
        return;
    }

    var aenderungen = 0; // Zähler auf der Seite geändert? Dann ist eine noch laufende Abfrage veraltet
    var laeuft = false;

    function setzen(meldungen) {
        var anzahl = parseInt(meldungen, 10) || 0;
        var mail = humhub.modules.mail && humhub.modules.mail.notification;
        if (mail && mail.getNewMessageCount) {
            anzahl += parseInt(mail.getNewMessageCount(), 10) || 0;
        }
        (anzahl > 0 ? navigator.setAppBadge(anzahl) : navigator.clearAppBadge()).catch(function () {});
    }

    function ausOberflaeche() {
        setzen(jQuery('#notification_widget').data('notification-count'));
    }

    function uebernehmen(stand) {
        var glocke = humhub.modules.notification && humhub.modules.notification.menu;
        var mail = humhub.modules.mail && humhub.modules.mail.notification;
        if (glocke && glocke.updateCount) {
            glocke.updateCount(stand.meldungen);
        }
        if (mail && mail.setMailMessageCount) {
            mail.setMailMessageCount(stand.unterhaltungen);
        }
        setzen(stand.meldungen); // auch bei unveränderter Seite: Ein Push kann die Zahl am Symbol inzwischen gesetzt haben
    }

    function auffrischen() {
        var url = humhub.modules.config.get('designwahl.kennzeichen', 'url');
        if (laeuft || document.hidden || !url) {
            return;
        }
        laeuft = true;
        var vorher = aenderungen;
        fetch(url, {
            credentials: 'same-origin', cache: 'no-store',
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
        }).then(function (antwort) {
            return antwort.ok ? antwort.json() : null;
        }).then(function (stand) {
            if (stand && typeof stand.meldungen === 'number' && typeof stand.unterhaltungen === 'number' && vorher === aenderungen) {
                uebernehmen(stand);
            }
        }).catch(function () { // offline oder abgemeldet: Zahl bleibt, der nächste Aufruf holt es nach
        }).then(function () {
            laeuft = false;
        });
    }

    var ereignis = humhub.require('event');
    ereignis.on('humhub:ready', ausOberflaeche);
    // Das Ereignis kommt, bevor HumHub den neuen Wert in der Glocke ablegt – deshalb den mitgelieferten nehmen
    ereignis.on('humhub:notification:updateCount', function (evt, anzahl) {
        aenderungen++;
        setzen(anzahl);
    });
    ereignis.on('humhub:modules:notification:UpdateTitleNotificationCount', function () {
        aenderungen++;
        ausOberflaeche();
    });

    document.addEventListener('visibilitychange', auffrischen);
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            auffrischen();
        }
    });
})();
