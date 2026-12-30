#!/usr/bin/env bash
# Despliegue / actualización en PRODUCCIÓN, sin cortes para los visitantes (docs/INSTALACION.md, 7.4).
# Uso: ./infra/scripts/deploy.sh   (despliega el código de la carpeta; la versión sale del archivo VERSION)
#
# Pasos: respaldo previo → construir imágenes → migraciones → cambiar el backend (app) y la tienda
# (storefront) uno a la vez: se levanta un contenedor nuevo junto al antiguo, se espera a que esté
# sano, Nginx empieza a repartir entre ambos y recién entonces se apaga el antiguo.
#
# Variable opcional: FLUX_SKIP_BACKUP=1 omite el respaldo previo (solo para pruebas).
set -euo pipefail

cd "$(dirname "$0")/../.."
COMPOSE="docker compose -f compose.prod.yml --env-file .env"

[ -f .env ] || { echo "Falta .env en la raíz (copiar desde .env.example)."; exit 1; }
[ -f backend/.env ] || { echo "Falta backend/.env (copiar desde backend/.env.production.example)."; exit 1; }
set -a; . ./.env; set +a

# Versiones (Fase 15, docs/VERSIONES.md): de cuál a cuál se actualiza, sin bajar de versión por error
NUEVA="$(tr -d '[:space:]' < VERSION 2>/dev/null || echo desconocida)"
INSTALADA="$(tr -d '[:space:]' < .version-instalada 2>/dev/null || true)"
if [ -n "$INSTALADA" ] && [ "$INSTALADA" != "$NUEVA" ]; then
  echo "==> Actualizando de la versión $INSTALADA a la $NUEVA"
  if [ "$(printf '%s\n%s\n' "$INSTALADA" "$NUEVA" | sort -V | head -1)" = "$NUEVA" ] && [ "${FLUX_PERMITIR_VERSION_ANTERIOR:-0}" != 1 ]; then
    echo "La versión $NUEVA es ANTERIOR a la instalada ($INSTALADA). La base de datos puede tener cambios"
    echo "que la versión anterior no entiende. Si de verdad quieres volver atrás, restaura el respaldo previo"
    echo "a la actualización y repite con FLUX_PERMITIR_VERSION_ANTERIOR=1 (docs/VERSIONES.md)."
    exit 1
  fi
  if [ "${NUEVA%%.*}" != "${INSTALADA%%.*}" ] && [ "${FLUX_ACEPTAR_VERSION_MAYOR:-0}" != 1 ]; then
    echo "Es un cambio de versión mayor ($INSTALADA → $NUEVA): puede pedir pasos manuales."
    echo "Lee la sección $NUEVA de CHANGELOG.md y repite con FLUX_ACEPTAR_VERSION_MAYOR=1."
    exit 1
  fi
else
  echo "==> Versión $NUEVA"
fi
if command -v git >/dev/null && git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  if [ -n "$(git status --porcelain -- backend/app backend/database backend/config storefront/src 2>/dev/null)" ]; then
    echo "Aviso: hay cambios locales en el código del núcleo (git status). Se despliegan tal cual, pero"
    echo "chocarán con la próxima actualización. Las personalizaciones van fuera del núcleo (docs/PERSONALIZACION.md)."
  fi
fi

echo "==> Respaldo previo"
if [ "${FLUX_SKIP_BACKUP:-0}" = 1 ]; then
  echo "Omitido (FLUX_SKIP_BACKUP=1)."
elif [ -n "$($COMPOSE ps -q postgres 2>/dev/null)" ]; then
  ./infra/scripts/backup.sh || { echo "El respaldo falló; se detiene el despliegue."; exit 1; }
else
  echo "Primera instalación: la base aún no existe, no hay nada que respaldar."
fi

echo "==> Construyendo imágenes (versión $NUEVA)"
$COMPOSE build

echo "==> Levantando base de datos"
$COMPOSE up -d postgres

echo "==> Migraciones"
# Las migraciones corren con la versión antigua todavía atendiendo: deben ser compatibles
# con ella (agregar columnas o tablas; borrar o renombrar en una versión posterior).
$COMPOSE run --rm -T app php artisan migrate --force

echo "==> Archivos públicos del panel"
$COMPOSE up -d --no-deps assets

# Espera a que un contenedor quede "healthy" (máximo $2 segundos)
esperar_sano() {
  local id="$1" max="$2" s
  for _ in $(seq 1 "$max"); do
    s="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$id")"
    [ "$s" = healthy ] && return 0
    [ "$s" = unhealthy ] || [ "$s" = exited ] && break
    sleep 1
  done
  echo "El contenedor $id no quedó sano (estado: $s)."; docker logs --tail 50 "$id" || true
  return 1
}

# Cambia un servicio sin cortes: nuevo junto al antiguo → esperar → apagar el antiguo
cambiar_sin_cortes() {
  local svc="$1" old new
  old="$($COMPOSE ps -q "$svc")"
  if [ -z "$old" ]; then
    $COMPOSE up -d --no-deps "$svc"
    esperar_sano "$($COMPOSE ps -q "$svc")" 120
    return
  fi
  $COMPOSE up -d --no-deps --no-recreate --scale "$svc=2" "$svc"
  new="$($COMPOSE ps -q "$svc" | grep -v -F "$old" | head -1)"
  if ! esperar_sano "$new" 120; then
    echo "Se descarta el contenedor nuevo de $svc; sigue atendiendo el antiguo."
    docker rm -f "$new" >/dev/null
    return 1
  fi
  # Nginx vuelve a consultar el DNS interno cada 5 s: se espera a que conozca el contenedor nuevo
  sleep 8
  docker stop "$old" >/dev/null   # app: SIGQUIT, php-fpm termina las peticiones en curso
  docker rm "$old" >/dev/null
  echo "$svc actualizado sin cortes."
}

echo "==> Backend (app)"
cambiar_sin_cortes app

echo "==> Tienda (storefront)"
cambiar_sin_cortes storefront

echo "==> Nginx, worker y scheduler"
$COMPOSE up -d --no-deps web
# Recarga la configuración de Nginx sin cortar conexiones (si el contenedor recién arrancó, espera a que esté listo)
$COMPOSE exec -T web sh -c 'for i in $(seq 1 30); do [ -s /run/nginx.pid ] && exec nginx -s reload; sleep 0.5; done; echo "Nginx no arrancó"; exit 1'
# El worker termina la tarea en curso antes de reiniciarse; las tareas esperan en la cola
$COMPOSE up -d --no-deps worker scheduler
$COMPOSE up -d --remove-orphans

echo "==> Verificando salud"
for _ in $(seq 1 30); do
  if curl -fsS "http://127.0.0.1:${BACKEND_PORT:-8000}/api/health/ready"; then
    echo "$NUEVA" > .version-instalada
    echo " OK: versión $NUEVA en marcha."; exit 0
  fi
  sleep 2
done
echo "El backend no respondió sano en 60 s. Revisa: $COMPOSE logs app web"
exit 1
