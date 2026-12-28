<?php

namespace Tests\Feature\Ai;

use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Data\ChatResponse;
use App\Domain\Ai\Data\ToolCall;
use App\Domain\Ai\Exceptions\AiProviderError;

/** Proveedor simulado para pruebas: entrega respuestas preparadas y guarda cada pedido recibido. */
class FakeAiProvider implements AiProvider
{
    /** @var list<ChatRequest> */
    public array $requests = [];

    /** @param  list<ChatResponse|\Throwable>  $script */
    public function __construct(public array $script = []) {}

    public static function text(string $text, int $in = 1000, int $out = 200): ChatResponse
    {
        return new ChatResponse($text, [], $in, $out, 'end_turn', 'modelo-prueba', [['type' => 'text', 'text' => $text]]);
    }

    /** @param  array<string, array<string, mixed>|null>  $calls  nombre => argumentos */
    public static function tools(array $calls, int $in = 1000, int $out = 100): ChatResponse
    {
        $list = [];
        $i = 0;
        foreach ($calls as $name => $args) {
            $list[] = new ToolCall('llamada_'.(++$i), preg_replace('/#\d+$/', '', $name), $args);
        }

        return new ChatResponse('', $list, $in, $out, 'tool_use', 'modelo-prueba', [['type' => 'tool_use', 'name' => array_key_first($calls)]]);
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->script) ?? self::text('Respuesta por defecto.');
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public static function failure(string $message = 'El proveedor falló'): AiProviderError
    {
        return new AiProviderError($message);
    }
}
