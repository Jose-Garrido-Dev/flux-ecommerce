<?php

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Data\ChatResponse;
use App\Domain\Ai\Data\ToolCall;
use App\Domain\Ai\Data\ToolDefinition;
use App\Domain\Ai\Exceptions\AiProviderError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cualquier servicio con la API de "chat completions" de OpenAI: OpenAI, un Ollama propio en el mismo VPS
 * (http://ollama:11434/v1, sin clave) u otro compatible. La dirección base se configura en el panel.
 */
class OpenAiCompatibleProvider implements AiProvider
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly ?string $apiKey = null,
        private readonly int $timeout = 60,
    ) {}

    public function chat(ChatRequest $request): ChatResponse
    {
        $payload = [
            'model' => $this->model,
            'max_tokens' => $request->maxTokens,
            'messages' => [['role' => 'system', 'content' => $request->system], ...$this->messages($request->messages)],
        ];
        if ($request->tools) {
            $payload['tools'] = array_map(fn (ToolDefinition $t) => [
                'type' => 'function',
                'function' => ['name' => $t->name, 'description' => $t->description, 'parameters' => $t->schema],
            ], $request->tools);
        }

        try {
            $response = Http::timeout($this->timeout)->acceptJson()
                ->when(filled($this->apiKey), fn ($http) => $http->withToken((string) $this->apiKey))
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new AiProviderError('No se pudo conectar con el proveedor de IA ('.parse_url($this->baseUrl, PHP_URL_HOST).').', previous: $e);
        }

        if ($response->failed()) {
            throw new AiProviderError(match ($response->status()) {
                401 => 'El proveedor rechazó la clave de API (no es válida o fue revocada).',
                403 => 'La clave de API no tiene permiso para usar este modelo.',
                404 => 'El modelo o la dirección del proveedor no existen.',
                429 => 'El proveedor limitó las solicitudes. Inténtalo en unos minutos.',
                default => 'El proveedor respondió con un error ('.$response->status().'): '
                    .mb_substr((string) ($response->json('error.message') ?? ''), 0, 300),
            });
        }

        $choice = $response->json('choices.0');
        if (! is_array($choice) || ! is_array($choice['message'] ?? null)) {
            throw new AiProviderError('El proveedor devolvió una respuesta que no se pudo leer.');
        }
        $message = $choice['message'];
        $finish = (string) ($choice['finish_reason'] ?? 'stop');

        $calls = [];
        foreach ($message['tool_calls'] ?? [] as $call) {
            $args = json_decode((string) ($call['function']['arguments'] ?? ''), true);
            $calls[] = new ToolCall((string) ($call['id'] ?? ''), (string) ($call['function']['name'] ?? ''), is_array($args) ? $args : null);
        }

        return new ChatResponse(
            text: trim((string) ($message['content'] ?? '')),
            toolCalls: $calls,
            inputTokens: (int) $response->json('usage.prompt_tokens', 0),
            outputTokens: (int) $response->json('usage.completion_tokens', 0),
            stopReason: match ($finish) {
                'tool_calls' => 'tool_use',
                'length' => 'max_tokens',
                'content_filter' => 'refusal',
                default => 'end_turn',
            },
            model: $response->json('model') ?? $this->model,
            raw: array_filter([
                'role' => 'assistant',
                'content' => $message['content'] ?? null,
                'tool_calls' => $message['tool_calls'] ?? null,
            ], fn ($v) => $v !== null),
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function messages(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'tool_results') {
                foreach ($m['results'] as $r) {
                    $out[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => $r['content']];
                }

                continue;
            }
            $out[] = match ($m['role']) {
                'user', 'assistant' => ['role' => $m['role'], 'content' => (string) $m['content']],
                'assistant_raw' => $m['content'],
            };
        }

        return $out;
    }
}
