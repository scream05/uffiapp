#!/usr/bin/env python3
"""
Ausflugstipps aus der BayernCloud Tourismus (data.bayerncloud.digital, dataCycle API v4) im Umkreis von Uffenheim.

Läuft auf dem Host (Cron täglich vor dem Stadtwissen), der API-Schlüssel bleibt in secrets/bayerncloud_api_key und
kommt nie in den Container. Ergebnis: humhub-data/bayerncloud/daten.json (im Container /data/bayerncloud/daten.json),
gelesen vom Modul modules/ausflug und von scripts/stadtwissen.py (Uffi).

Nur Einträge mit offener Lizenz (CC0, CC BY, CC BY-SA, DL-DE Zero/BY) werden übernommen; Lizenz und Urheberhinweis
stehen an jedem Eintrag. Schlägt der Abruf fehl, bleibt die alte Datei stehen (die App läuft ohne BayernCloud weiter).

Aufruf: scripts/bayerncloud.py [--probe]   (--probe = nur zählen, nichts schreiben)
"""
import html
import json
import math
import os
import re
import subprocess
import sys
import time
import urllib.parse
import urllib.request
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo
from html.parser import HTMLParser

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from gemeinde import G  # noqa: E402  Gemeinde-Profil (modules/designwahl/gemeinden)

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
KEY_FILE = os.path.join(ROOT, 'secrets', 'bayerncloud_api_key')
# Datenordner gehört www-data → Schreiben über den Container (Host liest humhub-data/bayerncloud/daten.json)
OUT = os.path.join(ROOT, 'humhub-data', 'bayerncloud', 'daten.json')
OUT_CONTAINER = '/data/bayerncloud/daten.json'
# Von Hand geprüfte Berichtigungen veralteter Öffnungszeiten: ID → {geprueft, quelle, ersetzen: [[alt, neu], …]}
KORREKTUREN = os.path.join(ROOT, 'scripts', 'ausflug-korrekturen.json')
# Nur zum Entwickeln: Rohdaten in diesem Ordner zwischenspeichern/wiederverwenden (keine wiederholten Abrufe)
ROH_CACHE = os.environ.get('BCT_ROH_CACHE')
API = 'https://data.bayerncloud.digital/api/v4/endpoints/'
UA = 'UffiApp-Ausflugstipps/1.0 (uffni.app)'

# Ortsmitte und Umkreis aus dem Gemeinde-Profil
LAT, LNG = G.lat, G.lng
UMKREIS_M = G.umkreis_km * 1000
MAX_KM = G.umkreis_km + 5  # BayernCloud filtert Touren nach dem Verlauf; Start weiter weg → weglassen
SEITE = 100
PAUSE = 1.0           # Sekunden zwischen Abrufen (AGB: schonend abrufen)
VERANSTALTUNG_TAGE = 120
TEXT_MAX = 1500

# Endpunkte der BayernCloud → unsere Rubrik (Reihenfolge = Vorrang bei Einträgen in mehreren Listen)
ENDPUNKTE = [
    ('list_current_events', 'veranstaltungen'),
    ('list_tour', 'touren'),
    ('list_attractions', 'sehenswert'),
    ('list_nature', 'natur'),
    ('list_mobility', 'mobilitaet'),
    ('list_gastronomy', 'einkehren'),
    ('list_food', 'einkehren'),
    ('list_accommodation', 'uebernachten'),
]

LIZENZEN = {
    'creativecommons.org/publicdomain/zero/1.0': 'CC0 1.0',
    'creativecommons.org/licenses/by/4.0': 'CC BY 4.0',
    'creativecommons.org/licenses/by/3.0/de': 'CC BY 3.0 DE',
    'creativecommons.org/licenses/by-sa/4.0': 'CC BY-SA 4.0',
    'creativecommons.org/licenses/by-sa/3.0/de': 'CC BY-SA 3.0 DE',
    'www.govdata.de/dl-de/zero-2-0': 'DL-DE Zero 2.0',
    'www.govdata.de/dl-de/by-2-0': 'DL-DE BY 2.0',
}


class _Text(HTMLParser):
    BLOCK = {'p', 'br', 'li', 'div', 'h1', 'h2', 'h3', 'h4', 'tr'}

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.out = []

    def handle_starttag(self, tag, attrs):
        if tag in self.BLOCK:
            self.out.append('\n')
        if tag == 'li':
            self.out.append('• ')

    def handle_data(self, data):
        self.out.append(data)


def text(h):
    """HTML der BayernCloud → einfacher Text mit Absätzen"""
    if not h:
        return ''
    p = _Text()
    p.feed(str(h))
    t = ''.join(p.out).replace('\xa0', ' ')
    t = re.sub(r'[ \t]+', ' ', t)
    t = re.sub(r' *\n *', '\n', t)
    return re.sub(r'\n{3,}', '\n\n', t).strip()


def kuerzen(t, n=TEXT_MAX):
    if len(t) <= n:
        return t
    cut = t[:n].rsplit(' ', 1)[0]
    return cut.rstrip(' ,;:') + ' …'


def lizenz(url):
    u = re.sub(r'^https?://', '', (url or '').strip()).rstrip('/')
    return LIZENZEN.get(u)


def urheber(notiz, lic):
    """„CC BY-SA 4.0 Tourismusverband Romantisches Franken“ → „Tourismusverband Romantisches Franken“ (Lizenz steht extra)"""
    n = re.sub(r'\s+', ' ', (notiz or '').strip())
    for name in sorted(set(LIZENZEN.values()) | {lic}, key=len, reverse=True):
        if n.upper().startswith(name.upper()):
            n = n[len(name):]
            break
    else:
        n = re.sub(r'^(CC0|CC[ -]BY(-SA)?|DL-DE[^ ]*)( \d\.\d)?( DE)?\b', '', n, flags=re.I)
    return n.strip(' ,;:-–©').strip()


def km(lat, lng):
    r = 6371.0
    p1, p2 = math.radians(LAT), math.radians(lat)
    dp, dl = p2 - p1, math.radians(lng - LNG)
    a = math.sin(dp / 2) ** 2 + math.cos(p1) * math.cos(p2) * math.sin(dl / 2) ** 2
    return round(2 * r * math.asin(math.sqrt(a)), 1)


def abrufen(token, ep, include=None):
    """Alle Seiten eines Endpunkts im Umkreis"""
    q = [('filter[geo][in][perimeter][]', v) for v in (str(LNG), str(LAT), str(UMKREIS_M))]
    q += [('page[size]', str(SEITE)), ('language', 'de')]
    if include:
        q.append(('include', include))
    nr, alle = 1, []
    while True:
        url = API + ep + '?' + urllib.parse.urlencode(q + [('page[number]', str(nr))])
        req = urllib.request.Request(url, headers={'Authorization': 'Bearer ' + token, 'User-Agent': UA,
                                                  'Accept': 'application/json'})
        for versuch in range(3):
            try:
                with urllib.request.urlopen(req, timeout=180) as r:
                    d = json.load(r)
                break
            except Exception:
                if versuch == 2:
                    raise
                time.sleep(10 * (versuch + 1))
        alle += d.get('@graph', [])
        seiten = d.get('meta', {}).get('pages', 1)
        if nr >= seiten:
            return alle
        nr += 1
        time.sleep(PAUSE)


def punkt(x):
    g = x.get('geo')
    if isinstance(g, dict) and g.get('latitude') is not None:
        return float(g['latitude']), float(g['longitude'])
    if isinstance(g, dict) and g.get('line'):
        l = linie(x, 2)
        if l:
            return l[0][0], l[0][1]
    loc = x.get('location')
    if isinstance(loc, str):  # "POINT Z (lng lat h)"
        m = re.search(r'POINT\s*Z?\s*\(\s*([-\d.]+)\s+([-\d.]+)', loc)
        if m:
            return float(m.group(2)), float(m.group(1))
    if isinstance(loc, list):
        for l in loc:
            if isinstance(l, dict) and l.get('geo'):
                p = punkt(l)
                if p:
                    return p
    return None


def linie(x, max_punkte=250):
    """Tourverlauf als [[lat, lng], …], ausgedünnt für die Karte"""
    g = x.get('geo')
    s = g.get('line') if isinstance(g, dict) else None
    if not s:
        return None
    pts = [(float(b), float(a)) for a, b in re.findall(r'([-\d.]+)\s+([-\d.]+)(?:\s+[-\d.]+)?\s*[,)]', s)]
    if len(pts) < 2:
        return None
    step = max(1, math.ceil(len(pts) / max_punkte))
    dünn = pts[::step]
    if dünn[-1] != pts[-1]:
        dünn.append(pts[-1])
    return [[round(a, 5), round(b, 5)] for a, b in dünn]


def zusatz(x, name):
    for z in x.get('dc:additionalInformation') or []:
        if isinstance(z, dict) and z.get('name') == name and z.get('description'):
            return text(z['description'])
    return ''


def adresse(a):
    if not isinstance(a, dict):
        return {}
    return {
        'strasse': a.get('streetAddress') or '',
        'plz': a.get('postalCode') or '',
        'ort': a.get('addressLocality') or '',
        'telefon': a.get('telephone') or '',
        'web': a.get('url') or '',
    }


def zahl(v):
    if isinstance(v, list):
        v = v[0] if v else None
    if isinstance(v, dict):
        v = v.get('value')
    try:
        return float(v)
    except (TypeError, ValueError):
        return None


def termine(x, jetzt):
    """Kommende Termine [(start, ende)] aus dem Terminplan (eventSchedule = einzelne Termine);
    ohne Terminplan nur startDate/endDate, wenn die Spanne kurz ist (sonst ist es eine Reihe ohne Einzeltermine)."""
    tz = ZoneInfo('Europe/Berlin')  # Sommer- und Winterzeit
    out = []
    for s in x.get('eventSchedule') or []:
        if not isinstance(s, dict) or not s.get('startDate') or s.get('repeatFrequency'):
            continue
        try:
            a = datetime.fromisoformat(f"{s['startDate']}T{s.get('startTime') or '00:00'}")
            b = datetime.fromisoformat(f"{s.get('endDate') or s['startDate']}T{s.get('endTime') or '23:59'}")
        except ValueError:
            continue
        a, b = a.replace(tzinfo=tz), b.replace(tzinfo=tz)
        if b < a:  # z. B. 22:00–01:00
            b += timedelta(days=1)
        out.append((a, b))
    if not out and x.get('startDate'):
        try:
            a = datetime.fromisoformat(x['startDate'])
            b = datetime.fromisoformat(x.get('endDate') or x['startDate'])
        except ValueError:
            return []
        a, b = (t if t.tzinfo else t.replace(tzinfo=tz) for t in (a, b))
        if b - a <= timedelta(days=60):
            out.append((a, b))
    grenze = jetzt + timedelta(days=VERANSTALTUNG_TAGE)
    return sorted({(a, b) for a, b in out if b >= jetzt and a <= grenze})


def mobil_rubrik(name):
    n = name.lower()
    if any(w in n for w in ('ladestation', 'bike', 'bahnhof', 'parkplatz', 'stellplatz', 'taxi', 'verleih',
                            'rent', 'camping', 'e-auto', 'tankstelle', 'busbahnhof', 'p+r')):
        return 'mobilitaet'
    return 'freizeit'


def korrigieren(eid, t, _liste={}):
    """Veraltete Angaben berichtigen – nur solange der alte Text noch in der BayernCloud steht. Hat der Anbieter ihn
    dort geändert, gilt wieder das Original (Hinweis im Log: Korrektur prüfen/entfernen)."""
    if not _liste:
        try:
            _liste.update(json.load(open(KORREKTUREN, encoding='utf-8')))
        except Exception as ex:
            print(f'! {KORREKTUREN}: {ex}', file=sys.stderr)
            _liste[''] = {}
    k = _liste.get(eid)
    if not k:
        return t
    if not all(alt in t for alt, _ in k['ersetzen']):
        print(f"Hinweis: Korrektur passt nicht mehr, Original gilt: {k.get('name')} ({eid})", file=sys.stderr)
        return t
    for alt, neu in k['ersetzen']:
        t = t.replace(alt, neu)
    return t


def eintrag(x, rubrik, jetzt):
    lic = lizenz(x.get('sdLicense'))
    if not lic:
        return None
    p = punkt(x)
    if not p or km(*p) > MAX_KM:
        return None
    name = html.unescape((x.get('name') or '').strip())
    if not name:
        return None
    if rubrik == 'mobilitaet':
        rubrik = mobil_rubrik(name)
    if rubrik not in ('veranstaltungen', 'touren') and 'spielpl' in name.lower():
        rubrik = 'familie'
    beschreibung = text(x.get('description')) or zusatz(x, 'Kurzbeschreibung') or zusatz(x, 'Text')
    beschreibung = korrigieren(x['@id'], beschreibung)
    e = {
        'id': x['@id'],
        'rubrik': rubrik,
        'name': name,
        'text': kuerzen(beschreibung),
        'kurz': kuerzen(zusatz(x, 'Kurzbeschreibung') or beschreibung, 220),
        'lat': round(p[0], 6),
        'lng': round(p[1], 6),
        'km': km(*p),
        'lizenz': lic,
        'lizenz_url': x.get('sdLicense'),
        'urheber': urheber(x.get('copyrightNotice'), lic),
    }
    e.update(adresse(x.get('address')))
    if not e.get('web') and isinstance(x.get('sameAs'), str) and x['sameAs'].startswith('http'):
        e['web'] = x['sameAs']
    if re.fullmatch(r'https?://www\.uffenheim\.de/erleben/sport-freizeiteinrichtungen/freibad-hallenbad/?', e.get('web') or ''):
        e['web'] = 'https://www.uffenheim.de/erleben/sport-freizeiteinrichtungen/freibad'  # Seite der Stadt ist umgezogen
    if rubrik == 'veranstaltungen':
        t = termine(x, jetzt)
        if not t:
            return None
        e['start'], e['ende'] = t[0][0].isoformat(), t[0][1].isoformat()
        e['termine'] = [[a.isoformat(), b.isoformat()] for a, b in t[:8]]
        for l in x.get('location') or []:
            if isinstance(l, dict):
                e['ort_name'] = html.unescape(l.get('name') or '')
                a = adresse(l.get('address'))
                for k, v in a.items():
                    if v and not e.get(k):
                        e[k] = v
                break
    if rubrik == 'touren':
        laenge = zahl(x.get('dc:length') or x.get('length'))
        dauer = zahl(x.get('dc:duration') or x.get('duration'))
        e['laenge_km'] = round(laenge / 1000, 1) if laenge and laenge > 100 else laenge
        e['dauer_min'] = round(dauer) if dauer else None
        e['aufstieg_m'] = round(zahl(x.get('dc:ascent') or x.get('ascent')) or 0) or None
        e['rundweg'] = bool(x.get('odta:circularTrail'))
        e['linie'] = linie(x)
    if rubrik == 'veranstaltungen' and not e.get('ort'):
        # Ortsname aus „Ort: Titel“ (so benennen die Tourismusverbände viele Veranstaltungen)
        m = re.match(r'^([A-ZÄÖÜ][\wäöüß .-]{2,30}):\s', name)
        if m:
            e['ort'] = m.group(1)
    return e


def schluessel(name):
    n = name.lower().translate(str.maketrans({'ä': 'ae', 'ö': 'oe', 'ü': 'ue', 'ß': 'ss'}))
    return re.sub(r'[^a-z0-9]+', ' ', n).strip()


RANG = {'sehenswert': 0, 'touren': 1, 'natur': 2, 'familie': 3, 'einkehren': 4, 'uebernachten': 5,
        'freizeit': 6, 'mobilitaet': 7}


def doppelte_weg(liste):
    """Gleicher Ort aus verschiedenen Quellen (z. B. „Franken-Therme“ / „Franken-Therme Bad Windsheim“):
    höchstens 300 m auseinander, der kürzere Name steckt im längeren und macht mindestens die Hälfte davon aus
    → den Eintrag mit mehr Text behalten."""
    weg = set()
    orte = [e for e in liste if e['rubrik'] != 'veranstaltungen']
    for i, a in enumerate(orte):
        if a['id'] in weg:
            continue
        ka = schluessel(a['name'])
        for b in orte[i + 1:]:
            if b['id'] in weg or abs(a['lat'] - b['lat']) > 0.003 or abs(a['lng'] - b['lng']) > 0.005:
                continue
            kb = schluessel(b['name'])
            kurz, lang = sorted((ka, kb), key=len)
            if kurz not in lang or len(kurz) < 0.5 * len(lang):  # „Geslau“ ≠ „Spielplatz Eichenstraße Geslau“
                continue
            dx = (a['lng'] - b['lng']) * 72.0
            dy = (a['lat'] - b['lat']) * 111.0
            if dx * dx + dy * dy > 0.09:
                continue
            if ('spielpl' in ka) != ('spielpl' in kb):
                continue
            # Vorrang: Sehenswertes vor Ortseintrag („Burg Colmberg“ vor „Colmberg“), sonst mehr Text
            rang = lambda e: (RANG.get(e['rubrik'], 9), -len(e['text']))
            schwach = b if rang(a) <= rang(b) else a
            weg.add(schwach['id'])
            if schwach is a:
                break
    return [e for e in liste if e['id'] not in weg], len(weg)


def rueckhalt(liste):
    """Liefert eine Rubrik plötzlich weniger als die Hälfte (Störung der Schnittstelle), höchstens 3 Läufe lang den
    bisherigen Stand dieser Rubrik behalten. Veranstaltungen ausgenommen (Zahl schwankt, Termine laufen ab)."""
    try:
        with open(os.path.join(os.environ.get('INSTANZ') or ROOT, 'humhub-data', 'bayerncloud', 'daten.json'), encoding='utf-8') as f:
            alt = json.load(f)
    except (OSError, ValueError):
        return liste, {}
    behalten = {}
    for r in {e['rubrik'] for e in alt.get('eintraege', [])} - {'veranstaltungen'}:
        vorher = [e for e in alt['eintraege'] if e['rubrik'] == r]
        jetzt = [e for e in liste if e['rubrik'] == r]
        mal = (alt.get('behalten') or {}).get(r, 0) + 1
        if len(vorher) >= 10 and len(jetzt) < len(vorher) / 2 and mal <= 3:
            print(f'! {r}: nur {len(jetzt)} statt {len(vorher)} Einträge – bisheriger Stand bleibt ({mal}. Mal)', file=sys.stderr)
            neu = {e['id'] for e in liste}
            liste = liste + [e for e in vorher if e['id'] not in neu]
            behalten[r] = mal
    return liste, behalten


def main():
    probe = '--probe' in sys.argv
    token = open(KEY_FILE).read().strip()
    jetzt = datetime.now(timezone.utc)
    daten, zaehler, gesehen = {}, {}, set()
    for ep, rubrik in ENDPUNKTE:
        include = 'location,eventSchedule' if rubrik == 'veranstaltungen' else None
        cache = os.path.join(ROH_CACHE, ep + '.json') if ROH_CACHE else None
        if cache and os.path.exists(cache):
            roh = json.load(open(cache, encoding='utf-8'))
        else:
            roh = abrufen(token, ep, include)
            if cache:
                json.dump(roh, open(cache, 'w', encoding='utf-8'), ensure_ascii=False)
        neu = 0
        for x in roh:
            if x.get('@id') in daten:
                continue
            try:
                e = eintrag(x, rubrik, jetzt)
            except Exception as ex:  # ein fehlerhafter Datensatz darf nicht den ganzen Abruf abbrechen
                print(f"! {ep} {x.get('@id')}: {type(ex).__name__}: {ex}", file=sys.stderr)
                continue
            if e and rubrik == 'veranstaltungen':
                doppelt = (e['name'].lower(), e['start'])
                if doppelt in gesehen:
                    continue
                gesehen.add(doppelt)
            if e:
                daten[e['id']] = e
                neu += 1
        zaehler[ep] = (len(roh), neu)
        time.sleep(PAUSE)
    liste, doppelt = doppelte_weg(sorted(daten.values(), key=lambda e: (e['rubrik'], e.get('start', ''), e['km'])))
    liste, behalten = rueckhalt(liste)
    rubriken = {}
    for e in liste:
        rubriken[e['rubrik']] = rubriken.get(e['rubrik'], 0) + 1
    stamp = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
    info = ', '.join(f'{ep} {a}/{b}' for ep, (a, b) in zaehler.items()) + f', {doppelt} doppelt'
    if probe:
        print(f'{stamp}: Probe – {len(liste)} Einträge {rubriken} ({info})')
        return
    if len(liste) < 50:
        raise RuntimeError(f'nur {len(liste)} Einträge – alte Datei bleibt ({info})')
    inhalt = json.dumps({'stand': datetime.now().astimezone().isoformat(timespec='seconds'),
                   'quelle': 'BayernCloud Tourismus (data.bayerncloud.digital)',
                   'mitte': [LAT, LNG], 'umkreis_km': UMKREIS_M // 1000,
                   'behalten': behalten, 'eintraege': liste}, ensure_ascii=False, separators=(',', ':'))
    subprocess.run(['docker', 'compose', 'exec', '-T', '-u', 'www-data', 'humhub', 'sh', '-c',
                    f'mkdir -p {os.path.dirname(OUT_CONTAINER)} && cat > {OUT_CONTAINER}.neu && mv {OUT_CONTAINER}.neu {OUT_CONTAINER}'],
                   input=inhalt.encode("utf-8"), cwd=os.environ.get("INSTANZ") or ROOT, check=True)  # INSTANZ: Compose-Ordner einer Gemeinde-Instanz
    print(f'{stamp}: {len(liste)} Einträge {rubriken} ({info})')


if __name__ == '__main__':
    try:
        main()
    except Exception as ex:
        print(f'{datetime.now():%Y-%m-%d %H:%M:%S}: FEHLER {type(ex).__name__}: {ex}', file=sys.stderr)
        sys.exit(1)
