<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad para todas las respuestas de Laravel (Fase 13).
 *
 * - API: no se puede mostrar dentro de otra página ni ejecutar nada (default-src 'none').
 * - Panel: solo se muestra dentro del mismo sitio y sus formularios solo envían al mismo sitio.
 *   Filament y Livewire usan scripts y estilos en línea, así que no se restringe script-src.
 * - HSTS solo cuando la petición llega por HTTPS (detrás del proxy se confía en X-Forwarded-Proto).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        if ($request->is('api/*')) {
            $headers->set('X-Frame-Options', 'DENY');
            if (! $headers->has('Content-Security-Policy')) {
                $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
            }
        } else {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
            if (! $headers->has('Content-Security-Policy')) {
                $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
            }
        }

        if ($request->isSecure() && config('flux.hsts')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Páginas del panel y respuestas con datos de la cuenta: no guardarlas en cachés compartidas
        if ($request->is('admin', 'admin/*')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
