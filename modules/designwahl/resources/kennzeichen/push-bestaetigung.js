/**
 * Push im Browser erst dann als eingerichtet behandeln, wenn der Server das Speichern bestätigt (success: true).
 * fcm-push prüft nur den HTTP-Status, merkt sich das Gerät sonst 24 Stunden als angemeldet und meldet „gespeichert“.
 * Ersetzt sendTokenToServer des Moduls firebase (fcm-push 2.3.6, humhub.firebase.js); das Modul selbst bleibt unverändert.
 */
(function () {
    var firebase = window.humhub && humhub.modules && humhub.modules.firebase;
    if (!firebase || !firebase.sendTokenToServer || !window.jQuery) {
        return;
    }

    firebase.sendTokenToServer = function (token) {
        var modul = this;
        if (modul.isTokenSentToServer(token)) {
            return Promise.resolve(token);
        }
        return new Promise(function (fertig, fehler) {
            jQuery.ajax({
                method: 'POST',
                url: modul.tokenUpdateUrl(),
                data: {token: token},
                success: function (antwort) {
                    if (!antwort || antwort.success !== true) {
                        fehler(new Error('The server did not confirm the registration.'));
                        return;
                    }
                    modul.setTokenLocalStore(token);
                    fertig(antwort);
                },
                error: function (xhr, status, meldung) {
                    fehler(new Error(meldung || status));
                }
            });
        });
    };
})();
