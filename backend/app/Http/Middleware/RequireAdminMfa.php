<?php

namespace App\Http\Middleware;

use App\Support\Security\AdminSecurity;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Lleva a configurar la verificación en dos pasos a quien la necesita y aún no la activa.
 * Reemplaza el middleware de Filament para decidir por usuario (según sus permisos).
 */
class RequireAdminMfa
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if (! AdminSecurity::mfaRequiredFor($user) || AdminSecurity::hasMfa($user)) {
            return $next($request);
        }

        return redirect()->guest(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
    }
}
