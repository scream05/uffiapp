# Vorleser (Piper)

Lokale Sprachausgabe für „Stadtrat kurz erklärt“ (Modul stadtrat, `vorleser = piper`). Seit 21.12.2026.

- Software: piper-tts 1.9.2 (GPL-3.0, https://github.com/OHF-Voice/piper1-gpl), eigener Container, nur im Docker-Netz.
- Stimme: `de_DE-thorsten-high` (Thorsten Müller, CC0), liegt in `stimmen/` (nicht im Repo, ~110 MB):

```
cd vorleser/stimmen
B=https://huggingface.co/rhasspy/piper-voices/resolve/main/de/de_DE/thorsten/high
curl -LO $B/de_DE-thorsten-high.onnx -LO $B/de_DE-thorsten-high.onnx.json
```

- Aussprachehilfen: `Module::$aussprache` im Modul stadtrat (Lautschrift in `[[…]]`).
- Zurück zu Gemini: in `.env` `VORLESER=gemini`, dann `docker compose up -d humhub`.
- Rechenzeit: ~1,5 s je Sekunde Audio auf 4 Kernen; das Modell wird nur während eines Auftrags geladen.
