<?php

namespace App\Http\Controllers\Api\Storefront\V1;

use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Services\ShoppingAssistant;
use App\Domain\Ai\Tools\AssistantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Asistente de compradores (Fase 12). Solo consulta: no compra, no cambia pedidos ni precios. */
class AssistantController extends StorefrontController
{
    public function __construct(private readonly ShoppingAssistant $assistant) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->assistant->publicConfig()]);
    }

    public function message(Request $request): JsonResponse
    {
        $config = $this->assistant->publicConfig();
        if (! $config) {
            return $this->problem(404, 'assistant_disabled', 'El asistente no está disponible.');
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.$config['max_message_chars']],
            'order_token' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        ], [
            'message.max' => 'El mensaje puede tener hasta :max caracteres.',
            'message.required' => 'Escribe un mensaje.',
        ]);

        $customer = $this->customer($request);
        $ip = self::clientIp($request);

        try {
            ['conversation' => $conversation, 'token' => $token] = $this->assistant->conversation(
                $request->header('X-Assistant-Token'), $ip, $customer,
            );
            $result = $this->assistant->reply(
                new AssistantContext($conversation, $customer, $data['order_token'] ?? null),
                $data['message'],
                $ip,
            );
        } catch (AiUnavailable $e) {
            return match ($e->reason) {
                'rate_limited' => $this->problem(429, 'rate_limited', $e->getMessage(), ['retry_after' => $e->retryAfter]),
                default => $this->problem(503, 'assistant_unavailable', 'El asistente no está disponible en este momento. Puedes escribirnos por nuestros canales de contacto.'),
            };
        }

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->uuid,
                'reply' => $result['reply'],
                'products' => $result['products'],
                'handoff' => $result['handoff'],
            ],
            // Solo al crear la conversación. La tienda lo guarda en una cookie httpOnly y lo quita de la respuesta.
            'token' => $token,
        ]);
    }
}
