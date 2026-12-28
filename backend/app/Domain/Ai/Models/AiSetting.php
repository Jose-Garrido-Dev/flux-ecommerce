<?php

namespace App\Domain\Ai\Models;

use App\Domain\System\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuración de la IA (una sola fila). Todo parte apagado: sin proveedor, modelo ni clave no hay llamadas.
 */
class AiSetting extends Model
{
    use Auditable;

    public const PROVIDERS = [
        'anthropic' => 'Claude (Anthropic)',
        'openai_compatible' => 'Compatible con OpenAI (OpenAI, Ollama u otro)',
    ];

    public const FEATURES = [
        'assistant' => 'Asistente de compradores en la tienda',
        'content' => 'Textos de productos, categorías y blog',
        'seo' => 'Sugerencias SEO',
        'commercial' => 'Lectura del análisis comercial',
    ];

    /** Herramientas de solo lectura que el asistente puede usar */
    public const TOOLS = [
        'search_products' => 'Buscar productos',
        'get_product' => 'Ver la ficha de un producto',
        'get_availability' => 'Consultar stock',
        'compare_products' => 'Comparar productos',
        'size_guide' => 'Guía de tallas y medidas',
        'shipping_quote' => 'Cotizar envío',
        'payment_methods' => 'Medios de pago',
        'store_policies' => 'Políticas de la tienda',
        'my_order_status' => 'Estado de un pedido del propio cliente',
        'handoff_to_human' => 'Derivar a una persona',
    ];

    public const EFFORTS = ['low' => 'Bajo', 'medium' => 'Medio', 'high' => 'Alto'];

    public const LANGUAGES = ['es-CL' => 'Español de Chile', 'es' => 'Español neutro'];

    public const DEFAULT_LIMITS = [
        'assistant_per_minute' => 6,       // por IP
        'assistant_per_day' => 60,         // por conversación
        'assistant_daily_conversations' => 20, // conversaciones nuevas por IP al día
        'admin_per_minute' => 10,          // por usuario del panel
        'max_output_tokens' => 4000,
        'max_message_chars' => 800,
    ];

    protected $fillable = [
        'enabled', 'provider', 'model', 'base_url', 'api_key', 'effort', 'features', 'tools', 'monthly_budget',
        'price_input_usd', 'price_output_usd', 'usd_rate', 'limits', 'assistant_name', 'welcome_message',
        'instructions', 'language', 'knowledge', 'retention_days', 'verified_at', 'verified_fingerprint',
        'last_check_at', 'last_check_message', 'updated_by',
    ];

    protected $hidden = ['api_key'];

    public array $auditExclude = ['api_key', 'verified_fingerprint'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'api_key' => 'encrypted',
            'features' => 'array',
            'tools' => 'array',
            'limits' => 'array',
            'knowledge' => 'array',
            'monthly_budget' => 'integer',
            'price_input_usd' => 'float',
            'price_output_usd' => 'float',
            'usd_rate' => 'integer',
            'retention_days' => 'integer',
            'verified_at' => 'datetime',
            'last_check_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new static([
            'enabled' => false,
            'features' => [],
            'tools' => array_keys(self::TOOLS),
            'limits' => self::DEFAULT_LIMITS,
            'knowledge' => [],
            'retention_days' => 90,
            'language' => 'es-CL',
        ]);
    }

    public function limit(string $key): int
    {
        return (int) (($this->limits ?? [])[$key] ?? self::DEFAULT_LIMITS[$key]);
    }

    public function featureEnabled(string $feature): bool
    {
        return $this->enabled && in_array($feature, $this->features ?? [], true);
    }

    public function toolEnabled(string $tool): bool
    {
        return in_array($tool, $this->tools ?? [], true);
    }

    /** Hay lo mínimo para llamar al proveedor (no dice que funcione: eso lo dice la prueba de conexión). */
    public function isConfigured(): bool
    {
        return filled($this->provider) && filled($this->model)
            && ($this->provider !== 'anthropic' || filled($this->api_key))
            && ($this->provider !== 'openai_compatible' || filled($this->base_url))
            && $this->price_input_usd !== null && $this->price_output_usd !== null && $this->usd_rate
            && $this->monthly_budget > 0;
    }

    /** Huella de proveedor + modelo + dirección + clave: si cambia, la conexión vuelve a "No verificada". */
    public function fingerprint(): string
    {
        return hash('sha256', implode('|', [$this->provider, $this->model, $this->base_url, (string) $this->api_key]));
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && hash_equals((string) $this->verified_fingerprint, $this->fingerprint());
    }

    /** Costo estimado en CLP según los precios configurados. */
    public function costFor(int $inputTokens, int $outputTokens): float
    {
        $usd = ($inputTokens * (float) $this->price_input_usd + $outputTokens * (float) $this->price_output_usd) / 1_000_000;

        return round($usd * (int) $this->usd_rate, 4);
    }
}
