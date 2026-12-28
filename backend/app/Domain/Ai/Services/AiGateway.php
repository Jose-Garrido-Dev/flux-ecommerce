<?php

namespace App\Domain\Ai\Services;

use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Providers\ProviderFactory;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Puerta única hacia el proveedor de IA. Antes de cada llamada revisa que la IA y la función estén activas,
 * que la configuración esté completa y que quede presupuesto del mes; después registra tokens y costo estimado.
 */
class AiGateway
{
    public function __construct(private readonly ProviderFactory $factory) {}

    public function settings(): AiSetting
    {
        return AiSetting::current();
    }

    /**
     * Abre una sesión para una acción (un mensaje del comprador, una sugerencia...). Una sesión puede hacer
     * varias llamadas (ciclo de herramientas) y queda registrada como una sola fila del historial.
     *
     * @param  array{type: string, id: ?int}  $actor
     *
     * @throws AiUnavailable
     */
    public function open(string $feature, array $actor, bool $checkFeature = true): AiSession
    {
        $settings = $this->settings();

        $reason = match (true) {
            ! $settings->enabled && $feature !== 'connection_test' => 'disabled',
            $checkFeature && ! $settings->featureEnabled($feature) => 'feature_disabled',
            ! $settings->isConfigured() => 'not_configured',
            AiRequest::monthSpend() >= $settings->monthly_budget => 'budget',
            default => null,
        };

        if ($reason !== null) {
            if ($reason === 'budget') {
                $this->record($settings, $feature, $actor, 'blocked', 'Presupuesto mensual alcanzado');
            }
            throw new AiUnavailable($reason);
        }

        return new AiSession($this, $settings, $this->factory->make($settings), $feature, $actor);
    }

    /** Límite por usuario del panel (las acciones del panel también gastan presupuesto). */
    public function throttleAdmin(int $userId): void
    {
        $key = 'ai-admin:'.$userId;
        $max = $this->settings()->limit('admin_per_minute');
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new AiUnavailable('rate_limited', retryAfter: RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 60);
    }

    /** @param  array{type: string, id: ?int}  $actor */
    public function record(AiSetting $settings, string $feature, array $actor, string $status, ?string $error = null, int $in = 0, int $out = 0, ?int $ms = null, int $tools = 0, ?string $model = null): AiRequest
    {
        return AiRequest::query()->create([
            'feature' => $feature,
            'actor_type' => $actor['type'],
            'actor_id' => $actor['id'] ?? null,
            'provider' => $settings->provider,
            'model' => $model ?? $settings->model,
            'input_tokens' => $in,
            'output_tokens' => $out,
            'cost_estimate' => $settings->costFor($in, $out),
            'status' => $status,
            'error' => $error ? mb_substr($error, 0, 500) : null,
            'duration_ms' => $ms,
            'tool_calls' => $tools,
            'created_at' => now(),
        ]);
    }
}
