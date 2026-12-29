<?php

/*
 * CORS (Fase 14, hallazgo del escaneo OWASP ZAP): el navegador nunca llama a la API del backend
 * directamente; la tienda pasa por su propio servidor (/api/tienda). Por eso solo se permite el
 * origen de la tienda, en vez de cualquier origen (valor por defecto de Laravel).
 */
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'],
    'allowed_origins' => array_values(array_filter([rtrim((string) env('FLUX_STOREFRONT_URL', 'http://localhost:3000'), '/')])),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type', 'Authorization', 'X-Cart-Token', 'X-Requested-With'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
