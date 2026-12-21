"""Kleiner HTTP-Dienst für Sprachausgabe mit Piper (https://github.com/OHF-Voice/piper1-gpl, Stimme thorsten-high).
POST / {"text": "..."} -> audio/wav (16 Bit mono). Absätze (Leerzeile) bekommen eine längere Pause als Sätze.
GET / -> {"stimme": ...}

Das Modell wird je Auftrag geladen und danach freigegeben: Der Dienst wird nur bei neuen Kurzfassungen gebraucht,
im Leerlauf belegt er so kaum Speicher. Nur im Docker-Netz erreichbar (http://vorleser:5000, compose.yml)."""
import gc
import io
import json
import os
import re
import threading
import wave
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from piper_tts import PiperVoice, SynthesisConfig

STIMME = os.environ.get('PIPER_STIMME', '/stimmen/de_DE-thorsten-high.onnx')
SATZPAUSE = float(os.environ.get('PIPER_SATZPAUSE', '0.35'))
ABSATZPAUSE = float(os.environ.get('PIPER_ABSATZPAUSE', '0.8'))
TEMPO = float(os.environ.get('PIPER_TEMPO', '1.0'))  # length_scale: >1 langsamer
lock = threading.Lock()  # ein Auftrag zur Zeit


def vorlesen(text: str) -> bytes:
    with lock:
        voice = PiperVoice.load(STIMME)
        try:
            cfg = SynthesisConfig(length_scale=TEMPO)
            rate, teile = voice.config.sample_rate, []
            stille = lambda s: b'\0\0' * int(rate * s)  # noqa: E731
            for absatz in [a.strip() for a in re.split(r'\n\s*\n', text) if a.strip()]:
                for chunk in voice.synthesize(' '.join(absatz.split()), syn_config=cfg):
                    teile += [chunk.audio_int16_bytes, stille(SATZPAUSE)]
                teile[-1] = stille(ABSATZPAUSE)
        finally:
            del voice
            gc.collect()
    buf = io.BytesIO()
    with wave.open(buf, 'wb') as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(rate)
        w.writeframes(b''.join(teile[:-1]))
    return buf.getvalue()


class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        self.antwort(200, 'application/json', json.dumps({'stimme': os.path.basename(STIMME)}).encode())

    def do_POST(self):
        try:
            laenge = int(self.headers.get('Content-Length') or 0)
            text = str(json.loads(self.rfile.read(min(laenge, 200_000)) or b'{}').get('text') or '').strip()
            if not text:
                return self.antwort(400, 'application/json', b'{"fehler":"kein Text"}')
            self.antwort(200, 'audio/wav', vorlesen(text))
        except Exception as e:  # noqa: BLE001
            self.antwort(500, 'application/json', json.dumps({'fehler': str(e)}).encode())

    def antwort(self, status, typ, daten):
        self.send_response(status)
        self.send_header('Content-Type', typ)
        self.send_header('Content-Length', str(len(daten)))
        self.end_headers()
        self.wfile.write(daten)

    def log_message(self, *args):
        pass


ThreadingHTTPServer(('0.0.0.0', 5000), Handler).serve_forever()
