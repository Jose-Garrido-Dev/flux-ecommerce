<?php

namespace App\Filament\Resources\AiConversations\Pages;

use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\AiConversations\AiConversationResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAiConversations extends ManageRecords
{
    use HasHelpManual;

    protected static string $resource = AiConversationResource::class;

    protected function helpManual(): string
    {
        return 'conversaciones-asistente';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }
}
