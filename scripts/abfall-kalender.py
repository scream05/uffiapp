#!/usr/bin/env python3
"""Abfallkalender der Gemeinde erzeugen (Vorgabe: Uffenheim; andere Instanzen über GEMEINDE=<slug> und den
Abschnitt „abfall“ im Gemeinde-Profil: ort, adressen [[Straße, Nr.], …] – die erste, die das Portal kennt, zählt –,
gelb_geteilt (nur Uffenheim: Gelbe Tonne Kernstadt/Ortsteile), ausgabe (Ordner, ~ erlaubt)).

Bei Uffenheim:

Holt die Leerungstermine für zwei Referenzadressen (Kernstadt / Ortsteil) aus dem
Abfallportal des Landkreises Neustadt a.d.Aisch-Bad Windsheim und schreibt daraus
abfall/abfall.ics. Öffentlich unter https://uffni.app/abfall/abfall.ics,
von dort liest sie auch das Modul External Calendar.

Restmüll, Bio und Papier sind in ganz Uffenheim gleich, nur die Gelbe Tonne kommt in
den Ortsteilen einen Tag später (Stand 2026-09, Abgleich aller 154 Straßen).
Termine werden ganztägig und mit stabiler UID ausgegeben, damit der Kalender beim
nächtlichen Abgleich nicht alles neu anlegt.
"""
import hashlib
import html
import http.cookiejar
import os
import re
import sys
import urllib.parse
import urllib.request
from datetime import datetime, timezone

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from gemeinde import G  # noqa: E402

BASE = "https://sperrmuell.kreis-nea.de/WasteManagementNeustadt/WasteManagementServlet"
PORTAL = "https://www.kreis-nea.de/lebenslagen/abfallwirtschaft/abfalltermine"
ABFALL = G.get("abfall", {}) or {}
OUT = os.path.join(os.path.expanduser(os.environ.get("ABFALL_AUSGABE") or ABFALL.get("ausgabe")
                                      or os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "abfall")), "abfall.ics")
ORT = ABFALL.get("ort", G.name)
# Gelbe Tonne in Kernstadt und Ortsteilen an verschiedenen Tagen (nur Uffenheim)
GETEILT = bool(ABFALL.get("gelb_geteilt", G.slug == "uffenheim"))
NAME = G.name

KERNSTADT = ("Albrecht-Dürer-Str.", "30")
ORTSTEIL = ("Custenlohr (Custenlohr)", "1")
# Gemeinde ohne Gebiete: Liste möglicher Referenzadressen, die erste mit Terminliste zählt
ADRESSEN = [tuple(a) for a in ABFALL.get("adressen", [])]

# Tonnenart im Portal -> (Titel im Kalender, aus welcher Adresse)
TYPES = {
    "Restmuelltonne": [("Restmüll", KERNSTADT)],
    "Biotonne": [("Biotonne", KERNSTADT)],
    "Papiertonne": [("Papiertonne", KERNSTADT)],
    "Gelbe Tonne": [("Gelbe Tonne – Kernstadt", KERNSTADT), ("Gelbe Tonne – Ortsteile", ORTSTEIL)],
    "Muellgebuehren": [("Müllgebühren fällig", KERNSTADT)],
}
# Zusätzlich je Tonnenart eine eigene Datei (abfall/abfall-<name>.ics), damit HumHub jede Art
# als eigenen Kalender in eigener Farbe zeigt; Zuordnung über den Anfang des Titels
FILES = {
    "restmuell": "Restmüll",
    "bio": "Biotonne",
    "papier": "Papiertonne",
    "gelb": "Gelbe Tonne",
    "gebuehren": "Müllgebühren",
}


def fields(page):
    f = {}
    for m in re.finditer(r'<INPUT[^>]*NAME="([^"]+)"[^>]*>', page, re.I):
        tag = m.group(0)
        if re.search(r'TYPE="checkbox"', tag, re.I):
            continue
        v = re.search(r'VALUE="([^"]*)"', tag, re.I)
        f[m.group(1)] = html.unescape(v.group(1)) if v else ""
    return f


def fetch_ics(street, number):
    """Regel: alle Termine ab heute, einschließlich des nächsten Jahres, sobald das Portal es anbietet.
    Das Portal liefert je Abruf nur ein Jahr, deshalb jeden angebotenen Zeitraum einzeln holen."""
    ics, angeboten, gewaehlt = fetch_zeitraum(street, number)
    heute = datetime.now()
    for zeitraum in angeboten:
        if zeitraum == gewaehlt:
            continue
        try:
            ics += "\n" + fetch_zeitraum(street, number, zeitraum)[0]
        except RuntimeError as e:
            # Ende Dezember kann das laufende Jahr leer sein; sonst abbrechen, dann bleibt die alte Datei stehen
            if not (heute.month == 12 and str(heute.year) in zeitraum):
                raise
            print("Hinweis: %s ohne Termine: %s" % (zeitraum, e), file=sys.stderr)
    return ics


def fetch_zeitraum(street, number, zeitraum=None):
    """(iCal-Text, angebotene Zeiträume, abgerufener Zeitraum); ohne Angabe der im Portal vorgewählte."""
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def post(data):
        with opener.open(BASE, urllib.parse.urlencode(data).encode(), timeout=60) as r:
            return r.read().decode("utf-8", "replace")

    with opener.open(BASE + "?SubmitAction=wasteDisposalServices&InFrameMode=TRUE", timeout=60) as r:
        page = r.read().decode("utf-8", "replace")
    radios = [t for t in re.findall(r"<INPUT[^>]*>", page, re.I) if re.search(r'NAME="Zeitraum"', t, re.I)]
    wert = {t: html.unescape(re.search(r'VALUE="([^"]*)"', t, re.I).group(1)) for t in radios}
    angeboten = list(wert.values())
    # Die Jahresauswahl gibt es nur, solange das Portal zwei Jahre anbietet (etwa im Dezember). Sonst ohne Zeitraum
    # abrufen; hat sich die Seite wirklich geändert, fehlt unten die Terminliste und die alte Datei bleibt stehen.
    if zeitraum is None and angeboten:
        zeitraum = next((wert[t] for t in radios if re.search(r"\bCHECKED\b", t, re.I)), angeboten[-1])
    auswahl = {"Zeitraum": zeitraum} if zeitraum is not None else {}
    f = fields(page)
    f.update(Ort=ORT, SubmitAction="CITYCHANGED", **auswahl)
    f = fields(post(f))
    f.update(Ort=ORT, Strasse=street, Hausnummer=number, SubmitAction="forward", **auswahl)
    for i in range(1, 12):
        f["ContainerGewaehlt_%d" % i] = "on"
    page = post(f)
    if "filedownload_ICAL" not in page:
        raise RuntimeError("Keine Terminliste für %s %s" % (street, number))
    f = fields(page)
    f["SubmitAction"] = "filedownload_ICAL"
    ics = post(f)
    if "BEGIN:VCALENDAR" not in ics:
        raise RuntimeError("Keine iCal-Datei für %s %s" % (street, number))
    return ics, angeboten, zeitraum


def events(ics):
    """(Tonnenart, Datum) aus der iCal-Datei des Portals."""
    for block in re.findall(r"BEGIN:VEVENT(.*?)END:VEVENT", ics.replace("\r\n ", "").replace("\n ", ""), re.S):
        summary = re.search(r"^SUMMARY[^:]*:(.*)$", block, re.M)
        start = re.search(r"^DTSTART[^:]*:(\d{8})", block, re.M)
        if summary and start:
            yield summary.group(1).strip(), start.group(1)


def write(path, calname, found):
    stamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    lines = [
        "BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Uffni.App//Abfallkalender %s//DE" % NAME,
        "CALSCALE:GREGORIAN", "X-WR-CALNAME:" + calname.replace(",", "\\,"), "X-WR-TIMEZONE:Europe/Berlin",
    ]
    desc = (("Stadtweite" if G.art == "Stadt" else "Gemeindeweite") + " Abfuhrtermine. Termine für die eigene Adresse und Erinnerungen: " + PORTAL).replace(",", "\\,")
    for day, title in found:
        uid = hashlib.sha1(("%s|%s" % (day, title)).encode()).hexdigest()[:16]
        nextday = datetime.strptime(day, "%Y%m%d").toordinal() + 1
        lines += [
            "BEGIN:VEVENT",
            "UID:%s@abfall.rundumuffni.de" % uid,
            "DTSTAMP:" + stamp,
            # Ohne LAST-MODIFIED bricht External Calendar bei der Anzeige ab
            "LAST-MODIFIED:" + stamp,
            "DTSTART;VALUE=DATE:" + day,
            "DTEND;VALUE=DATE:" + datetime.fromordinal(nextday).strftime("%Y%m%d"),
            "SUMMARY:" + title,
            "DESCRIPTION:" + desc,
            "TRANSP:TRANSPARENT",
            "END:VEVENT",
        ]
    lines.append("END:VCALENDAR")

    os.makedirs(os.path.dirname(path), exist_ok=True)
    tmp = path + ".tmp"
    with open(tmp, "w", encoding="utf-8", newline="\r\n") as fh:
        fh.write("\n".join(lines) + "\n")
    os.replace(tmp, path)


def carry_over(found, path=OUT):
    """Künftige Termine aus der bisherigen Datei, die das Portal nicht mehr liefert."""
    try:
        with open(path, encoding="utf-8") as fh:
            old = list(events(fh.read()))
    except FileNotFoundError:
        return set()
    today = datetime.now().strftime("%Y%m%d")
    first = {}
    for day, title in found:
        if day >= today:
            first[title] = min(day, first.get(title, day))
    return {(day, title) for title, day in old
            if day >= today and day < first.get(title, "99999999") and (day, title) not in found}


def main():
    types = TYPES
    if GETEILT:
        sources = {KERNSTADT: fetch_ics(*KERNSTADT), ORTSTEIL: fetch_ics(*ORTSTEIL)}
    else:
        # Überall gleiche Tage (Hemmersheim, Abgleich aller Straßen 20.12.2026): eine Adresse genügt
        sources, fehler = {}, []
        for addr in ADRESSEN:
            try:
                sources = {"alle": fetch_ics(*addr)}
                break
            except RuntimeError as e:
                fehler.append(str(e))
        if not sources:
            raise RuntimeError("Keine Referenzadresse lieferte Termine: %s" % "; ".join(fehler or ["abfall.adressen fehlt"]))
        types = {key: [(title.split(" – ")[0], "alle")] for key, ((title, _),) in
                 ((k, v[:1]) for k, v in TYPES.items())}
    found = set()
    for key, targets in types.items():
        for title, addr in targets:
            for summary, day in events(sources[addr]):
                if summary.startswith(key):
                    found.add((day, title))
    if len({t for _, t in found}) < 4:
        # Lieber alte Datei behalten als einen halbleeren Kalender ausliefern
        raise RuntimeError("Zu wenige Tonnenarten gefunden: %s" % sorted({t for _, t in found}))

    # fetch_ics holt alle angebotenen Jahre. Falls das laufende Jahr im Dezember schon fehlt: bekannte künftige Termine aus der bisherigen Datei
    # deshalb behalten, soweit sie vor dem ersten neuen Termin derselben Tonnenart liegen.
    found |= carry_over(found)

    write(OUT, "Abfuhrtermine " + NAME, sorted(found))
    # Abos für Bürger: alle Tonnen, Gelbe Tonne nur für den eigenen Bereich
    if GETEILT:
        for name, label, ohne in (("kernstadt", "Kernstadt", "Gelbe Tonne – Ortsteile"),
                                  ("ortsteile", "Ortsteile", "Gelbe Tonne – Kernstadt")):
            write(OUT.replace("abfall.ics", "abfall-%s.ics" % name), "Abfuhrtermine %s – %s" % (NAME, label),
                  sorted(e for e in found if e[1] != ohne))
    for name, prefix in FILES.items():
        teil = sorted(e for e in found if e[1].startswith(prefix))
        if teil or GETEILT:  # ohne Termine (z. B. keine Müllgebühren im Portal) keine leere Datei
            write(OUT.replace("abfall.ics", "abfall-%s.ics" % name), "Abfuhrtermine %s – %s" % (NAME, prefix), teil)
    print("%s: %d Termine geschrieben" % (datetime.now().strftime("%F %T"), len(found)))


if __name__ == "__main__":
    try:
        main()
    except Exception as e:
        print("%s: FEHLER %s" % (datetime.now().strftime("%F %T"), e), file=sys.stderr)
        sys.exit(1)
