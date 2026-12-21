# Vorleser (Piper + Whisper)

Lokale Sprachausgabe und Abschrift zur Prüfung für „Stadtrat kurz erklärt“ (Modul stadtrat), seit 21.12.2026 statt Gemini.
Kein Cloud-Dienst: Vorlesetext und Aufnahme bleiben auf dem Server. Die Gemeinde-Instanzen nutzen denselben Dienst über das Docker-Netz.

- Software: piper-tts 1.9.2 (GPL-3.0, https://github.com/OHF-Voice/piper1-gpl), eigener Container, nur im Docker-Netz.
- Stimme: `de_DE-thorsten-high` (Thorsten Müller, CC0), liegt in `stimmen/` (nicht im Repo, ~110 MB):

```
cd vorleser/stimmen
B=https://huggingface.co/rhasspy/piper-voices/resolve/main/de/de_DE/thorsten/high
curl -LO $B/de_DE-thorsten-high.onnx -LO $B/de_DE-thorsten-high.onnx.json
```

- Abschrift: faster-whisper 1.2.1 (MIT), Modell `small` (Systran/faster-whisper-small, MIT), wird beim ersten Auftrag nach `whisper/` geladen (~500 MB).
- Aussprachehilfen: `Module::$aussprache` im Modul stadtrat (Lautschrift in `[[…]]`).
- Gemini wird nicht mehr verwendet (Code entfernt 21.12.2026, alter Stand in der Git-Geschichte).
- Rechenzeit auf 4 Kernen: Vorlesen ~1,5 s, Abschrift ~1 s je Sekunde Audio; die Modelle werden nur während eines Auftrags geladen (Abschrift ~1 GB Speicher).
