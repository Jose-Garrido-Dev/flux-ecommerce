<?php

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiSetting;

class ProviderFactory
{
    public function make(AiSetting $settings): AiProvider
    {
        // Las pruebas automáticas registran un proveedor simulado en el contenedor; en producción nunca existe.
        if (app()->bound(AiProvider::class)) {
            return app(AiProvider::class);
        }

        $timeout = (int) config('flux.ai_timeout', 60);

        return match ($settings->provider) {
            'anthropic' => new AnthropicProvider(
                apiKey: (string) $settings->api_key,
                model: (string) $settings->model,
                baseUrl: $settings->base_url ?: null,
                effort: $settings->effort ?: null,
                timeout: $timeout,
                handler: app()->bound('ai.anthropic_handler') ? app('ai.anthropic_handler') : null,
            ),
            'openai_compatible' => new OpenAiCompatibleProvider(
                baseUrl: (string) $settings->base_url,
                model: (string) $settings->model,
                apiKey: $settings->api_key ?: null,
                timeout: $timeout,
            ),
            default => throw new AiUnavailable('not_configured'),
        };
    }
}
