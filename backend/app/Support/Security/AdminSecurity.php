<?php

namespace App\Support\Security;

use App\Models\User;

/**
 * Reglas de seguridad del panel (Fase 13).
 *
 * La verificación en dos pasos es obligatoria para quien puede mover dinero, ver finanzas
 * o dar accesos. FLUX_ADMIN_MFA: "sensitive" (por defecto), "all" (todos) u "off" (solo desarrollo).
 */
class AdminSecurity
{
    public const MODES = ['sensitive', 'all', 'off'];

    /** Permisos que exigen verificación en dos pasos */
    public const SENSITIVE_PERMISSIONS = [
        'finance.view', 'reports.view', 'reports.export',
        'payments.confirm', 'payments.reconcile', 'payments.update',
        'refunds.create', 'refunds.process',
        'settings.manage', 'ai.configure',
        'users.create', 'users.update', 'users.delete',
        'roles.create', 'roles.update', 'roles.delete',
        'system.view', 'system.update',
    ];

    public static function mode(): string
    {
        $mode = (string) config('flux.admin_mfa', 'sensitive');

        return in_array($mode, self::MODES, true) ? $mode : 'sensitive';
    }

    public static function mfaRequiredFor(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return match (self::mode()) {
            'off' => false,
            'all' => true,
            default => self::isSensitive($user),
        };
    }

    public static function isSensitive(User $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        foreach (self::SENSITIVE_PERMISSIONS as $permission) {
            if ($user->checkPermissionTo($permission)) {
                return true;
            }
        }

        return false;
    }

    public static function hasMfa(User $user): bool
    {
        return filled($user->getAppAuthenticationSecret());
    }
}
