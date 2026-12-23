# Vorleser (Gemini oder Piper, Abschrift mit Whisper)

Sprachausgabe und Abschrift zur Prüfung für „Stadtrat kurz erklärt“ (Modul stadtrat). Seit 23.12.2026 spricht Gemini
(`POST /gemini`, nur der Vorlesetext geht an Google); die Abschrift bleibt lokal. Umschalten auf Piper: `Module::$sprecher = 'piper'`
im Modul stadtrat, dann auch `legal/datenschutz.md` anpassen. Schlüssel: `secrets/gemini_api_key`, nur in diesem Container. Die Gemeinde-Instanzen nutzen denselben Dienst über das Docker-Netz.

- Software: piper-tts 1.9.2 (GPL-3.0, https://github.com/OHF-Voice/piper1-gpl), eigener Container, nur im Docker-Netz.
- Stimme: `de_DE-thorsten-high` (Thorsten Müller, CC0), liegt in `stimmen/` (nicht im Repo, ~110 MB):

```
cd vorleser/stimmen
B=https://huggingface.co/rhasspy/piper-voices/resolve/main/de/de_DE/thorsten/high
curl -LO $B/de_DE-thorsten-high.onnx -LO $B/de_DE-thorsten-high.onnx.json
```

- Abschrift: faster-whisper 1.2.1 (MIT), Modell `small` (Systran/faster-whisper-small, MIT), wird beim ersten Auftrag nach `whisper/` geladen (~500 MB).
- Aussprachehilfen nur für Piper: `Module::$aussprache` im Modul stadtrat (Lautschrift in `[[…]]`).
- Gemini: Modell und Stimme in `Module::$ttsModell`/`$stimme`. Keine Regieanweisung voranstellen, sie wird mitgesprochen. Bei Abweichung ein zweiter Versuch.
- Rechenzeit auf 4 Kernen: Vorlesen ~1,5 s, Abschrift ~1 s je Sekunde Audio; die Modelle werden nur während eines Auftrags geladen (Abschrift ~1 GB Speicher).
