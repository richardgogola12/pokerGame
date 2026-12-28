"""Zloží z písma webu jeden súbor TTF pre nápisy na obrázkoch. Použitie: python pismo.py <priečinok na textúry>"""
import os
import sys
import tempfile

from fontTools import merge
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer

SRC = os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../assets/fonts/sofia-sans-extra-condensed-')

with tempfile.TemporaryDirectory() as tmp:
    parts = []
    for name in ('latin', 'latin-ext'):
        f = TTFont(SRC + name + '.woff2')
        f.flavor = None
        if 'fvar' in f:
            f = instancer.instantiateVariableFont(f, {a.axisTag: 800 if a.axisTag == 'wght' else a.defaultValue for a in f['fvar'].axes})
        for table in ('GSUB', 'GPOS', 'GDEF'):   # so spojenými písmami si fontTools neporadí a nápisy ich nepotrebujú
            f.tables.pop(table, None)
            f.reader.tables.pop(table, None)
        parts.append(os.path.join(tmp, name + '.ttf'))
        f.save(parts[-1])
    merge.Merger().merge(parts).save(os.path.join(sys.argv[1], 'pismo.ttf'))
