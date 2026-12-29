#!/bin/sh
# Entrada de la imagen de producción. Antes de arrancar php-fpm, el worker o el scheduler
# genera las cachés de configuración, rutas, vistas y eventos de Laravel. Así un contenedor
# nuevo queda listo antes de recibir tráfico (despliegue sin cortes, docs/INSTALACION.md 7.4).
set -e
case "$1 $2 $3" in
  "php-fpm  "*|"php artisan queue:work"|"php artisan schedule:work")
    php artisan optimize >/dev/null 2>&1 || echo "Aviso: no se pudieron generar las cachés de Laravel; se sigue sin ellas." >&2
    ;;
esac
exec docker-php-entrypoint "$@"
