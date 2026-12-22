#!/usr/bin/env python3
"""Space-Symbole im Stil der Kacheln unter „Mehr“ (heller Kreis, einfarbiges Zeichen; Farben wie neu.css, 22.12.2026).
Zeichen: Font Awesome 4 (Schrift SIL OFL 1.1), aus dem HumHub-Container holen: vendor/npm-asset/font-awesome/{fonts/fontawesome-webfont.svg,css/font-awesome.css}
Aufruf: bauen.py <fontawesome-webfont.svg> <font-awesome.css>; schreibt SVG + PNG (600 px, Firefox headless) nach
modules/designwahl/resources/spaces und für Hemmersheim (eigene Blau-/Rottöne) nach gemeinden/hemmersheim/symbole.
Danach scripts/run-setup.sh spacebilder (auch mit INSTANZ=…). rathaus (Wappen) und verein (Logo) kommen nicht von hier."""
import html, os, re, subprocess, sys, tempfile
W = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'modules', 'designwahl')
FARBEN = {'blau': ('#e3edf3', '#446e88'), 'gruen': ('#eef5d9', '#4f6c08'), 'gold': ('#fbf0cc', '#b98a00'),
          'tuerkis': ('#dcf0f7', '#0f7a9e'), 'bordeaux': ('#f6e4e5', '#7c1922')}
HEMMERSHEIM = {'blau': ('#e3e9f4', '#2a4a80'), 'bordeaux': ('#f5e6e7', '#9a3036')}
SYMBOLE = {  # Name: (Zeichen, Farbe, Beschriftung); die ersten fünf wie in Module::LEISTE/MEHR
    'veranstaltungen': ('calendar', 'blau', 'Veranstaltungen'),
    'abfall': ('trash', 'gruen', 'Abfall und Termine'),
    'maengelmelder': ('exclamation-triangle', 'gold', 'Mängelmelder'),
    'vereine': ('users', 'tuerkis', 'Vereine und Ehrenamt'),
    'gewerbe': ('shopping-bag', 'gruen', 'Gewerbe und Einkaufen'),
    'vorschlaege': ('lightbulb-o', 'gold', 'Ideen und Vorschläge'),
    'nachbargemeinden': ('home', 'blau', 'Nachbargemeinden'),
    'nachbarschaftshilfe': ('handshake-o', 'bordeaux', 'Nachbarschaftshilfe'),
    'schwarzes-brett': ('thumb-tack', 'bordeaux', 'Schwarzes Brett'),
    'buergerbeteiligung': ('bullhorn', 'tuerkis', 'Bürgerbeteiligung'),
}
font, css = (open(p, encoding='utf-8').read() for p in sys.argv[1:3])
GLYPHEN = {}
for g in re.findall(r'<glyph\b[^>]*>', font):
    a = dict(re.findall(r'([\w-]+)="([^"]*)"', g))
    if a.get('unicode') and a.get('d'):
        GLYPHEN[html.unescape(a['unicode'])] = (a['d'], float(a.get('horiz-adv-x', 1536)))

def zeichen(name):
    m = re.search(r'\.fa-' + re.escape(name) + r':before[^{]*\{\s*content:\s*"\\([0-9a-f]+)"', css)
    return GLYPHEN[chr(int(m[1], 16))]

def svg(name, farben):
    icon, farbe, text = SYMBOLE[name]
    d, breite = zeichen(icon)
    s = 128 * 19 / 46 / 1792  # Verhältnis wie .dn-ziel-icon: Schrift 19 px im 46-px-Kreis; em = 1792, Mitte bei y = 640
    grund, stift = farben[farbe]
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" role="img" aria-label="{text}">\n'
            f'  <!-- Space-Symbol wie die Kacheln unter „Mehr“ (design/space-symbole/bauen.py); Zeichen „{icon}“: Font Awesome 4, SIL OFL 1.1 -->\n'
            f'  <rect width="128" height="128" fill="{grund}"/>\n'
            f'  <path fill="{stift}" transform="translate(64 64) scale({s:.6f} {-s:.6f}) translate({-breite / 2:g} -640)" d="{d}"/>\n</svg>\n')

with tempfile.TemporaryDirectory() as t:
    def schreiben(ordner, name, farben):
        os.makedirs(ordner, exist_ok=True)
        ziel = os.path.abspath(os.path.join(ordner, name))
        open(ziel + '.svg', 'w', encoding='utf-8').write(svg(name, farben))
        open(t + '/t.html', 'w').write(f'<body style="margin:0;overflow:hidden"><img src="file://{ziel}.svg" style="width:600px;height:600px;display:block">')
        subprocess.run(['firefox', '--headless', '--no-remote', '--profile', t, '--window-size=600,600', '--screenshot', ziel + '.png',
                        f'file://{t}/t.html'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=60, check=True)
        print(os.path.relpath(ziel, W))
    for n in SYMBOLE:
        schreiben(W + '/resources/spaces', n, FARBEN)
        if SYMBOLE[n][1] in HEMMERSHEIM and n != 'nachbargemeinden':
            schreiben(W + '/gemeinden/hemmersheim/symbole', n, HEMMERSHEIM)
