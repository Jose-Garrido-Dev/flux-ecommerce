#!/usr/bin/env bash
# CI: crea (o verifica) datos que deben sobrevivir a un respaldo y restauración en un servidor limpio:
# una cuenta con secreto de verificación en dos pasos (cifrado con la APP_KEY), credenciales de una
# pasarela (cifradas), un archivo subido y el catálogo. Uso: datos-restauracion.sh crear|verificar
set -euo pipefail
cd "$(dirname "$0")/../.."
COMPOSE="docker compose -f compose.prod.yml --env-file .env"

# Ejecuta PHP dentro del contenedor con Laravel cargado (el código llega por la entrada estándar)
laravel() {
  { echo '<?php require "vendor/autoload.php"; $app = require "bootstrap/app.php";'
    echo '$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();'
    echo "$1"; } | $COMPOSE exec -T app php
}

case "${1:-}" in
  crear)
    laravel '
      $u = App\Models\User::query()->where("email", "ci@example.com")->firstOrFail();
      $u->forceFill(["app_authentication_secret" => "SECRETO-DOS-PASOS-CI"])->save();
      $g = App\Domain\Payments\Models\PaymentGateway::query()->firstOrNew(["code" => "webpay_plus"]);
      $g->forceFill(["name" => "Webpay Plus", "enabled" => false, "environment" => "integration",
        "credentials" => ["commerce_code" => "597000000000", "api_key" => "CLAVE-PASARELA-CI"]])->save();
      Illuminate\Support\Facades\Storage::disk("public")->put("ci/restauracion.txt", "archivo-restaurado-ci");
      echo "Datos de prueba creados.\n";'
    ;;
  verificar)
    OUT="$(laravel '
      $u = App\Models\User::query()->where("email", "ci@example.com")->first();
      $g = App\Domain\Payments\Models\PaymentGateway::query()->where("code", "webpay_plus")->first();
      echo json_encode([
        "usuario" => (bool) $u,
        "secreto" => $u?->getAppAuthenticationSecret(),
        "pasarela" => $g?->credentials["api_key"] ?? null,
        "productos" => App\Domain\Catalog\Models\Product::query()->count(),
      ]);')"
    echo "$OUT"
    echo "$OUT" | grep -q '"usuario":true'
    echo "$OUT" | grep -q '"secreto":"SECRETO-DOS-PASOS-CI"'
    echo "$OUT" | grep -q '"pasarela":"CLAVE-PASARELA-CI"'
    if [ -n "${PRODUCTOS_ESPERADOS:-}" ]; then echo "$OUT" | grep -q "\"productos\":$PRODUCTOS_ESPERADOS"; fi
    curl -fsS http://127.0.0.1:8000/storage/ci/restauracion.txt | grep -q "archivo-restaurado-ci"
    echo "Datos restaurados correctamente."
    ;;
  *) echo "Uso: $0 crear|verificar"; exit 2 ;;
esac
