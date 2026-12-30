#!/usr/bin/env bash
# Instalador de una tienda nueva en PRODUCCIÓN (Fase 15). Ver docs/INSTALACION.md, sección 12.
#
# Pregunta lo necesario, crea .env y backend/.env con claves al azar, construye, despliega,
# crea el primer usuario del panel y deja anotados los pasos que faltan (proxy, cron, DNS).
#
# Uso interactivo (recomendado):   ./infra/scripts/instalar.sh
# Uso sin preguntas (scripts y CI):
#   FLUX_ADMIN_PASSWORD='clave-larga' ./infra/scripts/instalar.sh --si \
#     --tienda "Casa Nórdica" --dominio www.casanordica.cl --api api.casanordica.cl \
#     --admin-nombre "Equipo Flux" --admin-correo soporte@agencia.cl --correo-contacto ventas@casanordica.cl \
#     --smtp-host smtp.proveedor.com --smtp-puerto 587 --smtp-usuario ventas@casanordica.cl \
#     --smtp-remitente ventas@casanordica.cl      (la clave SMTP va en FLUX_SMTP_PASSWORD)
#
# Opciones:
#   --local        para probar en un computador: usa http://localhost:3000 y http://localhost:8000
#   --sin-smtp     instala sin correo (los correos quedan en el registro); configúralo después
#   --si           no pregunta nada: falla si falta un dato obligatorio
set -euo pipefail

cd "$(dirname "$0")/../.."
RAIZ="$PWD"

# ---------- utilidades ----------
error() { echo "ERROR: $*" >&2; exit 1; }
aviso() { echo "Aviso: $*" >&2; }
titulo() { echo; echo "==> $*"; }

# Reemplaza (o agrega) VARIABLE=valor en un archivo .env sin interpretar caracteres especiales
poner() {
  local var="$1" valor="$2" archivo="$3"
  VAR="$var" VALOR="$valor" awk '
    BEGIN { v = ENVIRON["VAR"]; val = ENVIRON["VALOR"]; hecho = 0 }
    index($0, v "=") == 1 { print v "=" val; hecho = 1; next }
    { print }
    END { if (!hecho) print v "=" val }
  ' "$archivo" > "$archivo.tmp" && mv "$archivo.tmp" "$archivo"
}

# Entre comillas dobles para el .env (nombres con espacios o tildes)
comillas() { local s="${1//\\/\\\\}"; s="${s//\"/\\\"}"; printf '"%s"' "$s"; }

preguntar() {  # preguntar VARIABLE "Texto" [valor por defecto]
  local var="$1" texto="$2" defecto="${3:-}" respuesta
  [ -n "${!var:-}" ] && return 0
  if [ "$SI" = 1 ]; then
    [ -n "$defecto" ] && { printf -v "$var" '%s' "$defecto"; return 0; }
    error "Falta $texto (usa la opción correspondiente o quita --si)."
  fi
  while true; do
    if [ -n "$defecto" ]; then read -r -p "$texto [$defecto]: " respuesta; respuesta="${respuesta:-$defecto}"
    else read -r -p "$texto: " respuesta; fi
    [ -n "$respuesta" ] && break
    echo "  Este dato es obligatorio."
  done
  printf -v "$var" '%s' "$respuesta"
}

preguntar_clave() {  # preguntar_clave VARIABLE "Texto"
  local var="$1" texto="$2" c1 c2
  [ -n "${!var:-}" ] && return 0
  [ "$SI" = 1 ] && return 0
  while true; do
    read -r -s -p "$texto: " c1; echo
    [ -z "$c1" ] && return 0
    read -r -s -p "Repítela: " c2; echo
    [ "$c1" = "$c2" ] && { printf -v "$var" '%s' "$c1"; return 0; }
    echo "  No coinciden. Intenta de nuevo."
  done
}

correo_valido() { [[ "$1" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]]; }
dominio_valido() { [[ "$1" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$ ]]; }

# ---------- opciones ----------
SI=0; LOCAL=0; SIN_SMTP=0
TIENDA="${TIENDA:-}"; DOMINIO="${DOMINIO:-}"; API="${API:-}"
ADMIN_NOMBRE="${ADMIN_NOMBRE:-}"; ADMIN_CORREO="${ADMIN_CORREO:-}"; CORREO_CONTACTO="${CORREO_CONTACTO:-}"
SMTP_HOST="${SMTP_HOST:-}"; SMTP_PUERTO="${SMTP_PUERTO:-}"; SMTP_USUARIO="${SMTP_USUARIO:-}"; SMTP_REMITENTE="${SMTP_REMITENTE:-}"
SMTP_CLAVE="${FLUX_SMTP_PASSWORD:-}"; ADMIN_CLAVE="${FLUX_ADMIN_PASSWORD:-}"
while [ $# -gt 0 ]; do
  case "$1" in
    --si) SI=1 ;;
    --local) LOCAL=1 ;;
    --sin-smtp) SIN_SMTP=1 ;;
    --tienda) TIENDA="$2"; shift ;;
    --dominio) DOMINIO="$2"; shift ;;
    --api) API="$2"; shift ;;
    --admin-nombre) ADMIN_NOMBRE="$2"; shift ;;
    --admin-correo) ADMIN_CORREO="$2"; shift ;;
    --correo-contacto) CORREO_CONTACTO="$2"; shift ;;
    --smtp-host) SMTP_HOST="$2"; shift ;;
    --smtp-puerto) SMTP_PUERTO="$2"; shift ;;
    --smtp-usuario) SMTP_USUARIO="$2"; shift ;;
    --smtp-remitente) SMTP_REMITENTE="$2"; shift ;;
    -h|--ayuda) sed -n '2,22p' "$0"; exit 0 ;;
    *) error "Opción desconocida: $1 (usa --ayuda)" ;;
  esac
  shift
done

# ---------- 1. comprobaciones ----------
titulo "Comprobando el servidor"
command -v docker >/dev/null || error "Falta Docker. Instálalo con la sección 6.2 de docs/INSTALACION.md."
docker compose version >/dev/null 2>&1 || error "Falta Docker Compose v2 (comando 'docker compose')."
docker info >/dev/null 2>&1 || error "Docker no responde. ¿Tu usuario está en el grupo docker? (sección 6.2)"
command -v openssl >/dev/null || error "Falta openssl."
command -v curl >/dev/null || error "Falta curl."
if [ -f .env ] || [ -f backend/.env ]; then
  error "Ya existe una configuración (.env o backend/.env): esta carpeta ya tiene una tienda instalada.
       Para actualizarla usa ./infra/scripts/deploy.sh. Para restaurar un respaldo en un servidor nuevo, sección 7.3."
fi
LIBRE_GB=$(df -Pk . | awk 'NR==2 {print int($4/1024/1024)}')
[ "$LIBRE_GB" -ge 10 ] || aviso "Quedan ${LIBRE_GB} GB libres en el disco; se recomiendan al menos 10 GB."
if command -v free >/dev/null; then
  MEM_MB=$(free -m | awk '/^Mem:/ {print $7}')
  [ "${MEM_MB:-0}" -ge 1500 ] || aviso "Hay ${MEM_MB} MB de memoria disponible; Flux usa entre 1 y 1,5 GB."
fi
for p in 3000 8000; do
  if (command -v ss >/dev/null && ss -ltn 2>/dev/null | grep -q ":$p\b"); then
    error "El puerto $p ya está en uso. Cambia STOREFRONT_PORT o BACKEND_PORT (sección 6.7, paso 2) o libéralo."
  fi
done
echo "Docker, disco, memoria y puertos: bien."

# ---------- 2. datos ----------
titulo "Datos de la tienda"
preguntar TIENDA "Nombre de la tienda (lo ven los compradores)"
if [ "$LOCAL" = 1 ]; then
  URL_TIENDA="http://localhost:3000"; URL_API="http://localhost:8000"; DOMINIO="localhost"; API="localhost"
else
  preguntar DOMINIO "Dominio de la tienda (por ejemplo www.mitienda.cl)"
  DOMINIO="$(echo "$DOMINIO" | tr 'A-Z' 'a-z' | sed 's|^https\?://||; s|/.*$||')"
  dominio_valido "$DOMINIO" || error "El dominio '$DOMINIO' no es válido."
  BASE="${DOMINIO#www.}"
  preguntar API "Subdominio del panel y la API" "api.$BASE"
  API="$(echo "$API" | tr 'A-Z' 'a-z' | sed 's|^https\?://||; s|/.*$||')"
  dominio_valido "$API" || error "El dominio '$API' no es válido."
  [ "$API" != "$DOMINIO" ] || error "La tienda y el panel necesitan dominios distintos (por ejemplo www. y api.)."
  URL_TIENDA="https://$DOMINIO"; URL_API="https://$API"
fi

titulo "Primer usuario del panel (Superadministrador técnico)"
echo "Es la cuenta del equipo que instala y mantiene la tienda. El dueño de la tienda tendrá"
echo "su propia cuenta de Administrador de tienda (se crea al final o desde el panel)."
preguntar ADMIN_NOMBRE "Nombre"
preguntar ADMIN_CORREO "Correo"
correo_valido "$ADMIN_CORREO" || error "El correo '$ADMIN_CORREO' no es válido."
GENERADA=0
if [ -z "$ADMIN_CLAVE" ]; then
  preguntar_clave ADMIN_CLAVE "Contraseña (mínimo 12 caracteres; Enter para generar una)"
fi
if [ -z "$ADMIN_CLAVE" ]; then ADMIN_CLAVE="$(openssl rand -base64 18 | tr -d '/+=' | cut -c1-20)"; GENERADA=1; fi
[ "${#ADMIN_CLAVE}" -ge 12 ] || error "La contraseña debe tener al menos 12 caracteres."

titulo "Correo de la tienda"
preguntar CORREO_CONTACTO "Correo de contacto de la tienda (recibe los avisos de pedidos)" "$ADMIN_CORREO"
correo_valido "$CORREO_CONTACTO" || error "El correo '$CORREO_CONTACTO' no es válido."
if [ "$SIN_SMTP" = 0 ] && [ -z "$SMTP_HOST" ] && [ "$SI" = 0 ]; then
  echo "Para enviar correos (confirmación de pedidos, recuperación de contraseña) se necesita un servidor SMTP:"
  echo "el de tu hosting (Webuzo) o el de tu proveedor de correo. Ver sección 8.1."
  read -r -p "¿Lo configuras ahora? [S/n]: " r
  [[ "$r" =~ ^[nN] ]] && SIN_SMTP=1
fi
if [ "$SIN_SMTP" = 0 ]; then
  preguntar SMTP_HOST "Servidor SMTP (por ejemplo mail.mitienda.cl)"
  preguntar SMTP_PUERTO "Puerto SMTP" "587"
  preguntar SMTP_USUARIO "Usuario SMTP" "$CORREO_CONTACTO"
  preguntar_clave SMTP_CLAVE "Contraseña SMTP"
  [ -n "$SMTP_CLAVE" ] || aviso "Sin contraseña SMTP: agrégala después en MAIL_PASSWORD de backend/.env."
  preguntar SMTP_REMITENTE "Remitente de los correos" "$SMTP_USUARIO"
  correo_valido "$SMTP_REMITENTE" || error "El remitente '$SMTP_REMITENTE' no es válido."
fi

if [ "$SI" = 0 ]; then
  echo
  echo "Resumen:"
  echo "  Tienda:  $TIENDA  →  $URL_TIENDA"
  echo "  Panel:   $URL_API/admin  (usuario $ADMIN_CORREO)"
  echo "  Correo:  ${SMTP_HOST:-sin configurar}"
  read -r -p "¿Instalar con estos datos? [S/n]: " r
  [[ "$r" =~ ^[nN] ]] && { echo "Cancelado: no se cambió nada."; exit 1; }
fi

# ---------- 3. configuración ----------
titulo "Creando la configuración (.env y backend/.env)"
umask 077
DB_CLAVE="$(openssl rand -hex 24)"
SECRETO="$(openssl rand -hex 32)"
cp .env.example .env
cp backend/.env.production.example backend/.env
poner DB_PASSWORD "$DB_CLAVE" .env
poner REVALIDATE_SECRET "$SECRETO" .env
poner NEXT_PUBLIC_SITE_URL "$URL_TIENDA" .env

B=backend/.env
poner APP_NAME "$(comillas "$TIENDA")" "$B"
poner APP_URL "$URL_API" "$B"
poner DB_PASSWORD "$DB_CLAVE" "$B"
poner FLUX_REVALIDATE_SECRET "$SECRETO" "$B"
poner FLUX_STOREFRONT_URL "$URL_TIENDA" "$B"
if [ "$LOCAL" = 1 ]; then poner SANCTUM_STATEFUL_DOMAINS "localhost:3000" "$B"
else poner SANCTUM_STATEFUL_DOMAINS "$DOMINIO,${DOMINIO#www.}" "$B"; fi
poner SESSION_DOMAIN "" "$B"
poner FLUX_ALERT_EMAIL "$ADMIN_CORREO" "$B"
if [ "$SIN_SMTP" = 1 ]; then
  poner MAIL_MAILER log "$B"
  poner MAIL_HOST "" "$B"; poner MAIL_USERNAME "" "$B"; poner MAIL_PASSWORD "" "$B"
  poner MAIL_FROM_ADDRESS "$(comillas "$CORREO_CONTACTO")" "$B"
else
  poner MAIL_MAILER smtp "$B"
  poner MAIL_HOST "$SMTP_HOST" "$B"
  poner MAIL_PORT "$SMTP_PUERTO" "$B"
  poner MAIL_USERNAME "$SMTP_USUARIO" "$B"
  poner MAIL_PASSWORD "$(comillas "$SMTP_CLAVE")" "$B"
  poner MAIL_FROM_ADDRESS "$(comillas "$SMTP_REMITENTE")" "$B"
  [ "$SMTP_PUERTO" = 465 ] && poner MAIL_SCHEME smtps "$B"
fi
chmod 600 .env backend/.env
set -a; . ./.env; set +a
echo "Listo. Guarda una copia de estos dos archivos en un lugar privado: el respaldo diario también los incluye."

COMPOSE="docker compose -f compose.prod.yml --env-file .env"

# Si algo falla de aquí en adelante, la configuración queda para reintentar o revisar
trap 'echo; echo "La instalación se detuvo. Revisa el mensaje de arriba. Para empezar de cero: $COMPOSE down -v && rm .env backend/.env"' ERR

# ---------- 4. construir y desplegar ----------
titulo "Construyendo las imágenes (la primera vez tarda entre 5 y 15 minutos)"
$COMPOSE build
CLAVE_APP="$($COMPOSE run --rm -T app php artisan key:generate --show | tr -d '\r')"
[[ "$CLAVE_APP" == base64:* ]] || error "No se pudo generar la APP_KEY."
poner APP_KEY "$CLAVE_APP" backend/.env

titulo "Primer despliegue"
FLUX_SKIP_BACKUP=1 ./infra/scripts/deploy.sh

titulo "Datos base, tienda y primer usuario"
$COMPOSE exec -T app php artisan db:seed --force
$COMPOSE exec -T app php artisan flux:instalar --tienda="$TIENDA" --correo-contacto="$CORREO_CONTACTO"
$COMPOSE exec -T -e FLUX_ADMIN_PASSWORD="$ADMIN_CLAVE" app php artisan flux:admin \
  --name="$ADMIN_NOMBRE" --email="$ADMIN_CORREO" --rol=super-admin

titulo "Comprobando"
for _ in $(seq 1 30); do curl -fsS -o /dev/null "http://127.0.0.1:${BACKEND_PORT:-8000}/api/health" && break; sleep 2; done
curl -fsS -o /dev/null "http://127.0.0.1:${BACKEND_PORT:-8000}/admin/login" || error "El panel no responde."
for _ in $(seq 1 30); do curl -fsS -o /dev/null "http://127.0.0.1:${STOREFRONT_PORT:-3000}/" && break; sleep 2; done
curl -fsS -o /dev/null "http://127.0.0.1:${STOREFRONT_PORT:-3000}/" || error "La tienda no responde."
trap - ERR

# ---------- 5. pasos siguientes ----------
PASOS="instalacion-pasos-siguientes.txt"
cat > "$PASOS" <<EOF
Tienda "$TIENDA" instalada el $(date '+%d-%m-%Y %H:%M') — versión $(cat VERSION 2>/dev/null || echo "sin número")

Direcciones
  Tienda: $URL_TIENDA
  Panel:  $URL_API/admin   (usuario: $ADMIN_CORREO)

Pasos que faltan (docs/INSTALACION.md, sección 12):
EOF
if [ "$LOCAL" = 0 ]; then
cat >> "$PASOS" <<EOF
 1. DNS: los registros A de $DOMINIO, ${DOMINIO#www.} y $API deben apuntar a la IP de este servidor (sección 6.1).
 2. HTTPS y proxy: en Webuzo, sección 6.7 (pasos 4 a 6); sin panel, Caddy (sección 6.5) con este Caddyfile:

    $DOMINIO {
        reverse_proxy 127.0.0.1:${STOREFRONT_PORT:-3000}
    }
    ${DOMINIO#www.} {
        redir https://$DOMINIO{uri} permanent
    }
    $API {
        request_body { max_size 25MB }
        reverse_proxy 127.0.0.1:${BACKEND_PORT:-8000}
    }

 3. Respaldo diario y monitoreo: agrega a "crontab -e":

    0 3 * * * cd $RAIZ && ./infra/scripts/backup.sh >> backups/backup.log 2>&1
    */15 * * * * cd $RAIZ && docker compose -f compose.prod.yml --env-file .env exec -T app php artisan flux:monitorear >> backups/monitoreo.log 2>&1

EOF
fi
cat >> "$PASOS" <<EOF
 4. Entra al panel, activa la verificación en dos pasos y completa:
      Configuración → Datos del negocio (RUT, dirección), Marca (logo e ícono), Pagos, Envíos.
 5. Crea la cuenta del dueño de la tienda (rol Administrador de tienda) en Configuración → Usuarios y roles, o con:
      docker compose -f compose.prod.yml --env-file .env exec app php artisan flux:admin --rol=store-admin
 6. Revisa la lista de entrega: docs/entrega/lista-de-revision.md
EOF
chmod 600 "$PASOS"

echo
echo "=============================================================="
echo " Instalación terminada: $TIENDA"
echo "=============================================================="
cat "$PASOS"
if [ "$GENERADA" = 1 ]; then
  echo
  echo "Contraseña generada para $ADMIN_CORREO (anótala ahora, no se vuelve a mostrar):"
  echo "    $ADMIN_CLAVE"
fi
echo
echo "Estos pasos quedaron guardados en $PASOS."
