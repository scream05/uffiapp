#!/usr/bin/env python3
# Aufruf auf dem Server: python3 -I scripts/lasttest.py (Wachhund vorher aus dem Crontab nehmen, danach zurück; nie tagsüber ohne Absprache)
"""Gestufter Lasttest (nur lesende Gast-Seiten) gegen community.rundumuffni.de mit Abbruchregeln."""
import http.client, random, ssl, statistics, subprocess, sys, threading, time

HOST = 'community.rundumuffni.de'
UA = 'UffiTest-Lasttest/1.0'
SEITEN = ['/dashboard', '/s/vereine-and-ehrenamt/vereine/verein/index', '/ausflug/index/index', '/ausflug/index/index?rubrik=touren', '/ausflug/index/index?rubrik=veranstaltungen',
          '/s/rathaus-uffenheim/mitteilungsblatt/index', '/s/rathaus-uffenheim/notdienst/index', '/s/rathaus-uffenheim/oeffnungszeiten/index',
          '/s/veranstaltungen/calendar/view/index', '/s/rathaus-uffenheim/', '/s/gewerbe/gewerbe/betrieb/index', '/hilfe/app']
STUFEN = [5, 10, 20, 40]
DAUER = 120
MIN_FREI_MB, MAX_FEHLER, MAX_P95 = 250, 0.02, 5.0

ergebnisse = []          # (zeit, stufe, dauer, status)
lock = threading.Lock()
stopp = threading.Event()
abbruch = None
mess = []                # (zeit, frei_mb, health, load1)


def frei_mb():
    for l in open('/proc/meminfo'):
        if l.startswith('MemAvailable:'):
            return int(l.split()[1]) // 1024


def health():
    try:
        return subprocess.run(['docker', 'inspect', '-f', '{{.State.Health.Status}}', 'humhub-setup-humhub-1'],
                              capture_output=True, text=True, timeout=5).stdout.strip()
    except Exception:
        return '?'


def arbeiter(stufe, ende):
    ctx = ssl.create_default_context()
    conn = None
    while not stopp.is_set() and time.time() < ende:
        pfad = random.choice(SEITEN)
        t0 = time.time()
        try:
            if conn is None:
                conn = http.client.HTTPSConnection(HOST, timeout=30, context=ctx)
            conn.request('GET', pfad, headers={'User-Agent': UA, 'Accept': 'text/html'})
            r = conn.getresponse()
            r.read()
            status = r.status
            if r.getheader('connection', '').lower() == 'close':
                conn.close(); conn = None
        except Exception:
            status = 0
            try:
                conn and conn.close()
            except Exception:
                pass
            conn = None
        with lock:
            ergebnisse.append((t0, stufe, time.time() - t0, status))


def waechter():
    global abbruch
    while not stopp.is_set():
        f, h = frei_mb(), health()
        mess.append((time.time(), f, h, float(open('/proc/loadavg').read().split()[0])))
        if f < MIN_FREI_MB:
            abbruch = f'nur noch {f} MB Arbeitsspeicher frei'; stopp.set()
        elif h not in ('healthy', 'starting'):
            abbruch = f'Container meldet „{h}“'; stopp.set()
        else:
            jetzt = time.time()
            with lock:
                fenster = [e for e in ergebnisse if e[0] > jetzt - 30]
            if len(fenster) >= 30:
                fehler = sum(1 for e in fenster if e[3] != 200) / len(fenster)
                p95 = sorted(e[2] for e in fenster)[int(len(fenster) * 0.95) - 1]
                if fehler > MAX_FEHLER:
                    abbruch = f'{fehler:.1%} Fehler in den letzten 30 s'; stopp.set()
                elif p95 > MAX_P95:
                    abbruch = f'95 % der Antworten langsamer als {p95:.1f} s'; stopp.set()
        time.sleep(3)


def auswertung():
    print('\nStufe | Aufrufe | pro Sek. | Median | p95 | max | Fehler | min. frei RAM | max. Load')
    for s in STUFEN:
        e = [x for x in ergebnisse if x[1] == s]
        if not e:
            continue
        t = sorted(x[2] for x in e)
        dauer = max(x[0] + x[2] for x in e) - min(x[0] for x in e)
        a, b = min(x[0] for x in e), max(x[0] for x in e)
        m = [x for x in mess if a <= x[0] <= b + 3] or mess[-1:]
        fehler = sum(1 for x in e if x[3] != 200)
        codes = {}
        for x in e:
            if x[3] != 200:
                codes[x[3]] = codes.get(x[3], 0) + 1
        print(f'{s:>5} | {len(e):>7} | {len(e) / dauer:>8.1f} | {statistics.median(t):.2f} s | {t[int(len(t) * .95) - 1]:.2f} s | '
              f'{t[-1]:.2f} s | {fehler} {codes or ""} | {min(x[1] for x in m)} MB | {max(x[3] for x in m):.1f}')


threading.Thread(target=waechter, daemon=True).start()
print(f'Start {time.strftime("%H:%M:%S")}, frei {frei_mb()} MB', flush=True)
for s in STUFEN:
    if stopp.is_set():
        break
    ende = time.time() + DAUER
    ts = [threading.Thread(target=arbeiter, args=(s, ende)) for _ in range(s)]
    [t.start() for t in ts]
    [t.join() for t in ts]
    with lock:
        n = sum(1 for e in ergebnisse if e[1] == s)
    print(f'{time.strftime("%H:%M:%S")} Stufe {s} fertig: {n} Aufrufe, frei {frei_mb()} MB', flush=True)
stopp.set()
print('ABBRUCH: ' + abbruch if abbruch else 'Alle Stufen ohne Abbruch durchgelaufen.')
auswertung()
