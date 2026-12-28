<?php

namespace App\Filament\Resources\OperatingCosts\Pages;

use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\OperatingCosts\OperatingCostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageOperatingCosts extends ManageRecords
{
    use HasHelpManual;

    protected static string $resource = OperatingCostResource::class;

    public function getSubheading(): ?string
    {
        return 'Costos del negocio que no vienen de un pedido. Se restan en el panel financiero para estimar la utilidad.';
    }

    protected function helpManual(): string
    {
        return 'costos-operativos';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->helpManualAction(),
            CreateAction::make()->mutateDataUsing(fn (array $data) => [...$data, 'created_by' => auth()->id()]),
        ];
    }
}
