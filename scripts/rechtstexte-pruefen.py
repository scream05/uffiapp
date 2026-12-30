#!/usr/bin/env python3
"""Übersetzte Rechtstexte (legal/<name>.<sprache>.md) gegen das deutsche Original prüfen.

  scripts/rechtstexte-pruefen.py             alles prüfen (Aufbau, Platzhalter, Links, Zahlen, deutsche Reste, Stand)
  scripts/rechtstexte-pruefen.py uk          nur eine Sprache
  scripts/rechtstexte-pruefen.py --stand     nach dem Nachziehen der Übersetzungen: aktuellen deutschen Stand vermerken

legal/uebersetzungen.json merkt sich die Prüfsumme des deutschen Textes, zu dem die Übersetzung gehört. Wird der deutsche
Text geändert, meldet die Prüfung (auch bei jedem `run-setup.sh legal`), dass die Übersetzungen nachzuziehen sind.
"""
import collections, hashlib, json, pathlib, re, sys

ORDNER = pathlib.Path(__file__).resolve().parent.parent / 'legal'
STAND = ORDNER / 'uebersetzungen.json'
TEXTE = ['impressum', 'datenschutz', 'nutzungsbedingungen']
SPRACHEN = ['en-US', 'uk', 'ar', 'tr', 'ru']
DEUTSCH = re.compile(r'\b(und|oder|nicht|wir|Sie|Ihre?[mnr]?|werden|wird|eine[mnr]?|für|über|durch|nach|mit|auf|dem|den|des|ist|sind|bei)\b')


def summe(name):
    return hashlib.sha256((ORDNER / f'{name}.md').read_bytes()).hexdigest()


def zaehle(muster, text):
    return collections.Counter(re.findall(muster, text))


def merkmale(text):
    ort = re.sub(r'\{\{ort_(gen|pre)\}\}', '{{ort}}', text)
    ort = re.sub(r'\{\{(ort_art|rat)\}\}', '', ort)  # dürfen Übersetzungen umschreiben („municipality“, „council“)
    ohne_ziele = re.sub(r'\]\([^)]*\)', ']', text)
    return {
        'Absätze/Zeilen': [len(z) > 0 and (re.match(r'(#+|-|\||\*\*|>)', z) or [''])[0] for z in text.strip().split('\n')],
        'Platzhalter': zaehle(r'\{\{[a-z_]+\}\}', ort),
        'Linkziele': zaehle(r'\]\(([^)]*)\)', text),
        'Zahlen': zaehle(r'\d+', ohne_ziele),
        'Fettungen': text.count('**'),
    }


def pruefe(name, sprache):
    pfad = ORDNER / f'{name}.{sprache}.md'
    if not pfad.is_file():
        return ['fehlt']
    fehler = []
    kopf, _, rest = pfad.read_text().partition('\n\n')
    if not kopf.startswith('> ') or 'sprache=de' not in kopf:
        fehler.append('Hinweis auf die deutsche Fassung fehlt am Anfang (> …, Link mit &sprache=de)')
        rest = pfad.read_text()
    de, neu = merkmale((ORDNER / f'{name}.md').read_text()), merkmale(rest)
    for was, a in de.items():
        b = neu[was]
        if a == b:
            continue
        if isinstance(a, collections.Counter):
            fehler.append(f'{was}: fehlt {dict(a - b)}, zu viel {dict(b - a)}')
        elif isinstance(a, list):
            i = next((i for i, (x, y) in enumerate(zip(a, b)) if x != y), min(len(a), len(b)))
            fehler.append(f'{was}: {len(a)} zu {len(b)}, erste Abweichung in Zeile {i + 1} des Textes (ohne Hinweis)')
        else:
            fehler.append(f'{was}: {a} zu {b}')
    for nr, zeile in enumerate(rest.split('\n'), 1):
        treffer = DEUTSCH.findall(zeile)
        if len(treffer) >= 3:
            fehler.append(f'deutsche Reste? Zeile {nr}: {treffer[:6]}')
    return fehler


def main():
    arg = sys.argv[1] if len(sys.argv) > 1 else ''
    if arg == '--stand':
        STAND.write_text(json.dumps({n: summe(n) for n in TEXTE}, indent=1) + '\n')
        print('Stand vermerkt')
        return 0
    stand = json.loads(STAND.read_text()) if STAND.is_file() else {}
    schlecht = 0
    if not arg:
        for n in TEXTE:
            if stand.get(n) != summe(n):
                schlecht = 1
                print(f'VERALTET: legal/{n}.md wurde geändert, Übersetzungen nachziehen ({", ".join(SPRACHEN)}), dann --stand')
    for s in [arg] if arg else SPRACHEN:
        for n in TEXTE:
            for f in pruefe(n, s):
                schlecht = 1
                print(f'{n}.{s}: {f}')
    print('Rechtstexte: ' + ('siehe oben' if schlecht else 'Übersetzungen vollständig und aktuell'))
    return schlecht


if __name__ == '__main__':
    sys.exit(main())
