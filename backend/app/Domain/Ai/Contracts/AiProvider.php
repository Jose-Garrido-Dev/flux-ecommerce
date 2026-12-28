<?php

namespace App\Domain\Ai\Contracts;

use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Data\ChatResponse;
use App\Domain\Ai\Exceptions\AiProviderError;

interface AiProvider
{
    /** @throws AiProviderError */
    public function chat(ChatRequest $request): ChatResponse;
}
