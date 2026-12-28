<?php

namespace App\Filament\Resources\AiSuggestions\Pages;

use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAiSuggestions extends ManageRecords
{
    use HasHelpManual;

    protected static string $resource = AiSuggestionResource::class;

    protected function helpManual(): string
    {
        return 'sugerencias-ia';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }
}
