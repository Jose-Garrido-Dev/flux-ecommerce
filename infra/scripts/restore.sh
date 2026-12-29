#!/usr/bin/env bash
# Restaura un respaldo creado por backup.sh.
#
# Uso: ./infra/scripts/restore.sh [--si] [--con-configuracion] backups/20261119-030000
#   --si                 no pide confirmación (para scripts y pruebas automáticas)
#   --con-configuracion  también restaura .env y backend/.env del respaldo (servidor nuevo)
#
# ADVERTENCIA: reemplaza la base de datos y los archivos subidos actuales.
# En un servidor nuevo, sigue docs/INSTALACION.md, sección 7.3: primero la configuración,
# luego el despliegue y al final esta restauración.
set -euo pipefail

cd "$(dirname "$0")/../.."
YES=0; WITH_CONFIG=0; SRC=""
for arg in "$@"; do
  case "$arg" in
    --si) YES=1 ;;
    --con-configuracion) WITH_CONFIG=1 ;;
    -*) echo "Opción desconocida: $arg"; exit 2 ;;
    *) SRC="${arg%/}" ;;
  esac
done
[ -n "$SRC" ] || { echo "Indica la carpeta del respaldo, p. ej. backups/20261119-030000"; exit 2; }
[ -d "$SRC" ] || { echo "No existe la carpeta $SRC"; exit 2; }

echo "==> Verificando sumas"
(cd "$SRC" && sha256sum -c SHA256SUMS)

if [ "$WITH_CONFIG" = 1 ]; then
  [ -f "$SRC/configuracion.tar.gz" ] || { echo "Este respaldo no incluye la configuración."; exit 1; }
  echo "==> Configuración (.env y backend/.env)"
  for f in .env backend/.env; do [ -f "$f" ] && cp -p "$f" "$f.antes-de-restaurar"; done
  tar -xzf "$SRC/configuracion.tar.gz"
  chmod 600 .env backend/.env
fi

set -a; . ./.env; set +a
COMPOSE="docker compose -f compose.prod.yml --env-file .env"

# Sin la misma APP_KEY, los datos cifrados (claves de pasarelas, verificación en dos pasos) no se pueden leer
if [ -f "$SRC/configuracion.tar.gz" ] && [ "$WITH_CONFIG" = 0 ]; then
  SAVED_KEY="$(tar -xzOf "$SRC/configuracion.tar.gz" backend/.env | grep '^APP_KEY=' || true)"
  CURRENT_KEY="$(grep '^APP_KEY=' backend/.env || true)"
  if [ "$SAVED_KEY" != "$CURRENT_KEY" ]; then
    echo "ADVERTENCIA: la APP_KEY de este servidor no es la del respaldo. Los datos cifrados no se podrán leer."
    echo "             Usa --con-configuracion para restaurar también la configuración del respaldo."
    [ "$YES" = 1 ] && { echo "Cancelado: con --si no se continúa con claves distintas."; exit 1; }
  fi
fi

if [ "$YES" = 0 ]; then
  read -r -p "Esto reemplaza la base de datos '$DB_DATABASE' y los archivos subidos. Escribe RESTAURAR para continuar: " ok
  [ "$ok" = "RESTAURAR" ] || { echo "Cancelado."; exit 1; }
fi

echo "==> Deteniendo la tienda"
$COMPOSE stop app worker scheduler storefront
$COMPOSE up -d postgres
for i in $(seq 1 30); do
  $COMPOSE exec -T postgres pg_isready -U "$DB_USERNAME" -d "$DB_DATABASE" >/dev/null 2>&1 && break; sleep 2
done

echo "==> Base de datos"
$COMPOSE exec -T postgres pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" --clean --if-exists --no-owner --exit-on-error < "$SRC/db.dump"

echo "==> Archivos (storage)"
$COMPOSE run --rm --no-deps -T app sh -c 'rm -rf /var/www/backend/storage/app/* && tar -xzf - -C /var/www/backend' < "$SRC/storage.tar.gz"

echo "==> Migraciones pendientes (si el respaldo es de una versión anterior)"
$COMPOSE run --rm --no-deps -T app php artisan migrate --force

echo "==> Levantando la tienda"
$COMPOSE up -d --remove-orphans
for svc in app worker scheduler; do
  $COMPOSE exec -T "$svc" php artisan optimize >/dev/null
done
$COMPOSE exec -T app php artisan queue:restart >/dev/null

for i in $(seq 1 30); do
  curl -fsS "http://127.0.0.1:${BACKEND_PORT:-8000}/api/health" >/dev/null 2>&1 && break; sleep 2
done
echo "Restauración completa desde $SRC."
