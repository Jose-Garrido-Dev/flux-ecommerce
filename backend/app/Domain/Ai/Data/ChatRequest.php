<?php

namespace App\Domain\Ai\Data;

/**
 * Pedido al proveedor en un formato neutro. Mensajes:
 *  - ['role' => 'user'|'assistant', 'content' => string]
 *  - ['role' => 'assistant_raw', 'content' => mixed]  turno del modelo tal como llegó (se reenvía sin tocar dentro del ciclo de herramientas)
 *  - ['role' => 'tool_results', 'results' => [['id', 'name', 'content', 'is_error']]]
 */
final class ChatRequest
{
    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, ToolDefinition>  $tools
     */
    public function __construct(
        public readonly string $system,
        public readonly array $messages,
        public readonly array $tools = [],
        public readonly int $maxTokens = 4000,
    ) {}

    public function withMessages(array $messages): self
    {
        return new self($this->system, $messages, $this->tools, $this->maxTokens);
    }
}
