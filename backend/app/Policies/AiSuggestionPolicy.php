<?php

namespace App\Policies;

class AiSuggestionPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'ai';
    }
}
