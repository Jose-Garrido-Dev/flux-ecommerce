<?php

namespace App\Domain\Ai\Data;

final class ToolCall
{
    /** @param  array<string, mixed>|null  $arguments  null si el modelo envió algo que no es JSON válido */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?array $arguments,
    ) {}
}
