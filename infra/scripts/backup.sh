#!/usr/bin/env bash
# Respaldo completo de producción: base de datos, archivos subidos y configuración (.env con APP_KEY).
# Uso: ./infra/scripts/backup.sh   (programarlo en cron, ver docs/INSTALACION.md, sección 7)
#
# Cada respaldo queda en backups/AAAAMMDD-HHMMSS/ con:
#   db.dump              base de datos (pg_dump, formato personalizado)
#   storage.tar.gz       archivos subidos (storage/app)
#   configuracion.tar.gz .env y backend/.env: sin la APP_KEY no se pueden leer los datos cifrados
#   SHA256SUMS           sumas de verificación
# La carpeta backups/ queda solo para el dueño (contiene claves). Cópiala fuera del servidor.
#
# Variables opcionales: FLUX_BACKUP_KEEP (cuántos conservar, por defecto 14).
set -euo pipefail

cd "$(dirname "$0")/../.."
set -a; . ./.env; set +a
COMPOSE="docker compose -f compose.prod.yml --env-file .env"
STAMP="$(date +%Y%m%d-%H%M%S)"
DEST="backups/$STAMP"
KEEP="${FLUX_BACKUP_KEEP:-14}"

# Registra el resultado en la tienda (el panel y el monitoreo avisan si falla o se atrasa).
# Si el backend no está corriendo, no se puede registrar: el respaldo no falla por eso.
registrar() {
  $COMPOSE exec -T app php artisan flux:respaldo-registrar "$1" --detalle="$2" >/dev/null 2>&1 \
    || echo "Aviso: no se pudo registrar el resultado en la tienda (¿el backend está detenido?)."
}
fallo() {
  echo "ERROR: el respaldo falló (línea $1)." >&2
  registrar fallido "$DEST, línea $1"
  rm -rf -- "$DEST"
}
trap 'fallo $LINENO' ERR

umask 077
mkdir -p backups "$DEST"
chmod 700 backups

echo "==> Base de datos"
$COMPOSE exec -T postgres pg_dump -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc > "$DEST/db.dump"

echo "==> Archivos (storage)"
$COMPOSE run --rm --no-deps -T app tar -czf - -C /var/www/backend storage/app > "$DEST/storage.tar.gz"

echo "==> Configuración (.env y backend/.env)"
tar -czf "$DEST/configuracion.tar.gz" .env backend/.env

echo "==> Verificación"
test -s "$DEST/db.dump" || { echo "Respaldo de base vacío"; false; }
$COMPOSE exec -T postgres pg_restore --list < "$DEST/db.dump" > /dev/null
gzip -t "$DEST/storage.tar.gz" "$DEST/configuracion.tar.gz"
(cd "$DEST" && sha256sum db.dump storage.tar.gz configuracion.tar.gz > SHA256SUMS)

trap - ERR

# Conserva los últimos $KEEP respaldos
ls -1d backups/2*/ 2>/dev/null | sort | head -n "-$KEEP" | xargs -r rm -r --

registrar ok "$DEST"
echo "Respaldo listo en $DEST ($(du -sh "$DEST" | cut -f1))"
