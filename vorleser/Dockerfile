# Lokale Sprachausgabe (Piper) für „Stadtrat kurz erklärt“ – statt Gemini, der Vorlesetext verlässt den Server nicht
FROM python:3.13-slim
RUN pip install --no-cache-dir piper-tts==1.9.2
COPY server.py /server.py
CMD ["python", "-u", "/server.py"]
