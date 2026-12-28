<?php

namespace App\Filament\Resources\AiRequests\Pages;

use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\AiRequests\AiRequestResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAiRequests extends ManageRecords
{
    use HasHelpManual;

    protected static string $resource = AiRequestResource::class;

    protected function helpManual(): string
    {
        return 'centro-ia';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }
}
