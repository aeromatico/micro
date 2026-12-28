"""Convierte un texto a un trazado SVG con una fuente TTF/OTF. Uso: outline.py <pylib> <fuente> <texto>"""
import json
import sys

sys.path.insert(0, sys.argv[1])
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.boundsPen import BoundsPen


def kerning(font):
    """Ajuste entre pares de letras: tabla GPOS (PairPos) o la antigua kern."""
    table = {}
    if 'kern' in font:
        for sub in font['kern'].kernTables:
            table.update(getattr(sub, 'kernTable', {}))
    lookups = []
    if 'GPOS' in font and font['GPOS'].table.FeatureList:
        gpos = font['GPOS'].table
        wanted = {i for f in gpos.FeatureList.FeatureRecord if f.FeatureTag == 'kern' for i in f.Feature.LookupListIndex}
        for i in sorted(wanted):
            for sub in gpos.LookupList.Lookup[i].SubTable:
                sub = getattr(sub, 'ExtSubTable', sub)
                if getattr(sub, 'LookupType', 2) == 2:
                    lookups.append(sub)

    def pair(a, b):
        for sub in lookups:
            if a not in sub.Coverage.glyphs:
                continue
            value = None
            if sub.Format == 1:
                for rec in sub.PairSet[sub.Coverage.glyphs.index(a)].PairValueRecord:
                    if rec.SecondGlyph == b:
                        value = rec.Value1
                        break
                else:
                    continue
            else:
                c1 = sub.ClassDef1.classDefs.get(a, 0)
                c2 = sub.ClassDef2.classDefs.get(b, 0)
                value = sub.Class1Record[c1].Class2Record[c2].Value1
            return getattr(value, 'XAdvance', 0) or 0
        return table.get((a, b), 0)

    return pair


def main():
    font = TTFont(sys.argv[2], fontNumber=0)
    text = sys.argv[3]
    cmap = font.getBestCmap()
    missing = sorted({c for c in text if c != ' ' and ord(c) not in cmap})
    if missing:
        print(json.dumps({'missing': ''.join(missing)}))
        return
    glyphs = font.getGlyphSet()
    scale = 1000 / font['head'].unitsPerEm
    pair = kerning(font)
    names = [cmap.get(ord(c), 'space' if 'space' in glyphs else '.notdef') for c in text]

    path, bounds = SVGPathPen(glyphs, ntos=lambda v: '%g' % round(v, 1)), BoundsPen(glyphs)
    x = 0
    for i, name in enumerate(names):
        matrix = (scale, 0, 0, -scale, x, 0)
        glyphs[name].draw(TransformPen(path, matrix))
        glyphs[name].draw(TransformPen(bounds, matrix))
        x += (glyphs[name].width + (pair(name, names[i + 1]) if i + 1 < len(names) else 0)) * scale

    if not bounds.bounds:
        print(json.dumps({'empty': True}))
        return
    x0, y0, x1, y1 = bounds.bounds
    print(json.dumps({'d': path.getCommands(), 'box': [round(x0 - 20), round(y0 - 20), round(x1 - x0 + 40), round(y1 - y0 + 40)]}))


main()
