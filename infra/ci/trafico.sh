#!/usr/bin/env bash
# CI: genera visitas continuas a la tienda y al backend mientras corre un despliegue, y cuenta
# las respuestas con error. Uso: trafico.sh archivo-de-resultados &  (se detiene con kill)
set -u
OUT="${1:?archivo de resultados}"
: > "$OUT"
trap 'exit 0' TERM INT
while true; do
  for u in http://127.0.0.1:8000/api/health http://127.0.0.1:8000/api/storefront/v1/store \
           http://127.0.0.1:8000/admin/login http://127.0.0.1:3000/ http://127.0.0.1:3000/api/salud; do
    code="$(curl -s -o /dev/null -m 15 -w '%{http_code}' "$u")"
    echo "$(date +%T) $code $u" >> "$OUT"
  done
  sleep 0.2
done
