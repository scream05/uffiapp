"""Kleiner HTTP-Dienst für Sprachausgabe und Abschrift, ganz lokal (kein Cloud-Dienst).
POST /          {"text": "..."} -> audio/wav (Piper, Stimme thorsten-high, 16 Bit mono). Absätze (Leerzeile) bekommen
                eine längere Pause als Sätze.
POST /abschrift audio/wav (16 Bit mono) -> {"text": "..."} (faster-whisper, Modell WHISPER_MODELL, Deutsch) – zur
                Prüfung, ob die Aufnahme den Vorlesetext richtig wiedergibt.
GET /           -> {"stimme", "abschrift"}

Jeder Auftrag läuft in einem eigenen Prozess, der danach endet: Der Dienst wird nur bei neuen Kurzfassungen gebraucht,
im Leerlauf belegt er so kaum Speicher. Ein Auftrag zur Zeit. Das Whisper-Modell wird beim ersten Mal nach /whisper
geladen. Nur im Docker-Netz erreichbar (http://vorleser:5000, compose.yml; Hemmersheim nutzt ihn über dasselbe Netz)."""
import gc
import multiprocessing
from concurrent.futures import ProcessPoolExecutor
import io
import json
import os
import re
import threading
import wave
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import numpy as np
from piper_tts import PiperVoice, SynthesisConfig

STIMME = os.environ.get('PIPER_STIMME', '/stimmen/de_DE-thorsten-high.onnx')
SATZPAUSE = float(os.environ.get('PIPER_SATZPAUSE', '0.35'))
ABSATZPAUSE = float(os.environ.get('PIPER_ABSATZPAUSE', '0.8'))
TEMPO = float(os.environ.get('PIPER_TEMPO', '1.0'))  # length_scale: >1 langsamer
WHISPER = os.environ.get('WHISPER_MODELL', 'small')  # small: ~1 s je Sekunde Audio auf 4 Kernen, ~1 GB Speicher
ZEITLIMIT = int(os.environ.get('VORLESER_ZEITLIMIT', '1800'))  # Sekunden je Auftrag
lock = threading.Lock()  # ein Auftrag zur Zeit
# Jeder Auftrag in einem eigenen Prozess, der danach endet: onnxruntime/CTranslate2 geben sonst ~400 MB nicht zurück
_ctx = multiprocessing.get_context('spawn')


def im_prozess(funktion, *args):
    with lock:
        pool = ProcessPoolExecutor(max_workers=1, mp_context=_ctx, max_tasks_per_child=1)
        auftrag = pool.submit(funktion, *args)
        kinder = list((pool._processes or {}).values())
        try:
            return auftrag.result(timeout=ZEITLIMIT)
        except TimeoutError:
            # Hängender Auftrag: Prozess beenden, sonst blockiert er alle weiteren
            for p in kinder:
                p.kill()
            raise RuntimeError(f'Zeitlimit von {ZEITLIMIT} s überschritten') from None
        finally:
            pool.shutdown(wait=True, cancel_futures=True)


def vorlesen(text: str) -> bytes:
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


def abschrift(wav: bytes) -> str:
    from faster_whisper import WhisperModel
    with wave.open(io.BytesIO(wav)) as w:
        if w.getsampwidth() != 2 or w.getnchannels() != 1:
            raise ValueError('nur 16 Bit mono')
        rate = w.getframerate()
        a = np.frombuffer(w.readframes(w.getnframes()), dtype='<i2').astype(np.float32) / 32768
    # Whisper erwartet 16 kHz; lineare Umrechnung genügt für Sprache (die Audio-Bibliothek von faster-whisper wird so nicht gebraucht)
    n = int(len(a) * 16000 / rate)
    a = np.interp(np.linspace(0, len(a) - 1, n), np.arange(len(a)), a).astype(np.float32)
    # Absatzweise abschreiben: vorlesen() setzt zwischen Absätze digitale Stille (ABSATZPAUSE). Über die ganze Aufnahme
    # „korrigierte“ Whisper sonst Aufzählungen aus dem Zusammenhang (zweimal „Viertens“, obwohl „Fünftens“ gesprochen war;
    # geprüft 22.12.2026 an Ausschnitten). Ohne solche Pausen (fremde Aufnahme) bleibt es ein Stück.
    still = np.abs(a) < 1e-4
    grenzen, start, lauf = [], 0, 0
    for i, s_ in enumerate(still):
        lauf = lauf + 1 if s_ else 0
        if lauf == int(16000 * min(ABSATZPAUSE, 0.6)):
            grenzen.append((start, i))
            start = i
    grenzen.append((start, len(a)))
    teile = [a[x:y] for x, y in grenzen if np.abs(a[x:y]).max(initial=0) >= 1e-4]
    model = WhisperModel(WHISPER, device='cpu', compute_type='int8', cpu_threads=os.cpu_count() or 2, download_root='/whisper')
    try:
        absaetze = []
        for teil in teile:
            segmente, _ = model.transcribe(teil, language='de', beam_size=5, condition_on_previous_text=False)
            absaetze.append(' '.join(s.text.strip() for s in segmente))
        return '\n\n'.join(x for x in absaetze if x)
    finally:
        del model
        gc.collect()


class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        self.antwort(200, 'application/json', json.dumps({'stimme': os.path.basename(STIMME), 'abschrift': WHISPER}).encode())

    def do_POST(self):
        try:
            laenge = int(self.headers.get('Content-Length') or 0)
            if self.path.rstrip('/') == '/abschrift':
                if not 0 < laenge <= 100_000_000:
                    return self.antwort(400, 'application/json', b'{"fehler":"keine Aufnahme"}')
                return self.antwort(200, 'application/json', json.dumps({'text': im_prozess(abschrift, self.rfile.read(laenge))}).encode())
            text = str(json.loads(self.rfile.read(min(laenge, 200_000)) or b'{}').get('text') or '').strip()
            if not text:
                return self.antwort(400, 'application/json', b'{"fehler":"kein Text"}')
            self.antwort(200, 'audio/wav', im_prozess(vorlesen, text))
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


if __name__ == '__main__':
    ThreadingHTTPServer(('0.0.0.0', 5000), Handler).serve_forever()
