#!/usr/bin/env python3
"""
Familien-Ausflugsziele aus dem Blog „Ausflugsziele Uffenheim – Freizeitideen mit der Familie rund um Uffenheim“
(ausflugszieleuff.wordpress.com, betrieben vom Betreiber der Uffni.App) für die Ausflugstipps (modules/ausflug).

Läuft auf dem Host (Cron täglich 3:15, nach scripts/bayerncloud.py, vor scripts/stadtwissen.py). Liest die öffentlichen
Beiträge über die WordPress.com-API (kein Schlüssel nötig) und schreibt /data/bayerncloud/ausflugsziele.json
(Host: humhub-data/bayerncloud/ausflugsziele.json). Schlägt der Abruf fehl, bleibt die alte Datei stehen.

Lage je Beitrag (in dieser Reihenfolge):
  1. Google-Maps-Link mit Koordinaten im Beitrag (Kurzlinks maps.app.goo.gl werden einmal aufgelöst und gemerkt)
  2. scripts/ausflugsziele-orte.json (von Hand geprüft, Schlüssel = Beitrags-ID)
  3. GPS-Daten des ersten Fotos im Beitrag
  4. OpenStreetMap-Suche (Nominatim) nach dem Titel – nur wenn die Entfernung zur km-Angabe im Titel passt,
     dann als „ungefähr“ markiert
Wer im Blog eine genauere Lage will, setzt einen Google-Maps-Link in den Beitrag.

Gleiche Orte, die es auch in der BayernCloud gibt, werden verknüpft (Feld „bc“): das Modul zeigt dann nur den
Blog-Eintrag und verlinkt die BayernCloud-Angaben (Adresse, Website).

Aufruf: scripts/ausflugsziele.py [--probe]   (--probe = nur zählen und Lage-Quellen zeigen, nichts schreiben)
"""
import html
import json
import math
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from bayerncloud import LAT, LNG, km, kuerzen, schluessel, text  # noqa: E402

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SITE = 'ausflugszieleuff.wordpress.com'
API = f'https://public-api.wordpress.com/wp/v2/sites/{SITE}/'
QUELLE = 'Ausflugsziele Uffenheim – Freizeitideen mit der Familie rund um Uffenheim'
ORTE = os.path.join(ROOT, 'scripts', 'ausflugsziele-orte.json')
GEO_CACHE = os.path.join(ROOT, 'rss', 'ausflugsziele-geo.json')
INSTANZ = os.environ.get('INSTANZ') or ROOT  # Compose-Ordner einer Gemeinde-Instanz
ANDERE = os.environ.get('GEMEINDE', 'uffenheim') not in ('', 'uffenheim')
BEZUG = (49.5446, 10.2337)  # Marktplatz Uffenheim: ab hier zählen die Kilometer in den Titeln des Blogs
BC_DATEI = os.path.join(INSTANZ, 'humhub-data', 'bayerncloud', 'daten.json')
OUT_CONTAINER = '/data/bayerncloud/ausflugsziele.json'
UA = 'UffiApp-Ausflugsziele/1.0 (uffni.app)'
MAX_KM = 60
MINDESTENS = 20

# Kategorie im Blog → Rubrik der Ausflugstipps (erste passende Gruppe gewinnt, Titel-Regeln gehen vor)
RUBRIK_KATEGORIEN = [
    ('touren', {'Wanderweg', 'Erlebnispfad'}),
    ('freizeit', {'Freizeitpark', 'Tiere', 'Kugelbahn', 'Labyrinth', 'Minigolf', 'Sommerrodelbahn', 'Schifffahrt',
                  'Schlittschuhlaufen', 'Trampolinhalle'}),
    ('natur', {'See', 'Fluss/Weiher'}),
    ('freizeit', {'Schwimmbad', 'Hallenbad', 'Freibad', 'Kegelbahn'}),
    ('familie', {'Spielplatz', 'Spielplatz mit Wasser', 'Indoorspielplatz'}),
    ('einkehren', {'Verpflegung'}),
]


def holen(url, versuche=3):
    req = urllib.request.Request(url, headers={'User-Agent': UA, 'Accept': 'application/json'})
    for v in range(versuche):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r), r.headers
        except Exception:
            if v == versuche - 1:
                raise
            time.sleep(10 * (v + 1))


def alle(art, felder):
    out, seite = [], 1
    while True:
        d, h = holen(API + art + '?' + urllib.parse.urlencode({'per_page': 100, 'page': seite, '_fields': felder}))
        out += d
        if seite >= int(h.get('X-WP-TotalPages') or 1):
            return out
        seite += 1
        time.sleep(1)


def titel_km(t):
    m = re.search(r'\(\s*(\d+(?:[.,]\d+)?)\s*km\s*\)\s*$', t, re.I)
    return float(m.group(1).replace(',', '.')) if m else None


def name_ohne_km(t):
    return re.sub(r'\s*\(\s*\d+(?:[.,]\d+)?\s*km\s*\)\s*$', '', t, flags=re.I).strip()


def koord_aus_url(u):
    """Koordinaten aus einer aufgelösten Google-Maps-Adresse: !3d…!4d… (Ort) vor q=lat,lng vor @lat,lng (Ansicht)"""
    u = urllib.parse.unquote(u)
    for muster in (r'!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)', r'[?&]q=(-?\d+\.\d+),\s*(-?\d+\.\d+)', r'@(-?\d+\.\d+),(-?\d+\.\d+)'):
        m = re.search(muster, u)
        if m:
            return float(m.group(1)), float(m.group(2))
    return None


class _KeinUmleiten(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


def kurzlink_aufloesen(u, cache):
    if u in cache:
        return cache[u]
    ziel, op = u, urllib.request.build_opener(_KeinUmleiten)
    for _ in range(4):
        if koord_aus_url(ziel):
            break
        try:
            op.open(urllib.request.Request(ziel, headers={'User-Agent': 'Mozilla/5.0 ' + UA}), timeout=20)
            break
        except urllib.error.HTTPError as e:
            if e.code not in (301, 302, 303, 307, 308) or not e.headers.get('Location'):
                break
            ziel = urllib.parse.urljoin(ziel, e.headers['Location'])
        except Exception:
            return None  # Netzfehler: nicht merken, nächstes Mal erneut
        time.sleep(1)
    cache[u] = ziel
    return ziel


def nominatim(q, cache):
    if 'osm:' + q in cache:
        return cache['osm:' + q]
    url = 'https://nominatim.openstreetmap.org/search?' + urllib.parse.urlencode(
        {'q': q, 'format': 'jsonv2', 'limit': 3, 'countrycodes': 'de'})
    try:
        d, _ = holen(url, 1)
    except Exception as e:  # Dienst gestört: nicht merken, nächstes Mal erneut; die übrigen Einträge gehen weiter
        print(f'Nominatim: {e}', file=sys.stderr)
        return []
    finally:
        time.sleep(1.2)
    cache['osm:' + q] = [[float(x['lat']), float(x['lon']), x.get('display_name', '')[:80]] for x in d]
    return cache['osm:' + q]


def passt(lat, lng, fahrt_km):
    """Luftlinie muss zur Fahrstrecke aus dem Titel passen (Luftlinie ≤ Fahrstrecke + 3 km, ≥ 40 %)"""
    k = km(lat, lng)
    if k > MAX_KM:
        return False
    if ANDERE:
        k = math.hypot((lat - BEZUG[0]) * 111.3, (lng - BEZUG[1]) * 111.3 * math.cos(math.radians(BEZUG[0])))
    return fahrt_km is None or (0.4 * fahrt_km - 2 <= k <= fahrt_km + 3)


def lage(p, inhalt, name, fahrt_km, orte, cache):
    """→ (lat, lng, genau, hinweis, herkunft)"""
    for u in re.findall(r'https?://(?:maps\.app\.goo\.gl|goo\.gl/maps|(?:www\.)?google\.[a-z.]+/maps|maps\.google\.[a-z.]+)[^"\s<>]*', inhalt):
        u = html.unescape(u)
        ziel = u if koord_aus_url(u) else kurzlink_aufloesen(u, cache)
        k = koord_aus_url(ziel or '')
        if k and passt(*k, fahrt_km):
            return k[0], k[1], True, '', 'maps'
    o = orte.get(str(p['id']))
    if o:
        return o['lat'], o['lng'], bool(o.get('genau')), o.get('hinweis', ''), 'orte'
    for a, b in re.findall(r'&quot;latitude&quot;:&quot;(-?[\d.]+)&quot;,&quot;longitude&quot;:&quot;(-?[\d.]+)&quot;', inhalt):
        if passt(float(a), float(b), fahrt_km):
            return float(a), float(b), True, '', 'foto'
    for q in (name, re.sub(r'^(Spielplatz|Spielplätze|Erlebnisspielplatz|Indoorspielplatz)\s+', '', name)):
        q = re.sub(r'[“”"„–-]', ' ', q)
        for lat, lng, _ in nominatim(q, cache):
            if passt(lat, lng, fahrt_km):
                return lat, lng, False, 'automatisch ermittelt', 'osm'
    return None


def rubrik(name, kategorien):
    n = name.lower()
    if re.search(r'trattoria|pizzeria|restaurant|gasthof|gasthaus|café|cafe|eisdiele|dorfeis', n):
        return 'einkehren'
    if re.search(r'spielplatz|spielplätze|spielscheune|spielwelt|bambini|krümelland|zauberland', n):
        return 'familie'
    for r, ks in RUBRIK_KATEGORIEN:
        if ks & set(kategorien):
            return r
    return 'freizeit'


def links(inhalt):
    """Externe Links aus dem Beitrag (ohne Karten-, Bild- und Blog-Links) als [[Text, URL]]"""
    out, gesehen = [], set()
    for u in re.findall(r'href="(https?://[^"]+)"', inhalt):
        u = html.unescape(u)
        u = LINKS_NEU.get(u.rstrip('/'), u)
        host = urllib.parse.urlsplit(u).netloc.lower()
        if (SITE in host or 'wordpress.com' in host or 'wp.com' in host or 'goo.gl' in host or 'google.' in host
                or 'g.co' == host or re.search(r'\.(jpe?g|png|gif|webp)(\?|$)', u, re.I) or u in gesehen):
            continue
        gesehen.add(u)
        name = host[4:] if host.startswith('www.') else host
        if u.lower().split('?')[0].endswith('.pdf'):
            name += ' (PDF)'
        out.append([name, u])
    return out[:5]


def text_sauber(inhalt):
    inhalt = re.sub(r'<figure.*?</figure>', ' ', inhalt, flags=re.S)  # Bildergalerien
    inhalt = re.sub(r'<(object|iframe|script|style)\b.*?</\1>', ' ', inhalt, flags=re.S)
    t = text(inhalt)
    t = re.sub(r'Click to access \S+', '', t)
    t = re.sub(r'https?://\S+', '', t)
    t = re.sub(r'(Hier der Link zum PDF|Die [^\n]{0,40} findest du hier|Weitere Infos unter[^\n]{0,80})\s*:?\s*(?=\n|$)', '', t)
    t = re.sub(r'[ \t]+\n', '\n', t)
    return re.sub(r'\n{3,}', '\n\n', t).strip(' \n:')


def eiszeit_zeiten():
    """Öffnungszeiten der laufenden Saison von eiszeit-uffenheim.de (Zeilen) oder [] (Seite gestört, geändert, Saison vorbei)"""
    try:
        for v in range(3):
            try:
                req = urllib.request.Request('https://eiszeit-uffenheim.de/', headers={'User-Agent': UA})
                with urllib.request.urlopen(req, timeout=30) as r:
                    seite = r.read().decode('utf-8', 'replace')
                break
            except Exception:
                if v == 2:
                    raise
                time.sleep(5)
        seite = re.sub(r'<(script|style)\b.*?</\1>', ' ', seite, flags=re.S)
        zeilen = [' '.join(z.split()) for z in html.unescape(re.sub(r'<[^>]+>', '\n', seite)).split('\n')]
        m = re.search(r'Tagen ist die Eisbahn geöffnet\n(.*?)\nDie schnellsten Infos', '\n'.join(z for z in zeilen if z), re.S)
        out = []
        for z in (m.group(1).split('\n') if m else []):
            if re.match(r'\d{1,2}\.\d{1,2}\.', z):
                out.append(z)
            elif out:  # Zusatz wie „(kein Schlittschuhbetrieb)“
                out[-1] += ' ' + z
        tage = [f'{j}-{int(mo):02}-{int(t):02}' for t, mo, j in re.findall(r'(\d{1,2})\.(\d{1,2})\.(\d{4})', ' '.join(out))]
        if not tage:
            print('Eiszeit: keine Öffnungszeiten auf der Website erkannt', file=sys.stderr)
        return out if tage and max(tage) >= datetime.now().strftime('%Y-%m-%d') and len(out) <= 20 else []
    except Exception as e:
        print(f'Eiszeit: {e}', file=sys.stderr)
        return []


def eiszeit(t):
    """Der Blogbeitrag nennt die Zeiten von 2023/24: durch die aktuellen der Website ersetzen, nie die alten zeigen"""
    zeiten = eiszeit_zeiten()
    t = re.split(r'\n\s*Öffnungszeiten', t)[0].strip()
    if zeiten:
        return (t + '\n\nÖffnungszeiten (laut eiszeit-uffenheim.de, Änderungen möglich):\n\n' + '\n\n'.join('• ' + z for z in zeiten))
    return t + '\n\nDie aktuellen Öffnungszeiten stehen auf eiszeit-uffenheim.de.'


# Beiträge mit veralteten Angaben, die laufend von anderer Stelle ergänzt werden: Beitrags-ID → Funktion(Text)
AKTUELL = {591: eiszeit}


# Umgezogene Seiten: alte Adresse im Blog → neue
LINKS_NEU = {'https://www.uffenheim.de/erleben/sport-freizeiteinrichtungen/freibad-hallenbad': 'https://www.uffenheim.de/erleben/sport-freizeiteinrichtungen/freibad'}


def bc_verknuepfen(liste):
    """Gleicher Ort in der BayernCloud (≤ 400 m, ein Name steckt im anderen und ist mind. 40 % so lang, nur bei genauer Lage) → Feld „bc“"""
    try:
        bc = json.load(open(BC_DATEI, encoding='utf-8'))['eintraege']
    except Exception:
        return 0
    n = 0
    for e in liste:
        if not e['lage_genau']:  # Ortsmitte → würde den Ortseintrag der BayernCloud treffen
            continue
        ke = schluessel(e['name'])
        for b in bc:
            if b['rubrik'] == 'veranstaltungen' or abs(b['lat'] - e['lat']) > 0.004 or abs(b['lng'] - e['lng']) > 0.006:
                continue
            kb = schluessel(b['name'])
            kurz, lang = sorted((ke, kb), key=len)
            if len(kurz) >= 5 and kurz in lang and len(kurz) >= 0.4 * len(lang):
                if ((b['lat'] - e['lat']) * 111) ** 2 + ((b['lng'] - e['lng']) * 72) ** 2 <= 0.16:
                    e['bc'] = b['id']
                    n += 1
                    break
    return n


def main():
    probe = '--probe' in sys.argv
    orte = json.load(open(ORTE, encoding='utf-8'))
    cache = json.load(open(GEO_CACHE, encoding='utf-8')) if os.path.exists(GEO_CACHE) else {}
    kats = {k['id']: html.unescape(k['name']) for k in alle('categories', 'id,name')}
    posts = alle('posts', 'id,date,modified,link,title,content,categories,status')
    liste, ohne, herkunft = [], [], {}
    for p in posts:
        if p.get('status', 'publish') != 'publish':
            continue
        titel = html.unescape(re.sub(r'<[^>]+>', '', p['title']['rendered'])).replace('\xa0', ' ').strip()
        name, fahrt = name_ohne_km(titel), titel_km(titel)
        inhalt = p['content']['rendered']
        kategorien = [kats.get(i, '') for i in p.get('categories', []) if kats.get(i) and kats.get(i) != 'Allgemein']
        l = lage(p, inhalt, name, fahrt, orte, cache)
        if not l:
            ohne.append(f"{p['id']} {name}")
            continue
        lat, lng, genau, hinweis, woher = l
        herkunft[woher] = herkunft.get(woher, 0) + 1
        t = text_sauber(inhalt)
        if p['id'] in AKTUELL:
            t = AKTUELL[p['id']](t)
        lk = links(inhalt)
        liste.append({
            'id': f"wp-{p['id']}",
            'quelle': 'wp',
            'rubrik': rubrik(name, kategorien),
            'name': name,
            'text': kuerzen(t),
            'kurz': kuerzen(t, 220),
            'lat': round(lat, 6),
            'lng': round(lng, 6),
            'km': km(lat, lng),
            'fahrt_km': None if ANDERE else fahrt,  # Fahrstrecke gilt ab Uffenheim
            'lage_genau': genau,
            'lage_hinweis': hinweis,
            'merkmale': kategorien,
            'links': lk,
            'web': lk[0][1] if lk else '',
            'beitrag': p['link'],
            'datum': p['date'][:10],
            'geaendert': p['modified'][:10],
        })
    verknuepft = bc_verknuepfen(liste)
    liste.sort(key=lambda e: (e['rubrik'], e['km']))
    os.makedirs(os.path.dirname(GEO_CACHE), exist_ok=True)
    json.dump(cache, open(GEO_CACHE + '.neu', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    os.replace(GEO_CACHE + '.neu', GEO_CACHE)
    rubriken = {}
    for e in liste:
        rubriken[e['rubrik']] = rubriken.get(e['rubrik'], 0) + 1
    stamp = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
    info = (f"{len(posts)} Beiträge, Lage {herkunft}, {verknuepft} mit BayernCloud verknüpft"
            + (f", OHNE LAGE (ausgelassen): {'; '.join(ohne)}" if ohne else ''))
    if probe:
        print(f'{stamp}: Probe – {len(liste)} Einträge {rubriken} ({info})')
        return
    if len(liste) < MINDESTENS:
        raise RuntimeError(f'nur {len(liste)} Einträge – alte Datei bleibt ({info})')
    inhalt = json.dumps({'stand': datetime.now().astimezone().isoformat(timespec='seconds'),
                         'quelle': QUELLE, 'url': f'https://{SITE}', 'mitte': [LAT, LNG],
                         'eintraege': liste}, ensure_ascii=False, separators=(',', ':'))
    subprocess.run(['docker', 'compose', 'exec', '-T', '-u', 'www-data', 'humhub', 'sh', '-c',
                    f'mkdir -p {os.path.dirname(OUT_CONTAINER)} && cat > {OUT_CONTAINER}.neu && mv {OUT_CONTAINER}.neu {OUT_CONTAINER}'],
                   input=inhalt.encode("utf-8"), cwd=INSTANZ, check=True)
    print(f'{stamp}: {len(liste)} Einträge {rubriken} ({info})')


if __name__ == '__main__':
    try:
        main()
    except Exception as ex:
        print(f'{datetime.now():%Y-%m-%d %H:%M:%S}: FEHLER {type(ex).__name__}: {ex}', file=sys.stderr)
        sys.exit(1)
