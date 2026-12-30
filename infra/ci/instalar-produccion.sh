#!/usr/bin/env bash
# CI: instala la tienda de producción en una máquina limpia con el mismo instalador que se usa en un
# servidor real (infra/scripts/instalar.sh, docs/INSTALACION.md sección 12), sin preguntas.
# Así cada cambio del código prueba que la guía de instalación funciona de punta a punta.
set -euo pipefail
cd "$(dirname "$0")/../.."

echo "::group::Instalar con infra/scripts/instalar.sh"
FLUX_ADMIN_PASSWORD="$(openssl rand -hex 16)" ./infra/scripts/instalar.sh --si --local --sin-smtp \
  --tienda "Tienda de Prueba CI" --admin-nombre "Prueba CI" --admin-correo ci@example.com \
  --correo-contacto contacto@example.com
echo "::endgroup::"

echo "::group::Comprobar la instalación"
test "$(stat -c %a .env)" = 600
test "$(stat -c %a backend/.env)" = 600
grep -q '^APP_KEY=base64:' backend/.env
grep -q '^APP_NAME="Tienda de Prueba CI"$' backend/.env
! grep -q 'CAMBIAR' .env backend/.env
test -s instalacion-pasos-siguientes.txt
test "$(cat .version-instalada)" = "$(cat VERSION)"
CLAVE="$(grep '^REVALIDATE_SECRET=' .env | cut -d= -f2-)"
TIENDA_API="$(curl -fsS -H "X-Flux-Storefront-Key: $CLAVE" http://127.0.0.1:8000/api/storefront/v1/store)"
echo "$TIENDA_API" | grep -q '"Tienda de Prueba CI"' || { echo "La API no devuelve el nombre de la tienda: $TIENDA_API"; exit 1; }
{ echo '<?php require "vendor/autoload.php"; $app = require "bootstrap/app.php";'
  echo '$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo config("flux.version");'
} | docker compose -f compose.prod.yml --env-file .env exec -T app php | grep -qx "$(cat VERSION)" \
  || { echo "La imagen no trae el archivo VERSION"; exit 1; }
# Un segundo intento no debe pisar una instalación existente
if ./infra/scripts/instalar.sh --si --local --sin-smtp --tienda X --admin-nombre X --admin-correo x@example.com; then
  echo "El instalador debió negarse a reinstalar"; exit 1
fi
echo "::endgroup::"
