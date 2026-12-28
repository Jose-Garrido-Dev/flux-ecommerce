<?php

namespace App\Domain\Ai\Tools;

use App\Domain\Ai\Models\AiConversation;
use App\Domain\Customers\Models\Customer;

/** Lo que el asistente sabe del comprador en esta solicitud. Nunca incluye datos de otros clientes. */
final class AssistantContext
{
    /** @var array<string, array<string, mixed>> productos mostrados en la respuesta, por slug */
    public array $products = [];

    public bool $handoff = false;

    public function __construct(
        public readonly AiConversation $conversation,
        public readonly ?Customer $customer = null,
        public readonly ?string $orderToken = null,
    ) {}
}
