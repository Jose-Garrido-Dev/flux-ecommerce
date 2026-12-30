#!/usr/bin/env bash
# Publica una versión nueva del núcleo Flux (Fase 15, docs/VERSIONES.md). Lo usa el equipo de Flux,
# no el dueño de la tienda.
#
# Uso: ./infra/scripts/publicar-version.sh 1.1.0
#
# 1. Comprueba que estás en main, sin cambios pendientes y que la versión es mayor que la actual.
# 2. Cambia "## [Sin publicar]" del CHANGELOG por "## [1.1.0] - AAAA-MM-DD" y deja una sección vacía nueva.
# 3. Escribe VERSION, hace el commit y crea la etiqueta v1.1.0 (anotada).
# No sube nada: al final muestra el comando para hacerlo.
set -euo pipefail

cd "$(dirname "$0")/../.."
NUEVA="${1:-}"
[[ "$NUEVA" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Indica la versión con el formato MAYOR.MENOR.PARCHE, por ejemplo 1.1.0"; exit 2; }
ACTUAL="$(tr -d '[:space:]' < VERSION)"

[ "$(git rev-parse --abbrev-ref HEAD)" = main ] || { echo "Publica desde la rama main."; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Hay cambios sin guardar en git. Haz commit o descártalos primero."; exit 1; }
[ "$NUEVA" != "$ACTUAL" ] || { echo "La versión $NUEVA ya es la actual."; exit 1; }
[ "$(printf '%s\n%s\n' "$ACTUAL" "$NUEVA" | sort -V | tail -1)" = "$NUEVA" ] || { echo "$NUEVA es menor que la actual ($ACTUAL)."; exit 1; }
git rev-parse -q --verify "refs/tags/v$NUEVA" >/dev/null && { echo "La etiqueta v$NUEVA ya existe."; exit 1; }
grep -q '^## \[Sin publicar\]' CHANGELOG.md || { echo "CHANGELOG.md no tiene la sección '## [Sin publicar]' con los cambios de esta versión."; exit 1; }

# La sección [Sin publicar] debe tener contenido
CONTENIDO="$(awk '/^## \[Sin publicar\]/{f=1;next} /^## \[/{f=0} f' CHANGELOG.md | grep -c '[^[:space:]]' || true)"
[ "$CONTENIDO" -gt 0 ] || { echo "La sección [Sin publicar] del CHANGELOG está vacía: anota los cambios primero."; exit 1; }

FECHA="$(date +%Y-%m-%d)"
awk -v v="$NUEVA" -v f="$FECHA" '
  !hecho && /^## \[Sin publicar\]/ { print "## [Sin publicar]"; print ""; print "## [" v "] - " f; hecho = 1; next }
  { print }
' CHANGELOG.md > CHANGELOG.md.tmp && mv CHANGELOG.md.tmp CHANGELOG.md
echo "$NUEVA" > VERSION

git add VERSION CHANGELOG.md
git commit -q -m "Versión $NUEVA"
git tag -a "v$NUEVA" -m "Flux $NUEVA"

echo "Versión $NUEVA lista (antes $ACTUAL): commit y etiqueta v$NUEVA creados."
echo "Para publicarla:   git push origin main v$NUEVA"
echo "Para actualizar una tienda:   git fetch --tags && git checkout v$NUEVA && ./infra/scripts/deploy.sh"
