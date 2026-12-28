<?php

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStockTransfer extends ViewRecord
{
    use HasHelpManual;

    protected static string $resource = StockTransferResource::class;

    public function getTitle(): string
    {
        return 'Transferencia #'.$this->record->id;
    }

    protected function helpManual(): string
    {
        return 'transferencias';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }
}
