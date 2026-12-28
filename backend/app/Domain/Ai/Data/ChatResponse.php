<?php

namespace App\Domain\Ai\Data;

final class ChatResponse
{
    /**
     * @param  array<int, ToolCall>  $toolCalls
     * @param  mixed  $raw  turno del modelo en el formato del proveedor, para reenviarlo dentro del ciclo de herramientas
     */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly string $stopReason,
        public readonly ?string $model = null,
        public readonly mixed $raw = null,
    ) {}

    public function wantsTools(): bool
    {
        return $this->toolCalls !== [];
    }

    public function refused(): bool
    {
        return $this->stopReason === 'refusal';
    }
}
