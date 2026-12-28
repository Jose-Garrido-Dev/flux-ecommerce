<?php

namespace Tests\Feature\Ai;

use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Models\AiSetting;

trait UsesAi
{
    protected FakeAiProvider $ai;

    /** Activa la IA con un proveedor simulado (nunca llama a un servicio real). */
    protected function enableAi(array $script = [], array $overrides = []): FakeAiProvider
    {
        AiSetting::query()->create([
            'enabled' => true, 'provider' => 'anthropic', 'model' => 'claude-opus-5-6', 'api_key' => 'clave-de-prueba',
            'features' => array_keys(AiSetting::FEATURES), 'tools' => array_keys(AiSetting::TOOLS),
            'monthly_budget' => 5000, 'price_input_usd' => 4, 'price_output_usd' => 20, 'usd_rate' => 950,
            'limits' => AiSetting::DEFAULT_LIMITS, 'retention_days' => 30, 'language' => 'es-CL',
            ...$overrides,
        ]);
        $this->ai = new FakeAiProvider($script);
        $this->app->instance(AiProvider::class, $this->ai);

        return $this->ai;
    }
}
