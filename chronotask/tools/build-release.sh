#!/usr/bin/env bash
# Gera dist/chronotask-<versão>.zip pronto para "Plugins → Adicionar novo → Enviar plugin".
# Inclui só o necessário em produção (sem node_modules, testes, fontes do CSS, scripts de build).
set -euo pipefail
cd "$(dirname "$0")/.."                      # pasta chronotask/
VERSION=$(grep -m1 "^ \* Version:" chronotask.php | sed -E 's/.*Version:[[:space:]]*//')
[ -n "$VERSION" ] || { echo "Versão não encontrada em chronotask.php" >&2; exit 1; }
[ -s assets/css/chronotask.css ] || { echo "Compile o CSS antes: npm run build:css" >&2; exit 1; }
# a sintaxe de todo PHP precisa estar OK
find . -name '*.php' -not -path './node_modules/*' -print0 | xargs -0 -n1 php -l >/dev/null

OUT="dist"; PKG="$OUT/chronotask"; rm -rf "$PKG"; mkdir -p "$PKG"
cp -R chronotask.php uninstall.php includes templates docs "$PKG"/
mkdir -p "$PKG/assets"; cp -R assets/css assets/js assets/fonts "$PKG/assets/"
find "$PKG" -name '.DS_Store' -delete
( cd "$OUT" && rm -f "chronotask-$VERSION.zip" && zip -qr "chronotask-$VERSION.zip" chronotask )
rm -rf "$PKG"
echo "Pacote: chronotask/$OUT/chronotask-$VERSION.zip  ($(du -h "$OUT/chronotask-$VERSION.zip" | cut -f1))"
