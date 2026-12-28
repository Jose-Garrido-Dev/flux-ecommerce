<?php

namespace App\Policies;

class AiConversationPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'ai';
    }
}
