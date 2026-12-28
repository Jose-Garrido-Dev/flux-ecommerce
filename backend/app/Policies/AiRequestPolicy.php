<?php

namespace App\Policies;

class AiRequestPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'ai';
    }
}
