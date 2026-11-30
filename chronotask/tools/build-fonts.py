#!/usr/bin/env python3
"""
Gera assets/fonts/* (self-hosted, sem CDN do Google => sem vazar IP dos usuários).

Uso:  npm i --prefix /tmp/f @fontsource-variable/inter @fontsource-variable/plus-jakarta-sans material-symbols
      pip install fonttools brotli
      python3 tools/build-fonts.py /tmp/f/node_modules

- Inter e Plus Jakarta Sans: copia as variáveis (latin + latin-ext) — licença OFL.
- Material Symbols Outlined (Apache-2.0): fixa os eixos (FILL=0, GRAD=0, opsz=24, wght=400) e
  faz subset apenas dos ícones citados no JS (de ~4 MB para poucos KB).
"""
import re, shutil, sys, pathlib
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer
from fontTools import subset

nm = pathlib.Path(sys.argv[1])
root = pathlib.Path(__file__).resolve().parent.parent
out = root / 'assets' / 'fonts'
out.mkdir(parents=True, exist_ok=True)

for pkg, name in (('inter', 'inter'), ('plus-jakarta-sans', 'plus-jakarta-sans')):
    for sub in ('latin', 'latin-ext'):
        shutil.copy(nm / '@fontsource-variable' / pkg / 'files' / f'{name}-{sub}-wght-normal.woff2', out / f'{name}-{sub}.woff2')
    shutil.copy(nm / '@fontsource-variable' / pkg / 'LICENSE', out / f'LICENSE-{name}.txt')

# Candidatos a ícone: todo token 'snake_case' entre aspas simples nos módulos JS.
tokens = set()
for js in (root / 'assets' / 'js').rglob('*.js'):
    tokens |= set(re.findall(r"'([a-z][a-z0-9]*(?:_[a-z0-9]+)*)'", js.read_text(encoding='utf-8')))

font = TTFont(nm / 'material-symbols' / 'material-symbols-outlined.woff2')
font = instancer.instantiateVariableFont(font, {'FILL': 0, 'GRAD': 0, 'opsz': 24, 'wght': 400})

# Mapa ligadura -> nome do ícone, para saber quais candidatos são ícones de verdade.
cmap = font.getBestCmap()
rev = {g: chr(c) for c, g in cmap.items()}
lig = {}
for lookup in font['GSUB'].table.LookupList.Lookup:
    for st in lookup.SubTable:
        st = getattr(st, 'ExtSubTable', st)
        for first, ligs in getattr(st, 'ligatures', {}).items():
            for l in ligs:
                chars = [rev.get(first)] + [rev.get(c) for c in l.Component]
                if None not in chars:
                    lig[''.join(chars)] = l.LigGlyph

wanted = sorted(t for t in tokens if t in lig)
glyphs = set(lig[t] for t in wanted) | {c for t in wanted for c in t if ord(c) in cmap for c in [cmap[ord(c)]]}
opts = subset.Options()
opts.layout_closure = False       # só mantém as ligaduras dos ícones pedidos
opts.layout_features = ['liga', 'rlig', 'calt']
opts.flavor = 'woff2'
opts.notdef_outline = True
sub = subset.Subsetter(opts)
sub.populate(glyphs=sorted(glyphs))
sub.subset(font)
font.flavor = 'woff2'
font.save(out / 'material-symbols-outlined.woff2')
print(f'{len(wanted)} ícones: {" ".join(wanted)}')
print('tamanho:', (out / 'material-symbols-outlined.woff2').stat().st_size, 'bytes')
