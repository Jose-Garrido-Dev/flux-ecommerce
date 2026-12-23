<?php

namespace App\Policies;

class OperatingCostPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'finance';
    }
}
