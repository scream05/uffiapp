# Uffni.App – Quellcode

Eigene Erweiterungen und Einrichtungsskripte der Bürgerplattform
[uffni.app](https://uffni.app) für Uffenheim,
Betreiber: Rund um Uffni e. V. (in Gründung), 97215 Uffenheim (kein Angebot der Stadt Uffenheim).

Die Plattform läuft auf der [HumHub](https://www.humhub.com) Community Edition
(offizielles Docker-Image `humhub/humhub`, Kern und Marketplace-Module unverändert).
Dieses Repository enthält ausschließlich unsere eigenen Ergänzungen und wird
nach § 13 der AGPL-3.0 veröffentlicht.

## Inhalt

| Ordner | Inhalt |
|---|---|
| `modules/abfuhr` | Abfuhr-Erinnerung (Benachrichtigung/Push am Vorabend oder Morgen) |
| `modules/designwahl` | Design „Uffi frisch“, Hauptmenü, Nur-Text-Eingabefelder, Anmeldeseite, Kommentare plattformweit aus (Schalter `kommentareErlaubt`) |
| `modules/facebook` | Übernahme der Beiträge der Facebook-Seite der Stadt (mit deren Zustimmung) |
| `modules/gewerbe` | Gewerbeverzeichnis mit Betriebsseiten, Karte, Beiträgen und Rabatt-Gutscheinen (Theken-QR) |
| `modules/ki-assistent` | KI-Assistent „Uffi“ (Claude, Anthropic) mit Stadtwissen |
| `modules/maengelmelder` | Mängelmelder mit Karte (OpenStreetMap) und Bauhof-Verwaltung per WhatsApp |
| `modules/mitteilungsblatt` | Mitteilungsblatt der Stadt: Ausgaben, Archiv, Volltextsuche |
| `modules/neuigkeiten` | Neuigkeiten-Seite (neue Funktionen, Verbesserungen, Fehlerbehebungen) und einmaliges Popup auf der Startseite |
| `modules/notdienst` | Notrufnummern und Apotheken-Notdienst |
| `modules/statistik` | Cookielose Besucherstatistik für Admins (Tages-Salz, keine IP gespeichert) |
| `modules/ausflug` | Ausflugstipps & Touren im Umkreis von 50 km (offene Daten der BayernCloud Tourismus, Lizenz je Eintrag; Abruf mit `scripts/bayerncloud.py`, eigener API-Schlüssel nötig) und Familientipps aus dem Blog „Ausflugsziele Uffenheim“ (`scripts/ausflugsziele.py`, öffentliche WordPress.com-API, Lage aus `scripts/ausflugsziele-orte.json`) |
| `modules/tanken` | Spritpreise rund um Uffenheim (Daten MTS-K über Tankerkönig, CC BY 4.0; eigener API-Schlüssel nötig) |
| `modules/vereine` | Vereinsverzeichnis mit Vorstellungsseiten und Terminen |
| `modules/verzeichnis` | Gemeinsame Basisklassen für Gewerbe- und Vereinsverzeichnis (Beiträge, Verwalter, Bilder); muss eingebunden, aber nicht aktiviert sein |
| `modules/vorschlaege` | Ideen & Vorschläge: Verbesserungsvorschläge einreichen, dafür/dagegen stimmen; Stand und Hinweis durch Admins |
| `modules/whatsapp` | Veranstaltungen aus weitergeleiteten WhatsApp-Plakaten |
| `scripts/` | Einrichtung (`run-setup.sh` + `SetupController.php`), Importe, Sicherung |
| `design/` | Theme-Anpassungen (SCSS), App-Symbol, Schrift Nunito Sans (SIL OFL) |
| `embeddings/` | Lokaler Dienst für Text-Embeddings der Stadtwissen-Suche |
| `vorleser/` | Sprachausgabe (Google Gemini oder lokal Piper) und lokale Abschrift zur Prüfung (Whisper) für die Hörfassung „Stadtrat kurz erklärt“; Stimme separat laden, siehe `vorleser/LIESMICH.md` |

## Betrieb

`compose.yml` startet HumHub, MariaDB und den Embedding-Dienst. Zugangsdaten
gehören in `.env` (Vorlage `.env.example`) und `secrets/`; beides ist nicht Teil
dieses Repositorys. Die eigenen Module werden in `/data/modules` eingehängt und mit
`/app/yii module/enable <id>` aktiviert. Abhängigkeiten per Composer (nicht im Repository):
`scripts/run-setup.sh ki-composer` (Claude-SDK) und `scripts/run-setup.sh gewerbe-composer`
(QR-Codes, bacon/bacon-qr-code, BSD-2-Clause).

Nicht enthalten sind Daten (Datenbank, Uploads, Stadtwissen), Zugangsdaten und die
Formular-PDFs der Stadt bzw. des Landkreises für den KI-Assistenten
(`modules/ki-assistent/data/formulare/*.pdf`, erhältlich auf uffenheim.de).

## Sprache im Code

Kommentare und selbst gewählte Namen (Klassen, Funktionen, Variablen) sind auf
Deutsch, zum Beispiel `Bauhof`, `speichern`, `uebernehmen` oder `onUserLoeschen`.
Englisch steht nur dort, wo Yii oder HumHub den Namen vorgeben, weil das Framework
die Stelle sonst nicht findet: `actionIndex`, `beforeSave`, `tableName`, `safeUp`,
`getAccessRules` usw. Erweitert eine eigene Klasse eine HumHub-Klasse, entstehen
Mischformen wie `BeitragController` oder `BetriebSearchProvider`.

Dafür gibt es zwei Gründe:

- **Pflege vor Ort.** Die Plattform wird von einem Uffenheimer Verein getragen und
  soll auch von Ehrenamtlichen ohne Englischkenntnisse gelesen, geprüft und
  weiterentwickelt werden können. Die Fachbegriffe im Code (Abfuhr, Mängelmelder,
  Mitteilungsblatt, Gewerbe, Verein) sind dieselben wie auf der Plattform und in
  der Stadtverwaltung.
- **Klare Abgrenzung zum HumHub-Kern.** Der Kern und die Marketplace-Module von HumHub
  sind auf Englisch geschrieben und bleiben unverändert. Was deutsch ist, stammt von
  uns. So ist auf einen Blick erkennbar, welcher Code unser eigener ist und welcher
  von HumHub stammt. Das gilt für Fehlersuche, Updates und die Pflichten aus der
  AGPL gleichermaßen.

Die Bildschirmtexte sind auf Deutsch im Code (`Yii::t(…, 'Erinnerung einrichten')`)
und werden über `messages/<sprache>/` ins Englische, Ukrainische, Arabische,
Türkische und Russische übersetzt. Die Übersetzungen hat KI erstellt;
Muttersprachler haben sie nicht geprüft.

## Lizenz

GNU Affero General Public License v3.0 (`LICENSE`), © die Autoren der Uffni.App
Mitgelieferte Fremdbibliotheken behalten ihre Lizenz (Leaflet: BSD-2-Clause, bacon/bacon-qr-code: BSD-2-Clause,
Nunito Sans: SIL Open Font License, Open Sans in `modules/kurse/resources/fonts`: SIL Open Font License).
Per Composer bezogen und nicht im Repository (`modules/ki-assistent/composer.json`): anthropic-ai/sdk (MIT),
aws/aws-sdk-php (Apache-2.0), guzzlehttp/guzzle (MIT) und deren Abhängigkeiten (MIT/Apache-2.0).
Im Container `vorleser` per pip bezogen: piper-tts (GPL-3.0), faster-whisper (MIT); Stimme de_DE-thorsten-high (Thorsten Müller, CC0), Modell faster-whisper-small (MIT).
