<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Preferencia de un usuario del panel (por ejemplo, los widgets del tablero). */
class AdminPreference extends Model
{
    protected $fillable = ['user_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public static function get(User $user, string $key, mixed $default = null): mixed
    {
        $preference = static::query()->where('user_id', $user->id)->where('key', $key)->first();

        return $preference?->value ?? $default;
    }

    public static function put(User $user, string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['user_id' => $user->id, 'key' => $key], ['value' => $value]);
    }
}
