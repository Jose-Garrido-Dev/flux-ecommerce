<?php

namespace App\Domain\Ai\Models;

use App\Domain\Finance\Support\Period;
use Illuminate\Database\Eloquent\Model;

/** Una llamada (o un intento bloqueado) al proveedor de IA. No guarda el texto enviado ni datos personales. */
class AiRequest extends Model
{
    public const UPDATED_AT = null;

    public const FEATURES = [
        'assistant' => 'Asistente de compradores',
        'content' => 'Textos de catálogo y blog',
        'seo' => 'SEO',
        'commercial' => 'Análisis comercial',
        'connection_test' => 'Prueba de conexión',
    ];

    public const STATUSES = [
        'ok' => 'Correcta',
        'error' => 'Error del proveedor',
        'blocked' => 'Bloqueada',
        'invalid_output' => 'Respuesta con formato inválido',
    ];

    public const ACTORS = ['user' => 'Usuario del panel', 'customer' => 'Cliente', 'visitor' => 'Visitante', 'system' => 'Sistema'];

    protected $fillable = [
        'feature', 'actor_type', 'actor_id', 'provider', 'model', 'input_tokens', 'output_tokens',
        'cost_estimate', 'status', 'error', 'duration_ms', 'tool_calls', 'created_at',
    ];

    protected function casts(): array
    {
        return ['cost_estimate' => 'float', 'created_at' => 'datetime'];
    }

    /** Gasto estimado del mes en curso (mes calendario de Chile), en CLP. */
    public static function monthSpend(): float
    {
        $start = Period::now()->startOfMonth()->utc();

        return (float) static::query()->where('created_at', '>=', $start)->sum('cost_estimate');
    }
}
