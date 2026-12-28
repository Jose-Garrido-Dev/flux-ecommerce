<?php

namespace App\Domain\Ai\Data;

final class ToolDefinition
{
    /** @param  array<string, mixed>  $schema  JSON Schema del objeto de entrada */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $schema,
    ) {}
}
