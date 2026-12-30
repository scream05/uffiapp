"""Kleiner HTTP-Dienst: POST /embed {"texte": [...], "art": "frage"|"dokument"} -> {"modell", "dim", "vektoren"} (normiert).
POST /suche {"frage": "..."} -> {"modell", "stand", "rang"}: Abschnitte des Stadtwissens (wissen/.abschnitte.json, ohne
„immer“-Seiten) nach Ähnlichkeit zur Frage, beste zuerst, als Positionen im Index; „stand“ = Änderungszeit der Datei,
damit der KI-Assistent prüfen kann, dass er denselben Index gelesen hat. Die Vektoren liegen dafür einmal im Speicher.
Mit "archiv": true wird stattdessen im Archiv des Mitteilungsblatts gesucht (wissen/.archiv.json, gleicher Aufbau;
solange dort Vektoren fehlen, ist „rang“ leer oder unvollständig und der KI-Assistent sucht per Stichwort).

Nur im Docker-Netz und auf 127.0.0.1 erreichbar (compose.yml). Das Modell wird beim ersten Start nach /cache geladen."""
import base64
import json
import os
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import numpy as np
from fastembed import TextEmbedding
from fastembed.common.model_description import ModelSource, PoolingType

MODEL = os.environ.get('EMBED_MODEL', 'jinaai/jina-embeddings-v2-base-de')
geladen = MODEL
if MODEL == 'jinaai/jina-embeddings-v2-base-de':
    # fastembed ab 0.8 lädt hier das doppelt so große fp32-Modell (~1,1 GB statt ~0,5 GB Speicher). Die fp16-Datei
    # aus demselben Repo liefert dieselben Vektoren wie bisher (geprüft 25.11.2026: Kosinus 1,0), der Index bleibt gültig.
    geladen = 'uffi/jina-embeddings-v2-base-de-fp16'
    TextEmbedding.add_custom_model(model=geladen, pooling=PoolingType.MEAN, normalization=True, dim=768,
                                   sources=ModelSource(hf=MODEL), model_file='onnx/model_fp16.onnx')
model = TextEmbedding(geladen, threads=int(os.environ.get('EMBED_THREADS', '2')))
MAX_EMBED = 2_000_000  # Bytes je Anfrage: 64 Abschnitte zu 3000 Zeichen, großzügig gerechnet
MAX_SUCHE = 256_000
VERBINDUNGEN = 16
lock = threading.Lock()  # ein Rechenauftrag zur Zeit, sonst wächst der Speicherbedarf
DIM = len(next(iter(model.query_embed(['Uffenheim']))))

INDEX = os.environ.get('WISSEN_INDEX', '/srv/wissen/.abschnitte.json')
ARCHIV = os.path.join(os.path.dirname(INDEX), '.archiv.json')
index_lock = threading.Lock()
indexe = {}  # Datei → {'stand', 'modell', 'ids', 'matrix'}


def load_index(datei=INDEX):
    """Index neu lesen, wenn sich die Datei geändert hat (nächtlicher Abgleich ersetzt sie in einem Schritt)"""
    stand = int(os.stat(datei).st_mtime)
    with index_lock:
        index = indexe.setdefault(datei, {'stand': None, 'modell': None, 'ids': np.zeros(0, dtype=np.int64),
                                          'matrix': np.zeros((0, DIM))})
        if index['stand'] != stand:
            with open(datei, encoding='utf-8') as f:
                data = json.load(f)
            ids, vecs = [], []
            for i, c in enumerate(data.get('abschnitte') or []):
                if c.get('vec') and not c.get('immer'):
                    v = np.frombuffer(base64.b64decode(c['vec']), dtype='<f4')
                    if len(v) == DIM:
                        ids.append(i)
                        vecs.append(v)
            index.update(stand=stand, modell=data.get('modell'), ids=np.array(ids, dtype=np.int64),
                         matrix=np.vstack(vecs).astype(np.float64) if vecs else np.zeros((0, DIM)))
        return dict(index)


class Server(ThreadingHTTPServer):
    """Höchstens VERBINDUNGEN gleichzeitig: weitere warten kurz und werden dann getrennt"""
    daemon_threads = True
    plaetze = threading.BoundedSemaphore(VERBINDUNGEN)

    def process_request(self, request, client_address):
        if not self.plaetze.acquire(timeout=2):
            return self.shutdown_request(request)
        try:
            super().process_request(request, client_address)
        except BaseException:
            self.plaetze.release()
            raise

    def process_request_thread(self, request, client_address):
        try:
            super().process_request_thread(request, client_address)
        finally:
            self.plaetze.release()


class Handler(BaseHTTPRequestHandler):
    timeout = 30  # Sekunden ohne Daten vom Client, dann trennen

    def koerper(self, grenze):
        """Anfragekörper lesen; None = schon mit Fehler beantwortet. Länge prüfen, bevor etwas in den Speicher kommt."""
        laenge = self.headers.get('Content-Length', '')
        if not (laenge.isascii() and laenge.isdigit()) or self.headers.get('Transfer-Encoding'):
            status, fehler = 411, 'Content-Length fehlt oder ist ungültig'
        elif len(laenge) > 12 or int(laenge) > grenze:
            status, fehler = 413, f'Anfrage zu groß (höchstens {grenze} Bytes)'
        else:
            daten = self.rfile.read(int(laenge))
            if len(daten) == int(laenge):
                return daten
            status, fehler = 400, 'Anfrage unvollständig'
        self.close_connection = True
        self.reply(status, {'fehler': fehler})
        return None

    def do_GET(self):
        self.reply(200, {'modell': MODEL})

    def do_POST(self):
        if self.path == '/suche':
            return self.suche()
        if self.path != '/embed':
            return self.reply(404, {'fehler': 'unbekannter Pfad'})
        daten = self.koerper(MAX_EMBED)
        if daten is None:
            return None
        try:
            req = json.loads(daten)
            texte = [str(t) for t in req['texte']][:64]
        except (ValueError, KeyError, TypeError):
            return self.reply(400, {'fehler': 'erwartet {"texte": [...]}'})
        with lock:
            gen = model.query_embed(texte) if req.get('art') == 'frage' else model.passage_embed(texte, batch_size=4)
            v = np.array(list(gen), dtype=np.float32)
        v /= np.maximum(np.linalg.norm(v, axis=1, keepdims=True), 1e-9)
        self.reply(200, {'modell': MODEL, 'dim': int(v.shape[1]), 'vektoren': v.round(6).tolist()})

    def suche(self):
        daten = self.koerper(MAX_SUCHE)
        if daten is None:
            return None
        try:
            req = json.loads(daten)
            frage = str(req['frage'])[:4000]
        except (ValueError, KeyError, TypeError):
            return self.reply(400, {'fehler': 'erwartet {"frage": "..."}'})
        try:
            idx = load_index(ARCHIV if req.get('archiv') else INDEX)
        except (OSError, ValueError) as e:
            return self.reply(503, {'fehler': f'Index nicht lesbar: {e}'})
        if len(idx['ids']) == 0:  # noch keine Vektoren (Archiv im Aufbau): Stichwortsuche
            return self.reply(200, {'modell': MODEL, 'stand': idx['stand'], 'rang': []})
        if idx['modell'] != MODEL:
            return self.reply(409, {'fehler': f"Index mit anderem Modell berechnet ({idx['modell']})"})
        with lock:
            q = np.array(next(iter(model.query_embed([frage]))), dtype=np.float32)
        q /= max(float(np.linalg.norm(q)), 1e-9)
        # wie bisher im KI-Assistenten: Frage-Vektor auf 6 Stellen, Abschnitt-Vektoren float32, stabil sortiert
        scores = idx['matrix'] @ q.round(6).astype(np.float64)
        rang = idx['ids'][np.argsort(-scores, kind='stable')]
        self.reply(200, {'modell': MODEL, 'stand': idx['stand'], 'rang': rang.tolist()})

    def reply(self, status, data):
        body = json.dumps(data).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *args):
        pass  # keine Fragen ins Log


def preload():
    try:
        load_index()
    except (OSError, ValueError):
        pass  # noch kein Index: wird bei der ersten Suche gelesen


threading.Thread(target=preload, daemon=True).start()  # erste Frage nach dem Start nicht warten lassen
Server(('0.0.0.0', 8000), Handler).serve_forever()
