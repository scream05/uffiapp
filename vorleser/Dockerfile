# Lokale Sprachausgabe (Piper) und Abschrift zur Prüfung (faster-whisper) für „Stadtrat kurz erklärt“ –
# seit 21.12.2026 ohne Cloud-Dienst: Vorlesetext und Aufnahme verlassen den Server nicht
FROM python:3.13-slim
RUN pip install --no-cache-dir piper-tts==1.9.2 faster-whisper==1.2.1
ENV HF_HUB_DISABLE_TELEMETRY=1
COPY server.py /server.py
CMD ["python", "-u", "/server.py"]
