#!/usr/bin/env bash
# CI: instala la tienda de producción en una máquina limpia siguiendo docs/INSTALACION.md, sección 6.
# Lo usan los jobs de GitHub Actions; no es para servidores reales (usa contraseñas al azar).
set -euo pipefail
cd "$(dirname "$0")/../.."

echo "::group::Configurar variables (sección 6.3)"
cp .env.example .env
cp backend/.env.production.example backend/.env
PASS="$(openssl rand -hex 24)"
SECRET="$(openssl rand -hex 32)"
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$PASS|; s|^REVALIDATE_SECRET=.*|REVALIDATE_SECRET=$SECRET|; s|^NEXT_PUBLIC_SITE_URL=.*|NEXT_PUBLIC_SITE_URL=http://localhost:3000|" .env
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$PASS|; s|^FLUX_REVALIDATE_SECRET=.*|FLUX_REVALIDATE_SECRET=$SECRET|; s|^APP_URL=.*|APP_URL=http://localhost:8000|; s|^SESSION_DOMAIN=.*|SESSION_DOMAIN=null|" backend/.env
chmod 600 .env backend/.env
echo "::endgroup::"

echo "::group::Construir imágenes y generar APP_KEY"
docker compose -f compose.prod.yml --env-file .env build
KEY="$(docker compose -f compose.prod.yml --env-file .env run --rm -T app php artisan key:generate --show | tr -d '\r')"
sed -i "s|^APP_KEY=.*|APP_KEY=$KEY|" backend/.env
echo "::endgroup::"

echo "::group::Primer despliegue (sección 6.4)"
./infra/scripts/deploy.sh
docker compose -f compose.prod.yml --env-file .env exec -T app php artisan db:seed --force
docker compose -f compose.prod.yml --env-file .env exec -T app php artisan flux:admin --name="Prueba CI" --email=ci@example.com --password="$(openssl rand -hex 16)"
echo "::endgroup::"
