"""
Gemeinde-Profil dieser Instanz für die Python-Skripte auf dem Host (Gegenstück zu
modules/designwahl/components/Gemeinde.php). Auswahl über die Umgebungsvariable GEMEINDE (Vorgabe „uffenheim“).

    from gemeinde import G
    G.name, G.lat, G.lng, G.get('plattform.url'), G.space('rathaus')
"""
import json
import os
import re

_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


class _Gemeinde:
    def __init__(self, slug=None):
        slug = slug or os.environ.get('GEMEINDE') or 'uffenheim'
        if not re.fullmatch(r'[a-z0-9-]{2,40}', slug):
            raise ValueError(f'ungültige Gemeinde: {slug!r}')
        self.slug = slug
        self.ordner = os.path.join(_ROOT, 'modules', 'designwahl', 'gemeinden', slug)
        with open(os.path.join(self.ordner, 'gemeinde.json'), encoding='utf-8') as f:
            self.profil = json.load(f)
        self.name = self.profil['name']
        self.art = self.profil.get('art', 'Gemeinde')
        self.name_voll = f'{self.art} {self.name}'
        self.adjektiv = self.profil.get('adjektiv', self.name + 'er')
        self.lat = float(self.profil['mitte']['lat'])
        self.lng = float(self.profil['mitte']['lng'])
        self.umkreis_km = int(self.profil.get('umkreis_km', 50))
        self.ortsteile = self.profil.get('ortsteile', [])

    def get(self, pfad, vorgabe=None):
        w = self.profil
        for teil in pfad.split('.'):
            if not isinstance(w, dict) or teil not in w:
                return vorgabe
            w = w[teil]
        return w

    def space(self, rolle, vorgabe=None):
        return self.get(f'spaces.{rolle}', vorgabe)

    def konto(self, rolle, vorgabe=None):
        return self.get(f'konten.{rolle}', vorgabe)

    def plattform(self, feld):
        return self.get(f'plattform.{feld}', '')

    def gebiet(self):
        with open(os.path.join(self.ordner, self.get('gebiet.datei', 'gebiet.json')), encoding='utf-8') as f:
            return json.load(f)['ring']


G = _Gemeinde()
