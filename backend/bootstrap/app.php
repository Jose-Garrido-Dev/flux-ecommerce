<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Domain/Inventory/Console',
        __DIR__.'/../app/Domain/Orders/Console',
        __DIR__.'/../app/Domain/Payments/Console',
        __DIR__.'/../app/Domain/Shipping/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // La app solo escucha en 127.0.0.1 detrás de Caddy, Nginx o el servidor web de Webuzo:
        // se confía en sus cabeceras X-Forwarded-* para generar URLs https correctas.
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
