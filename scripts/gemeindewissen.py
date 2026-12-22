#!/usr/bin/env python3
"""Wissen für den KI-Assistenten einer weiteren Gemeinde-Instanz von deren Website holen (Mandantenfähigkeit).

Uffenheim nutzt scripts/stadtwissen.py (eigens auf uffenheim.de zugeschnitten). Kleinere Gemeinden haben einfachere
Websites (z. B. Joomla): Dieses Skript liest alle Seiten unterhalb von profil „wissen.start“ (Links folgen, 1 Abruf/s),
wandelt den <main>-Bereich mit denselben Bausteinen wie stadtwissen.py in Markdown, holt ausgewählte PDFs als Text und
baut den Suchindex (.abschnitte.json, Vektoren vom gemeinsamen Embedding-Dienst).

Aufruf:  GEMEINDE=hemmersheim scripts/gemeindewissen.py [--aufraeumen] [Zielordner]   (Vorgabe ~/gemeinden/<slug>/wissen)
Die Instanz bindet den Ordner als /srv/wissen ein (instanzen/vorlage/compose.yml). Seiten, die die Gemeinde entfernt
hat, werden auch hier gelöscht – aber nie wegen einer Störung: War beim Lesen eine Seite nicht erreichbar, verschwindet
nur, was die Website ausdrücklich als entfernt meldet (404/410). Fiele auf einmal mehr als ein Drittel weg (Wartungsseite,
Umbau der Website), bleibt alles stehen, bis jemand mit --aufraeumen bestätigt. Kein Git: der Ordner enthält Namen (Gemeinderat, Protokolle) und gehört nicht ins Repo.

Profil (gemeinden/<slug>/gemeinde.json), Abschnitt „wissen“:
  start          URL-Präfix, unterhalb dessen Seiten gelesen werden (Pflicht)
  ohne           Regex: Seiten-URLs, die übersprungen werden (Formulare, Druckansichten …)
  nur_links      Regex: Seiten, deren Links verfolgt, die selbst aber nicht gespeichert werden (Listen, Blättern)
  pdf            Regex: PDF-URLs, deren Text übernommen wird (andere PDFs bleiben nur verlinkt)
  pdf_personen   Regex: PDFs (z. B. Mitteilungsblatt), aus denen Personenangaben entfernt werden
  immer          Regex: Seiten, die Uffi immer im Prompt hat (Kontakt/Öffnungszeiten)
"""
import html
import http.client
import json
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from gemeinde import G  # noqa: E402
import stadtwissen as sw  # noqa: E402  Bausteine (Markdown, PDF-Text, Abschnitte, Vektoren)

CFG = G.get('wissen') or {}
if not CFG.get('start'):
    sys.exit(f'Profil {G.slug}: „wissen.start“ fehlt')
START = CFG['start']
HOST = urllib.parse.urlparse(START).netloc
AUFRAEUMEN = '--aufraeumen' in sys.argv
ARGS = [a for a in sys.argv[1:] if not a.startswith('--')]
ROOT = os.path.abspath(ARGS[0] if ARGS else os.path.expanduser(f'~/gemeinden/{G.slug}/wissen'))
UA = {'User-Agent': 'uffni.app Stadtwissen'}
DATEIEN = re.compile(r'\.(jpe?g|png|gif|ico|css|js|svg|docx?|xlsx?|zip|mp4|webp)(\?|$)', re.I)
OHNE = re.compile(CFG.get('ohne') or r'(?!)', re.I)
PDF = re.compile(CFG.get('pdf') or r'(?!)', re.I)
PDF_PERSONEN = re.compile(CFG.get('pdf_personen') or r'(?!)', re.I)
NUR_LINKS = re.compile(CFG.get('nur_links') or r'(?!)', re.I)
IMMER = re.compile(CFG.get('immer') or r'(?!)', re.I)
MAX_SEITEN = 600
MAX_STOERUNGEN = 5  # so viele Seiten hintereinander nicht erreichbar → Website gestört, Abbruch ohne Änderung

# Bausteine aus stadtwissen.py auf diesen Ordner und diese Website umlenken
sw.ROOT, sw.BASE = ROOT, START
sw.INDEX_FILE = os.path.join(ROOT, '.abschnitte.json')
sw.BLOCKLIST = os.path.join(ROOT, '..', 'wissen-sperrliste.txt')  # Widersprüche (Art. 21 DSGVO), je Zeile ein Begriff


def normal(url):
    """Einheitliche URL: https, Host wie in „start“ (www/ohne www), ohne Anker, &amp; aufgelöst."""
    url = urllib.parse.urljoin(START, html.unescape(url)).split('#')[0]
    url = urllib.parse.quote(url, safe=':/?&=%#+,;@~')  # Umlaute in Dateinamen
    p = urllib.parse.urlparse(url)
    if p.netloc.removeprefix('www.') == HOST.removeprefix('www.'):
        url = p._replace(scheme='https', netloc=HOST).geturl()
    return url


def entfernt(e):
    """Meldet die Website die Adresse ausdrücklich als nicht (mehr) vorhanden?"""
    return isinstance(e, urllib.error.HTTPError) and e.code in (404, 410)


def stoerung(e):
    """Netz- oder Serverfehler: sagt nichts darüber, ob es die Seite noch gibt (anders als 404 oder ein kaputter Link)"""
    return not entfernt(e) and isinstance(e, (OSError, http.client.HTTPException)) and not isinstance(e, http.client.InvalidURL)


def holen(url, versuche=3):
    """HTML einer Seite (None = kein HTML); Netz- und Serverfehler werden wiederholt, 4xx außer 429 nicht"""
    req = urllib.request.Request(url, headers=UA)
    for i in range(1, versuche + 1):
        try:
            with urllib.request.urlopen(req, timeout=30) as r:
                typ = r.headers.get('Content-Type', '')
                body = r.read().decode('utf-8', 'replace') if 'html' in typ else None
            time.sleep(1)  # Website der Gemeinde schonen
            return body
        except Exception as e:
            endgueltig = isinstance(e, urllib.error.HTTPError) and e.code < 500 and e.code != 429
            if endgueltig or not stoerung(e) or i == versuche:
                raise
        time.sleep(5 * i)


def ist_weg(url):
    """Einzelne Adresse nachfragen: True nur bei 404/410, im Zweifel (Fehler, Zeitüberschreitung) False"""
    try:
        with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=30):
            return False
    except Exception as e:
        return entfernt(e)
    finally:
        time.sleep(1)


def spalten_trennen(seite):
    """Eine Seite aus „pdftotext -layout“ mit zwei Spalten (Mitteilungsblatt) links-dann-rechts lesen: gesucht wird die
    Zeichenposition nahe der Mitte, an der fast alle Zeilen eine Lücke (≥ 2 Leerzeichen) haben. Ohne klare Lücke bleibt
    die Seite unverändert (einspaltig oder Tabelle)."""
    zeilen = seite.split('\n')
    voll = [z for z in zeilen if z.strip()]
    breite = max((len(z) for z in voll), default=0)
    if len(voll) < 8 or breite < 60:
        return seite
    beste, quote = None, 0.0
    for x in range(int(breite * 0.3), int(breite * 0.7)):
        frei = sum(1 for z in voll if len(z) <= x or z[x - 1:x + 1].strip() == '')
        if frei / len(voll) > quote:
            beste, quote = x, frei / len(voll)
    if quote < 0.9:
        return seite
    links = [z[:beste].rstrip() for z in zeilen]
    rechts = [z[beste:].strip() for z in zeilen]
    return '\n'.join(l.strip() for l in links) + '\n\n' + '\n'.join(rechts)


def pdf_fliesstext(url):
    """Text eines PDFs in Lesereihenfolge: „-layout“ hält den Blocksatz zusammen, spalten_trennen() löst zweispaltige
    Seiten (Mitteilungsblatt) auf; Scans per Texterkennung über stadtwissen.pdf_text."""
    text, _ = sw.pdf_text(url)
    text = '\n\n'.join(spalten_trennen(seite) for seite in text.split('\f'))
    text = re.sub(r'(\w)-\n(\w)', r'\1\2', text)  # Silbentrennung
    return re.sub(r'\n{3,}', '\n\n', re.sub(r'[ \t]{2,}', ' ', text)).strip()


def rel_fuer(url, endung='.md'):
    pfad = urllib.parse.urlparse(url)
    teil = (pfad.path[len(urllib.parse.urlparse(START).path):] + ('-' + pfad.query if pfad.query else ''))
    teil = re.sub(r'^index\.php/?', '', teil.strip('/')) or 'start'
    teil = '/'.join(re.sub(r'[^a-z0-9äöüß-]+', '-', t.lower()).strip('-') or 'x' for t in teil.split('/'))
    return teil[:180] + endung


def seiten():
    """Alle HTML-Seiten unter START: [(url, html)], gefundene PDF-Links {url: Linktext}, dazu die Adressen, die gerade
    nicht erreichbar waren, und ob wirklich alles gelesen wurde (sonst fehlen auch die Links der ausgefallenen Seiten)."""
    gesehen, offen, out, pdfs, gestoert, folge = set(), [START], [], {}, set(), 0
    while offen and len(gesehen) < MAX_SEITEN:
        url = offen.pop(0)
        if url in gesehen:
            continue
        gesehen.add(url)
        try:
            body = holen(url)
        except Exception as e:  # einzelne tote Links nicht als Abbruch werten
            print(f'! {url}: {e}', file=sys.stderr)
            if stoerung(e):
                gestoert.add(url)
                folge += 1
                if url == START or folge >= MAX_STOERUNGEN:
                    sys.exit('Website nicht erreichbar – Abbruch, nichts geändert.')
            continue
        folge = 0
        if body is None:
            continue
        out.append((url, body))
        for href, text in re.findall(r'<a\b[^>]*href="([^"#][^"]*)"[^>]*>(.*?)</a>', body, re.S):
            u = normal(href)
            if u.lower().split('?')[0].endswith('.pdf'):
                if urllib.parse.urlparse(u).netloc == HOST:
                    pdfs.setdefault(u, sw.clean(re.sub(r'<[^>]+>', ' ', text)))
            elif u.startswith(START) and not DATEIEN.search(u) and not OHNE.search(u) and u not in gesehen:
                offen.append(u)
    return out, pdfs, gestoert, not gestoert and not set(offen) - gesehen


def json_schreiben(datei, daten):
    with open(datei + '.neu', 'w', encoding='utf-8') as f:
        json.dump(daten, f, ensure_ascii=False)
    os.replace(datei + '.neu', datei)


def aufraeumen(rels, gestoert, vollstaendig):
    """Dateien löschen, deren Seite es nicht mehr gibt. → {rel: Quelle} der Dateien, die dieser Lauf nicht neu geschrieben
    hat, die aber bleiben (und im Suchindex bleiben müssen)."""
    behalten, vorhanden, uebrig = set(rels), 0, {}
    for wurzel, _, dateien in os.walk(ROOT):
        for d in dateien:
            if not d.endswith('.md'):
                continue
            vorhanden += 1
            rel = os.path.relpath(os.path.join(wurzel, d), ROOT)
            if rel in behalten:
                continue
            try:
                with open(os.path.join(ROOT, rel), encoding='utf-8') as f:
                    uebrig[rel] = sw.kopf_teilen(f.read())[0].get('quelle', '')
            except ValueError as e:  # fremde oder beschädigte Datei: nicht anfassen, auch nicht in den Index
                print(f'! {rel}: {e} – bleibt liegen, nicht im Suchindex', file=sys.stderr)
    if vollstaendig:
        weg = {rel for rel, url in uebrig.items() if url not in gestoert}
        if len(weg) > max(5, vorhanden / 3) and not AUFRAEUMEN:
            print(f'! {len(weg)} von {vorhanden} Dateien fielen weg – nicht gelöscht. Stimmt das (Website umgebaut)? '
                  'Dann mit --aufraeumen starten.', file=sys.stderr)
            weg = set()
    else:
        # Lücken beim Lesen: jede fehlende Seite einzeln nachfragen
        weg = {rel for rel, url in uebrig.items() if url and url not in gestoert and ist_weg(url)}
    for rel in sorted(weg):
        os.remove(os.path.join(ROOT, rel))
        print(f'- {rel}')
    bleibt = {rel: url for rel, url in uebrig.items() if rel not in weg}
    sperre = sw.blocked()  # neue Widersprüche gelten auch für Dateien, die gerade nicht neu geschrieben werden
    for rel in bleibt if sperre else ():
        pfad = os.path.join(ROOT, rel)
        with open(pfad, encoding='utf-8') as f:
            raw = f.read()
        kopf = raw[:len(raw) - len(sw.kopf_teilen(raw)[1])]
        neu = kopf + '\n'.join(z for z in raw[len(kopf):].split('\n') if not any(b in z.lower() for b in sperre))
        if neu != raw:
            with open(pfad, 'w', encoding='utf-8') as f:
                f.write(neu)
    return bleibt


def main():
    os.makedirs(ROOT, exist_ok=True)
    liste, pdfs, gestoert, vollstaendig = seiten()
    if len(liste) < 5:
        sys.exit(f'Nur {len(liste)} Seiten gelesen – Website gestört? Nichts geändert.')
    rels, titel_gesehen = [], {}
    for url, body in liste:
        if NUR_LINKS.search(url):
            continue
        titel, md = sw.page_markdown(url, body)
        md = re.sub(r'^#\s*$', '', md, flags=re.M).strip()
        # Joomla: leere <h1>, Seitentitel steht im <title> (sonst Kürzel aus der URL wie „muellabfuhr“)
        kopf = sw.clean(re.search(r'<title>(.*?)</title>', body, re.S).group(1)) if '<title>' in body else ''
        if kopf and kopf != G.name_voll and re.fullmatch(r'[a-z0-9äöüß-]+', titel):
            titel = kopf
        titel = re.sub(r'^\d+-', '', titel).replace('-', ' ') if re.fullmatch(r'[\w-]+', titel) else titel
        if len(re.sub(r'\[[^\]]*\]\([^)]*\)|\s', '', md)) < 40:  # nur Links/Navigation
            continue
        schluessel = (titel, md)
        if schluessel in titel_gesehen:  # gleiche Seite unter zweiter Adresse (?showall, Kategorie-Ansicht …)
            continue
        titel_gesehen[schluessel] = url
        rels.append(sw.write(rel_fuer(url), titel, url, md, always=bool(IMMER.search(url)))[0])

    cache_datei = os.path.join(ROOT, '.pdf-cache.json')
    cache = json.load(open(cache_datei, encoding='utf-8')) if os.path.exists(cache_datei) else {}
    neu_cache = {}
    for url, linktext in sorted(pdfs.items()):
        if not PDF.search(url):
            continue
        try:
            if url in cache:
                text = cache[url]
            else:
                if re.search(r'satzung', url + linktext, re.I):
                    text = sw.clean_statute(sw.pdf_text(url)[0])
                else:
                    text = pdf_fliesstext(url)
            neu_cache[url] = text
        except Exception as e:
            print(f'! PDF {url}: {e}', file=sys.stderr)
            if not entfernt(e):  # Störung oder unlesbar: bisherigen Text behalten
                gestoert.add(url)
            continue
        if len(text) < 100:
            continue
        if PDF_PERSONEN.search(url):
            text = sw.personen_entfernen(text)
        name = re.sub(r'\.pdf$', '', linktext or urllib.parse.unquote(url.rsplit('/', 1)[-1]), flags=re.I).strip()
        rels.append(sw.write(rel_fuer(url).replace('.pdf.md', '.md'), name, url,
                             'Text automatisch aus dem PDF der Gemeinde erzeugt; verbindlich ist das Original-PDF.\n\n'
                             + text)[0])
    json_schreiben(cache_datei, {**cache, **neu_cache})  # gleich sichern: Texterkennung dauert

    bleibt = aufraeumen(rels, gestoert, vollstaendig)
    quellen = set(bleibt.values())
    json_schreiben(cache_datei, {**{u: t for u, t in cache.items() if u in quellen}, **neu_cache})
    neu = sw.update_index(rels + list(bleibt))
    print(f'{G.slug}: {len(rels)} Seiten/PDFs, {neu} Abschnitte neu berechnet → {ROOT}'
          + (f'; {len(bleibt)} bisherige Dateien behalten ({len(gestoert)} Adressen nicht erreichbar)' if bleibt or gestoert else ''))


if __name__ == '__main__':
    main()
