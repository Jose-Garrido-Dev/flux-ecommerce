<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'users';
    }

    /**
     * Fase 13: solo un superadministrador modifica a otro superadministrador.
     * Así un administrador de tienda no puede cambiarle la contraseña o el correo para tomar su cuenta.
     */
    public function update(User $user, Model $record): bool
    {
        if ($record instanceof User && $record->hasRole('super-admin') && ! $user->hasRole('super-admin')) {
            return false;
        }

        return parent::update($user, $record);
    }

    /** Nadie se elimina a sí mismo; los usuarios se desactivan en lugar de borrarse. */
    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
