#!/usr/bin/env bash
# CI: genera visitas continuas a la tienda y al backend mientras corre un despliegue, y anota
# el código de cada respuesta. Uso: trafico.sh archivo-de-resultados &  (se detiene con kill)
# Las consultas a la API llevan la clave del servidor de la tienda (como en producción), para
# que el límite de 120 por minuto por conexión no se confunda con un corte.
set -u
cd "$(dirname "$0")/../.."
OUT="${1:?archivo de resultados}"
CLAVE="$(grep '^REVALIDATE_SECRET=' .env | cut -d= -f2-)"
: > "$OUT"
trap 'exit 0' TERM INT
while true; do
  for u in http://127.0.0.1:8000/api/health http://127.0.0.1:8000/api/storefront/v1/store \
           http://127.0.0.1:8000/admin/login http://127.0.0.1:3000/ http://127.0.0.1:3000/api/salud; do
    code="$(curl -s -o /dev/null -m 15 -H "X-Flux-Storefront-Key: $CLAVE" -w '%{http_code}' "$u")"
    echo "$(date +%T) $code $u" >> "$OUT"
  done
  sleep 0.2
done
