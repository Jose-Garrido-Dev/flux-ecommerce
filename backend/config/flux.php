<?php

return [
    // Versión del núcleo Flux: archivo VERSION de la raíz (en Docker se copia junto al backend).
    // Se cambia solo con infra/scripts/publicar-version.sh (ver docs/VERSIONES.md).
    'version' => trim((string) @file_get_contents(is_file(base_path('VERSION')) ? base_path('VERSION') : base_path('../VERSION'))) ?: 'sin-version',

    // Zona horaria para mostrar fechas (la base guarda UTC)
    'display_timezone' => env('FLUX_DISPLAY_TIMEZONE', 'America/Santiago'),

    'storefront_url' => env('FLUX_STOREFRONT_URL', 'http://localhost:3000'),

    // Dirección del storefront desde el servidor (para avisarle que refresque su caché). En Docker: http://storefront:3000
    'storefront_internal_url' => env('FLUX_STOREFRONT_INTERNAL_URL', env('FLUX_STOREFRONT_URL', 'http://localhost:3000')),

    // Secreto compartido con Next.js para revalidar páginas
    'revalidate_secret' => env('FLUX_REVALIDATE_SECRET'),

    // Solicitudes por minuto por IP a la API pública
    'storefront_rate_limit' => (int) env('FLUX_STOREFRONT_RATE_LIMIT', 120),

    // Segundos de espera máxima por respuesta del proveedor de IA
    'ai_timeout' => (int) env('FLUX_AI_TIMEOUT', 60),

    // Verificación en dos pasos del panel: sensitive (finanzas, pagos, usuarios y configuración), all u off
    'admin_mfa' => env('FLUX_ADMIN_MFA', 'sensitive'),

    // Cabecera Strict-Transport-Security (HSTS) cuando la petición llega por HTTPS
    'hsts' => (bool) env('FLUX_HSTS', true),

    // Monitoreo (Fase 14): horas máximas sin respaldo exitoso antes de avisar
    'backup_max_hours' => (int) env('FLUX_BACKUP_MAX_HOURS', 26),

    // Espacio libre mínimo en disco antes de avisar: porcentaje y gigabytes (avisa si se cumple cualquiera)
    'disk_min_free_percent' => (int) env('FLUX_DISK_MIN_FREE_PERCENT', 10),
    'disk_min_free_gb' => (float) env('FLUX_DISK_MIN_FREE_GB', 2),

    // Minutos que una tarea puede esperar en la cola antes de considerarla atrasada
    'queue_max_wait_minutes' => (int) env('FLUX_QUEUE_MAX_WAIT_MINUTES', 10),

    // Correo adicional para los avisos del sistema (además de los usuarios con permiso de sistema)
    'alert_email' => env('FLUX_ALERT_EMAIL'),

    // Horas entre avisos por correo del mismo problema mientras siga sin resolverse
    'alert_repeat_hours' => (int) env('FLUX_ALERT_REPEAT_HOURS', 6),
];
