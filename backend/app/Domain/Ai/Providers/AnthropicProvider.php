<?php

namespace App\Domain\Ai\Providers;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Data\ChatResponse;
use App\Domain\Ai\Data\ToolCall;
use App\Domain\Ai\Data\ToolDefinition;
use App\Domain\Ai\Exceptions\AiProviderError;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;

/**
 * Claude con el SDK oficial de Anthropic para PHP (API de mensajes con herramientas).
 * - Pensamiento adaptativo por defecto en los modelos actuales; el esfuerzo es opcional.
 * - En los modelos que lo admiten se activa el respaldo del servidor ante rechazos ("fallbacks").
 * - Dentro de un turno, la respuesta del modelo se reenvía tal cual (incluidos los bloques de pensamiento);
 *   entre turnos solo se guarda el texto, así el historial se mantiene válido.
 */
class AnthropicProvider implements AiProvider
{
    /** Modelos que aceptan el respaldo del servidor con la forma "default" */
    public const FALLBACK_MODELS = [
        'claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-6', 'claude-opus-5-5', 'claude-opus-5',
        'claude-sonnet-5-6', 'claude-sonnet-5-5',
    ];

    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly ?string $baseUrl = null,
        private readonly ?string $effort = null,
        private readonly int $timeout = 60,
        private readonly ?HandlerStack $handler = null,
    ) {}

    public function chat(ChatRequest $request): ChatResponse
    {
        $client = new Client(
            apiKey: $this->apiKey,
            baseUrl: $this->baseUrl ?: null,
            requestOptions: [
                'transporter' => new GuzzleClient(array_filter(['timeout' => $this->timeout, 'handler' => $this->handler])),
                'maxRetries' => 1,
            ],
            openTelemetry: false,
        );

        $fallback = in_array($this->model, self::FALLBACK_MODELS, true);

        try {
            $message = $client->beta->messages->create(
                maxTokens: $request->maxTokens,
                messages: $this->messages($request->messages),
                model: $this->model,
                fallbacks: $fallback ? 'default' : null,
                outputConfig: $this->effort ? ['effort' => $this->effort] : null,
                system: $request->system,
                tools: $request->tools ? array_map(fn (ToolDefinition $t) => [
                    'name' => $t->name, 'description' => $t->description, 'input_schema' => $t->schema,
                ], $request->tools) : null,
                betas: $fallback ? [self::FALLBACK_BETA] : null,
            );
        } catch (APIStatusException $e) {
            throw new AiProviderError($this->statusMessage($e), previous: $e);
        } catch (APIConnectionException $e) {
            throw new AiProviderError('No se pudo conectar con Anthropic (tiempo de espera agotado o red no disponible).', previous: $e);
        } catch (APIException $e) {
            throw new AiProviderError('Anthropic devolvió una respuesta que no se pudo leer.', previous: $e);
        }

        $text = [];
        $calls = [];
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text[] = $block->text;
            } elseif ($block->type === 'tool_use') {
                $input = json_decode(json_encode($block->input), true);
                $calls[] = new ToolCall($block->id, $block->name, is_array($input) ? $input : null);
            }
        }

        return new ChatResponse(
            text: trim(implode("\n", $text)),
            // Solo se ejecutan herramientas cuando el modelo se detuvo para usarlas
            toolCalls: $message->stopReason === 'tool_use' ? $calls : [],
            inputTokens: (int) $message->usage->inputTokens,
            outputTokens: (int) $message->usage->outputTokens,
            stopReason: (string) $message->stopReason,
            model: $message->model ?? $this->model,
            raw: json_decode(json_encode($message->content), true),
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function messages(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            $out[] = match ($m['role']) {
                'user', 'assistant' => ['role' => $m['role'], 'content' => (string) $m['content']],
                'assistant_raw' => ['role' => 'assistant', 'content' => $m['content']],
                'tool_results' => ['role' => 'user', 'content' => array_map(fn (array $r) => [
                    'type' => 'tool_result',
                    'tool_use_id' => $r['id'],
                    'content' => $r['content'],
                    'is_error' => (bool) ($r['is_error'] ?? false),
                ], $m['results'])],
            };
        }

        return $out;
    }

    private function statusMessage(APIStatusException $e): string
    {
        return match ((int) $e->status) {
            401 => 'Anthropic rechazó la clave de API (no es válida o fue revocada).',
            403 => 'La clave de API no tiene permiso para usar este modelo.',
            404 => 'El modelo indicado no existe o no está disponible para esta clave.',
            429 => 'Anthropic limitó las solicitudes de esta cuenta. Inténtalo en unos minutos.',
            400 => 'Anthropic rechazó la solicitud: '.mb_substr((string) $e->getAPIMessage(), 0, 300),
            529, 503 => 'Anthropic está sobrecargado en este momento. Inténtalo en unos minutos.',
            default => 'Anthropic respondió con un error ('.$e->status.').',
        };
    }
}
