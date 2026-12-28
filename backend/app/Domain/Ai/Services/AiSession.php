<?php

namespace App\Domain\Ai\Services;

use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Data\ChatResponse;
use App\Domain\Ai\Exceptions\AiProviderError;
use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\Models\AiSetting;

/** Una acción de IA en curso: acumula tokens de todas sus llamadas y se registra una vez al terminar. */
class AiSession
{
    private int $in = 0;

    private int $out = 0;

    private int $tools = 0;

    private float $started;

    private ?string $model = null;

    private ?AiRequest $record = null;

    public function __construct(
        private readonly AiGateway $gateway,
        public readonly AiSetting $settings,
        private readonly AiProvider $provider,
        public readonly string $feature,
        private readonly array $actor,
    ) {
        $this->started = microtime(true);
    }

    /** @throws AiUnavailable */
    public function chat(ChatRequest $request): ChatResponse
    {
        // Dentro del ciclo de herramientas también se corta si esta misma acción agota el presupuesto
        if ($this->in + $this->out > 0
            && AiRequest::monthSpend() + $this->settings->costFor($this->in, $this->out) >= $this->settings->monthly_budget) {
            $this->finish('blocked', 'Presupuesto mensual alcanzado durante la respuesta');
            throw new AiUnavailable('budget');
        }

        try {
            $response = $this->provider->chat($request);
        } catch (AiProviderError $e) {
            $this->finish('error', $e->getMessage());
            throw new AiUnavailable('provider', $e->getMessage());
        }

        $this->in += $response->inputTokens;
        $this->out += $response->outputTokens;
        $this->model = $response->model ?? $this->model;

        return $response;
    }

    public function countTools(int $n): void
    {
        $this->tools += $n;
    }

    public function finish(string $status = 'ok', ?string $error = null): AiRequest
    {
        if ($this->record) {
            return $this->record;
        }

        return $this->record = $this->gateway->record(
            $this->settings, $this->feature, $this->actor, $status, $error,
            $this->in, $this->out, (int) ((microtime(true) - $this->started) * 1000), $this->tools, $this->model,
        );
    }
}
