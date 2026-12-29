<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\Campaigns\CampaignResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCampaign extends CreateRecord
{
    use HasHelpManual;

    protected static string $resource = CampaignResource::class;

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'status' => 'draft', 'created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Campaña guardada como borrador. Envía una prueba antes de programarla.';
    }

    protected function helpManual(): string
    {
        return 'campanas';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }
}
